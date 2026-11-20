<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Database, Request, Response, Session, Money};

/** Tenant HR, leave, attendance and maker-checker payroll workflows. */
final class HrController
{
    public function index(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.view');
        $tenantId = (int)$request->get('tenant')->id();
        $employees = Database::getInstance()->select(
            "SELECT u.id,u.name,u.email,u.phone,u.status,r.name AS role_name,
                    ep.employee_number,ep.department,ep.job_title,ep.hire_date,
                    ep.emergency_contact_name,ep.emergency_contact_phone,
                    ep.monthly_salary_minor,ep.monthly_allowance_minor,ep.monthly_deduction_minor
             FROM users u JOIN roles r ON r.id=u.role_id
             LEFT JOIN hr_employee_profiles ep ON ep.user_id=u.id AND ep.tenant_id=u.tenant_id
             WHERE u.tenant_id=? AND u.deleted_at IS NULL AND r.slug NOT IN ('customer','platform_owner')
             ORDER BY u.status='active' DESC,u.name",
            [$tenantId]
        );
        return $this->render($request,$response,'employees',['title'=>'HR · Employees','employees'=>$employees]);
    }

    public function employeeRecordsPdf(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.view');
        $tenant = $request->get('tenant');
        $tenantId = (int)$tenant->id();
        $employees = Database::getInstance()->select(
            "SELECT u.name,u.email,u.phone,u.status,r.name AS role_name,
                    ep.employee_number,ep.department,ep.job_title,ep.hire_date,
                    ep.monthly_salary_minor,ep.monthly_allowance_minor,ep.monthly_deduction_minor,
                    ep.emergency_contact_name,ep.emergency_contact_phone
             FROM users u JOIN roles r ON r.id=u.role_id
             LEFT JOIN hr_employee_profiles ep ON ep.user_id=u.id AND ep.tenant_id=u.tenant_id
             WHERE u.tenant_id=? AND u.deleted_at IS NULL AND r.slug NOT IN ('customer','platform_owner')
             ORDER BY u.status='active' DESC,u.name",
            [$tenantId]
        );

        $brand = $tenant->primaryColor();
        if (!is_string($brand) || !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $brand)) {
            $brand = \theme_color('sidebar-active-bg');
        }
        $brandText = \theme_contrast_text($brand);
        $border = \theme_color('surface-border');
        $tint = \theme_color('surface-tint');
        $bodyText = \theme_color('text');
        $mutedText = \theme_color('text-muted');
        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>
            body{font-family:DejaVu Sans,Arial,sans-serif;font-size:8px;color:' . $bodyText . '}
            h1{font-size:18px;color:' . $brand . ';margin:0 0 5px}p{margin:0 0 12px;color:' . $mutedText . '}
            table{width:100%;border-collapse:collapse}th{background:' . $brand . ';color:' . $brandText . ';text-align:left}
            th,td{border:1px solid ' . $border . ';padding:5px;vertical-align:top}tr:nth-child(even){background:' . $tint . '}
        </style></head><body>';
        $html .= '<h1>' . e($tenant->productName()) . ' — Employee Records</h1><p>Generated ' . e(date('Y-m-d H:i')) . ' · ' . count($employees) . ' records</p>';
        $html .= '<table><thead><tr><th>Name</th><th>Email / Phone</th><th>Status</th><th>Role</th><th>Employee No.</th><th>' . e(t('common.auto.department')) . '</th><th>' . e(t('common.auto.job_title')) . '</th><th>' . e(t('common.auto.hire_date')) . '</th><th>' . e(t('common.auto.monthly_salary')) . '</th><th>' . e(t('common.auto.allowance')) . '</th><th>' . e(t('common.auto.deduction')) . '</th><th>' . e(t('common.auto.emergency_contact')) . '</th></tr></thead><tbody>';
        foreach ($employees as $employee) {
            $salary = Money::ofMinor((int)$employee['monthly_salary_minor'], $tenant->currencyCode())->format();
            $allowance = Money::ofMinor((int)$employee['monthly_allowance_minor'], $tenant->currencyCode())->format();
            $deduction = Money::ofMinor((int)$employee['monthly_deduction_minor'], $tenant->currencyCode())->format();
            $html .= '<tr>';
            foreach ([
                $employee['name'], trim((string)$employee['email'] . "\n" . (string)$employee['phone']),
                ucfirst((string)$employee['status']), $employee['role_name'], $employee['employee_number'],
                $employee['department'], $employee['job_title'], $employee['hire_date'], $salary, $allowance,
                $deduction, trim((string)$employee['emergency_contact_name'] . "\n" . (string)$employee['emergency_contact_phone']),
            ] as $value) $html .= '<td>' . nl2br(e((string)($value ?? '—'))) . '</td>';
            $html .= '</tr>';
        }
        if (!$employees) $html .= '<tr><td colspan="12">No employee records found.</td></tr>';
        $html .= '</tbody></table></body></html>';
        $html = \App\Services\PdfBranding::decorate($html, $tenant, 'Employee Records');
        $dompdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $filename = 'employee-records-' . date('Ymd-His') . '.pdf';
        return $response->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->binary($dompdf->output(), 'application/pdf');
    }

    public function saveEmployee(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.manage');
        $tenantId=(int)$request->get('tenant')->id(); $id=(int)$request->route('id');
        $db=Database::getInstance();
        $user=$db->selectOne("SELECT id FROM users WHERE id=? AND tenant_id=? AND deleted_at IS NULL",[$id,$tenantId]);
        if(!$user){Session::flash('error','Employee account not found.');return $response->redirect('/hr');}
        $input=$request->only(['employee_number','department','job_title','hire_date','monthly_salary','monthly_allowance','monthly_deduction','emergency_contact_name','emergency_contact_phone']);
        $errors=[];
        foreach(['monthly_salary','monthly_allowance','monthly_deduction'] as $field){
            if(!is_numeric($input[$field]??0)||(float)($input[$field]??0)<0){$errors[]='Salary, allowances and deductions must be zero or a positive amount.';break;}
        }
        if(($input['hire_date']??'')!=='' && !$this->validDate((string)$input['hire_date'])) $errors[]='Enter a valid hire date.';
        if($errors){Session::flash('error',implode(' ',$errors));return $response->redirect('/hr');}
        $currency=$request->get('tenant')->currencyCode();
        $values=[
            trim((string)($input['employee_number']??''))?:null,trim((string)($input['department']??''))?:null,
            trim((string)($input['job_title']??''))?:null,($input['hire_date']??'')?:null,
            Money::of((string)($input['monthly_salary']??'0'),$currency)->minor(),
            Money::of((string)($input['monthly_allowance']??'0'),$currency)->minor(),
            Money::of((string)($input['monthly_deduction']??'0'),$currency)->minor(),
            trim((string)($input['emergency_contact_name']??''))?:null,trim((string)($input['emergency_contact_phone']??''))?:null,
        ];
        $db->statement("INSERT INTO hr_employee_profiles (tenant_id,user_id,employee_number,department,job_title,hire_date,monthly_salary_minor,monthly_allowance_minor,monthly_deduction_minor,emergency_contact_name,emergency_contact_phone) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE employee_number=VALUES(employee_number),department=VALUES(department),job_title=VALUES(job_title),hire_date=VALUES(hire_date),monthly_salary_minor=VALUES(monthly_salary_minor),monthly_allowance_minor=VALUES(monthly_allowance_minor),monthly_deduction_minor=VALUES(monthly_deduction_minor),emergency_contact_name=VALUES(emergency_contact_name),emergency_contact_phone=VALUES(emergency_contact_phone),updated_at=NOW()",array_merge([$tenantId,$id],$values));
        Session::flash('success','Employee HR record saved.');return $response->redirect('/hr');
    }

    public function employeeImportTemplate(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.manage');
        $csv = "email,employee_number,department,job_title,hire_date,monthly_salary,monthly_allowance,monthly_deduction,emergency_contact_name,emergency_contact_phone\r\n";
        $csv = wms_branded_csv($csv, 'Employee Import Template', $request->get('tenant'));
        return $response->header('Content-Type', 'text/csv; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="' . wms_branded_filename('employee-import-template.csv', $request->get('tenant')) . '"')
            ->binary($csv, 'text/csv; charset=utf-8');
    }

    /** Stage a CSV file and let the browser process it in short batches. */
    public function startEmployeeImport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.manage');
        $upload = $_FILES['employee_csv'] ?? null;
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'] ?? '')) {
            return $response->status(422)->json(['error' => 'Choose a CSV file to import.']);
        }
        if ((int)$upload['size'] > 10 * 1024 * 1024 || strtolower(pathinfo((string)$upload['name'], PATHINFO_EXTENSION)) !== 'csv') {
            return $response->status(422)->json(['error' => 'The file must be a CSV under 10 MB.']);
        }

        $handle = fopen($upload['tmp_name'], 'rb');
        $header = $handle ? fgetcsv($handle, null, ',', '"', '') : false;
        while ($handle && is_array($header) && str_starts_with(trim((string)($header[0] ?? '')), '# ')) {
            $header = fgetcsv($handle, null, ',', '"', '');
        }
        if (!$handle || !$header) {
            if ($handle) fclose($handle);
            return $response->status(422)->json(['error' => 'The CSV is empty or could not be read.']);
        }
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]);
        $header = array_map(static fn($value) => strtolower(trim((string)$value)), $header);
        if (!in_array('email', $header, true)) {
            fclose($handle);
            return $response->status(422)->json(['error' => 'The CSV must include an email column to match existing staff accounts.']);
        }
        $offset = ftell($handle);
        $totalRows = 0;
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if (count(array_filter($row, static fn($value) => trim((string)$value) !== '')) > 0 && ++$totalRows > 20000) {
                fclose($handle);
                return $response->status(422)->json(['error' => 'The CSV can contain up to 20,000 employee rows.']);
            }
        }
        fclose($handle);

        $directory = base_path('storage/app/hr-imports');
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            return $response->status(500)->json(['error' => 'Could not prepare private import storage.']);
        }
        $safeName = bin2hex(random_bytes(16)) . '.csv';
        $relativePath = 'storage/app/hr-imports/' . $safeName;
        if (!move_uploaded_file($upload['tmp_name'], base_path($relativePath))) {
            return $response->status(500)->json(['error' => 'Could not store the uploaded CSV.']);
        }

        $tenantId = (int)$request->get('tenant')->id();
        $jobId = Database::getInstance()->insert(
            "INSERT INTO hr_employee_imports (tenant_id,created_by,file_path,original_filename,next_offset,total_rows,status)
             VALUES (?,?,?,?,?,?,'processing')",
            [$tenantId, (int)Session::userId(), $relativePath, basename((string)$upload['name']), (int)$offset, $totalRows]
        );
        return $response->json(['success' => true, 'job_id' => $jobId, 'total_rows' => $totalRows]);
    }

    /** Process at most 50 employee rows per request to keep imports responsive. */
    public function processEmployeeImport(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.employees.manage');
        $tenantId = (int)$request->get('tenant')->id();
        $jobId = (int)$request->route('id');
        $db = Database::getInstance();
        $job = $db->selectOne('SELECT * FROM hr_employee_imports WHERE id=? AND tenant_id=? LIMIT 1', [$jobId, $tenantId]);
        if (!$job) return $response->status(404)->json(['error' => 'Import job not found.']);
        $errors = json_decode((string)($job['errors_json'] ?? '[]'), true) ?: [];
        if ($job['status'] === 'completed') return $response->json($this->employeeImportProgress($job, $errors));

        $storageRoot = realpath(base_path('storage/app/hr-imports'));
        $filePath = realpath(base_path((string)$job['file_path']));
        if (!$storageRoot || !$filePath || !str_starts_with($filePath, $storageRoot . DIRECTORY_SEPARATOR)) {
            return $response->status(410)->json(['error' => 'The staged import file is no longer available.']);
        }
        $handle = fopen($filePath, 'rb');
        if (!$handle) return $response->status(500)->json(['error' => 'Could not read the staged CSV.']);
        fgetcsv($handle, null, ',', '"', ''); // header
        fseek($handle, (int)$job['next_offset']);

        $headers = [];
        $headerHandle = fopen($filePath, 'rb');
        if ($headerHandle) {
            $headers = fgetcsv($headerHandle, null, ',', '"', '') ?: [];
            fclose($headerHandle);
        }
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
        $headers = array_map(static fn($value) => strtolower(trim((string)$value)), $headers);
        $processed = 0;
        $imported = 0;
        $skipped = 0;
        $rowNumber = (int)$job['processed_rows'] + 2;

        while ($processed < 50 && ($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $offset = ftell($handle);
            if (count(array_filter($row, static fn($value) => trim((string)$value) !== '')) === 0) continue;
            $processed++;
            $record = [];
            foreach ($headers as $index => $name) $record[$name] = trim((string)($row[$index] ?? ''));
            $email = strtolower($record['email'] ?? '');
            $message = null;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = 'A valid email is required.';
            } else {
                $user = $db->selectOne(
                    "SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id
                     WHERE u.tenant_id=? AND LOWER(u.email)=? AND u.deleted_at IS NULL
                       AND r.slug NOT IN ('customer','platform_owner') LIMIT 1",
                    [$tenantId, $email]
                );
                if (!$user) $message = 'No active staff account matches this email.';
            }

            $employeeNumber = trim($record['employee_number'] ?? '');
            $hireDate = trim($record['hire_date'] ?? '');
            foreach ([['employee_number',40],['department',100],['job_title',120],['emergency_contact_name',150],['emergency_contact_phone',30]] as [$key,$max]) {
                if (strlen($record[$key] ?? '') > $max) $message = ucfirst(str_replace('_',' ',$key)) . " is limited to {$max} characters.";
            }
            if ($hireDate !== '' && !$this->validDate($hireDate)) $message = 'Hire date must use YYYY-MM-DD.';

            $amounts = [];
            foreach (['monthly_salary','monthly_allowance','monthly_deduction'] as $field) {
                $value = $record[$field] ?? '';
                if ($value === '') $value = '0';
                if (!is_numeric($value) || (float)$value < 0) {
                    $message = 'Monthly pay fields must be zero or a positive amount.';
                    break;
                }
                try { $amounts[] = Money::of((string)$value, $request->get('tenant')->currencyCode())->minor(); }
                catch (\Throwable) { $message = 'A monthly pay amount is invalid.'; break; }
            }

            if (!$message && $employeeNumber !== '') {
                $duplicate = $db->selectOne('SELECT user_id FROM hr_employee_profiles WHERE tenant_id=? AND employee_number=? AND user_id<>? LIMIT 1', [$tenantId, $employeeNumber, (int)$user['id']]);
                if ($duplicate) $message = 'Employee number is already assigned to another staff account.';
            }
            if (!$message) {
                try {
                    $db->statement(
                        "INSERT INTO hr_employee_profiles (tenant_id,user_id,employee_number,department,job_title,hire_date,monthly_salary_minor,monthly_allowance_minor,monthly_deduction_minor,emergency_contact_name,emergency_contact_phone)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE employee_number=VALUES(employee_number),department=VALUES(department),job_title=VALUES(job_title),hire_date=VALUES(hire_date),monthly_salary_minor=VALUES(monthly_salary_minor),monthly_allowance_minor=VALUES(monthly_allowance_minor),monthly_deduction_minor=VALUES(monthly_deduction_minor),emergency_contact_name=VALUES(emergency_contact_name),emergency_contact_phone=VALUES(emergency_contact_phone),updated_at=NOW()",
                        [$tenantId,(int)$user['id'],$employeeNumber?:null,trim($record['department']??'')?:null,trim($record['job_title']??'')?:null,$hireDate?:null,$amounts[0]??0,$amounts[1]??0,$amounts[2]??0,trim($record['emergency_contact_name']??'')?:null,trim($record['emergency_contact_phone']??'')?:null]
                    );
                    $imported++;
                } catch (\Throwable) {
                    $message = 'Could not save this row; check for duplicate employee details.';
                }
            }
            if ($message) {
                $skipped++;
                if (count($errors) < 100) $errors[] = ['row' => $rowNumber, 'message' => $message];
            }
            $rowNumber++;
            $job['next_offset'] = $offset;
        }
        $finished = feof($handle);
        fclose($handle);
        $db->statement(
            "UPDATE hr_employee_imports SET next_offset=?,processed_rows=processed_rows+?,imported_rows=imported_rows+?,skipped_rows=skipped_rows+?,errors_json=?,status=?,finished_at=IF(?='completed',NOW(),finished_at),updated_at=NOW() WHERE id=? AND tenant_id=?",
            [(int)$job['next_offset'],$processed,$imported,$skipped,json_encode($errors,JSON_UNESCAPED_UNICODE),$finished?'completed':'processing',$finished?'completed':'processing',$jobId,$tenantId]
        );
        $updated = $db->selectOne('SELECT * FROM hr_employee_imports WHERE id=? AND tenant_id=?', [$jobId,$tenantId]);
        if ($finished) @unlink($filePath);
        return $response->json($this->employeeImportProgress($updated ?: $job, $errors));
    }

    private function employeeImportProgress(array $job, array $errors): array
    {
        return ['status'=>$job['status'],'total_rows'=>(int)$job['total_rows'],'processed_rows'=>(int)$job['processed_rows'],
            'imported_rows'=>(int)$job['imported_rows'],'skipped_rows'=>(int)$job['skipped_rows'],'errors'=>$errors];
    }

    public function attendance(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.attendance.view');$tenantId=(int)$request->get('tenant')->id();
        $date=(string)$request->input('date',date('Y-m-d'));if(!$this->validDate($date))$date=date('Y-m-d');
        $db=Database::getInstance();
        $employees=$db->select("SELECT u.id,u.name,ep.employee_number,ep.department,a.status AS attendance_status,a.notes AS attendance_notes FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN hr_employee_profiles ep ON ep.user_id=u.id AND ep.tenant_id=u.tenant_id LEFT JOIN hr_attendance a ON a.user_id=u.id AND a.tenant_id=u.tenant_id AND a.work_date=? WHERE u.tenant_id=? AND u.status='active' AND u.deleted_at IS NULL AND r.slug<>'customer' ORDER BY u.name",[$date,$tenantId]);
        return $this->render($request,$response,'attendance',['title'=>'HR · Attendance','employees'=>$employees,'date'=>$date]);
    }

    public function recordAttendance(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.attendance.manage');$tenantId=(int)$request->get('tenant')->id();$actor=(int)($request->get('user')['id']??0);
        $userId=(int)$request->input('user_id',0);$date=(string)$request->input('work_date','');$status=(string)$request->input('status','');
        if(!$this->validDate($date)||$date>date('Y-m-d')||!in_array($status,['present','late','absent','on_leave'],true)) {Session::flash('error','Choose a valid work date and attendance status.');return $response->redirect('/hr/attendance');}
        $db=Database::getInstance();$exists=(int)$db->scalar("SELECT COUNT(*) FROM users WHERE id=? AND tenant_id=? AND status='active' AND deleted_at IS NULL",[$userId,$tenantId]);
        if(!$exists){Session::flash('error','Active employee not found.');return $response->redirect('/hr/attendance?date='.rawurlencode($date));}
        $notes=mb_substr(trim((string)$request->input('notes','')),0,500);
        $db->statement("INSERT INTO hr_attendance (tenant_id,user_id,work_date,status,notes,recorded_by) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),notes=VALUES(notes),recorded_by=VALUES(recorded_by),updated_at=NOW()",[$tenantId,$userId,$date,$status,$notes?:null,$actor]);
        Session::flash('success','Attendance saved.');return $response->redirect('/hr/attendance?date='.rawurlencode($date));
    }

    public function leave(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.leave.view');$tenantId=(int)$request->get('tenant')->id();
        $rows=Database::getInstance()->select("SELECT l.*,u.name AS employee_name,ep.employee_number,rv.name AS reviewer_name FROM hr_leave_requests l JOIN users u ON u.id=l.user_id LEFT JOIN hr_employee_profiles ep ON ep.user_id=u.id AND ep.tenant_id=u.tenant_id LEFT JOIN users rv ON rv.id=l.reviewed_by WHERE l.tenant_id=? ORDER BY FIELD(l.status,'pending','approved','rejected','cancelled'),l.start_date DESC LIMIT 250",[$tenantId]);
        return $this->render($request,$response,'leave',['title'=>'HR · Leave Requests','requests'=>$rows]);
    }

    public function reviewLeave(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('hr.leave.manage');$tenantId=(int)$request->get('tenant')->id();$id=(int)$request->route('id');$actor=(int)($request->get('user')['id']??0);
        $decision=(string)$request->input('decision','');if(!in_array($decision,['approved','rejected'],true)){Session::flash('error','Choose approve or reject.');return $response->redirect('/hr/leave');}
        $owner=(int)(Database::getInstance()->scalar("SELECT user_id FROM hr_leave_requests WHERE id=? AND tenant_id=? AND status='pending'",[$id,$tenantId])??0);
        if(!$owner||$owner===$actor){Session::flash('error',$owner?'You cannot review your own leave request.':'This leave request is no longer pending.');return $response->redirect('/hr/leave');}
        $affected=Database::getInstance()->statement("UPDATE hr_leave_requests SET status=?,reviewed_by=?,reviewed_at=NOW(),review_note=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND status='pending'",[$decision,$actor,mb_substr(trim((string)$request->input('review_note','')),0,500)?:null,$id,$tenantId]);
        Session::flash($affected?'success':'error',$affected?'Leave request '.$decision.'.':'This leave request is no longer pending.');return $response->redirect('/hr/leave');
    }

    public function payroll(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.view');$tenantId=(int)$request->get('tenant')->id();$db=Database::getInstance();
        $runs=$db->select("SELECT p.*,u.name AS created_by_name,a.name AS approved_by_name FROM payroll_runs p JOIN users u ON u.id=p.created_by LEFT JOIN users a ON a.id=p.approved_by WHERE p.tenant_id=? ORDER BY p.period DESC",[$tenantId]);
        return $this->render($request,$response,'payroll',['title'=>'HR · Payroll','runs'=>$runs]);
    }

    public function generatePayroll(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.manage');$tenant=$request->get('tenant');$tenantId=(int)$tenant->id();$actor=(int)($request->get('user')['id']??0);$period=(string)$request->input('period','');
        if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$period)||$period>date('Y-m')){Session::flash('error','Choose a valid current or previous payroll month.');return $response->redirect('/hr/payroll');}
        $db=Database::getInstance();$rows=$db->select("SELECT u.id,u.name,ep.employee_number,ep.department,ep.job_title,ep.monthly_salary_minor,ep.monthly_allowance_minor,ep.monthly_deduction_minor FROM users u JOIN roles r ON r.id=u.role_id JOIN hr_employee_profiles ep ON ep.user_id=u.id AND ep.tenant_id=u.tenant_id WHERE u.tenant_id=? AND u.status='active' AND u.deleted_at IS NULL AND r.slug<>'customer' AND ep.monthly_salary_minor>0 ORDER BY u.name",[$tenantId]);
        if(!$rows){Session::flash('error','No active employees have a monthly salary recorded. Add salary details in HR → Employees first.');return $response->redirect('/hr');}
        $periodStart=$period.'-01';$periodEnd=date('Y-m-t',strtotime($periodStart));$daysInPeriod=(int)date('t',strtotime($periodStart));
        $leaveRows=$db->select("SELECT user_id,SUM(DATEDIFF(LEAST(end_date,?),GREATEST(start_date,?))+1) AS unpaid_days FROM hr_leave_requests WHERE tenant_id=? AND status='approved' AND leave_type='unpaid' AND start_date<=? AND end_date>=? GROUP BY user_id",[$periodEnd,$periodStart,$tenantId,$periodEnd,$periodStart]);
        $unpaidDays=[];foreach($leaveRows as $leaveRow)$unpaidDays[(int)$leaveRow['user_id']]=(int)$leaveRow['unpaid_days'];
        $currency=$tenant->currencyCode();$gross=0;$deductions=0;$net=0;
        foreach($rows as &$row){$row['unpaid_leave_days']=$unpaidDays[(int)$row['id']]??0;$row['leave_deduction_minor']=(int)round((int)$row['monthly_salary_minor']*$row['unpaid_leave_days']/$daysInPeriod);$row['net_pay_minor']=(int)$row['monthly_salary_minor']+(int)$row['monthly_allowance_minor']-(int)$row['monthly_deduction_minor']-$row['leave_deduction_minor'];if($row['net_pay_minor']<0){Session::flash('error','An employee’s configured or unpaid-leave deduction exceeds gross salary; correct the HR records before generating payroll.');return $response->redirect('/hr');}$gross+=(int)$row['monthly_salary_minor']+(int)$row['monthly_allowance_minor'];$deductions+=(int)$row['monthly_deduction_minor']+$row['leave_deduction_minor'];$net+=$row['net_pay_minor'];}unset($row);
        try{$db->transaction(function()use($db,$tenantId,$period,$currency,$actor,$rows,$gross,$deductions,$net):void{
            $runId=$db->insert("INSERT INTO payroll_runs (tenant_id,period,currency_code,status,employee_count,gross_total_minor,deduction_total_minor,net_total_minor,created_by) VALUES (?,?,?,'draft',?,?,?, ?,?)",[$tenantId,$period,$currency,count($rows),$gross,$deductions,$net,$actor]);
            foreach($rows as $row)$db->insert("INSERT INTO payroll_items (tenant_id,payroll_run_id,user_id,employee_number,department,job_title,base_salary_minor,allowance_minor,deduction_minor,unpaid_leave_days,leave_deduction_minor,net_pay_minor) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",[$tenantId,$runId,$row['id'],$row['employee_number'],$row['department'],$row['job_title'],$row['monthly_salary_minor'],$row['monthly_allowance_minor'],$row['monthly_deduction_minor'],$row['unpaid_leave_days'],$row['leave_deduction_minor'],$row['net_pay_minor']]);
        });}catch(\Throwable $e){Session::flash('error','Could not generate payroll. This month may already have a payroll run.');return $response->redirect('/hr/payroll');}
        Session::flash('success',"Draft payroll for {$period} generated for ".count($rows).' employees.');return $response->redirect('/hr/payroll');
    }

    public function submitPayroll(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.manage');$tenantId=(int)$request->get('tenant')->id();$id=(int)$request->route('id');$actor=(int)($request->get('user')['id']??0);
        $count=Database::getInstance()->statement("UPDATE payroll_runs SET status='pending_approval',submitted_at=NOW(),updated_at=NOW() WHERE id=? AND tenant_id=? AND status='draft' AND created_by=?",[$id,$tenantId,$actor]);
        Session::flash($count?'success':'error',$count?'Payroll submitted to Finance for approval.':'Only the payroll preparer can submit a draft run.');return $response->redirect('/hr/payroll');
    }

    public function approvePayroll(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.approve');$tenantId=(int)$request->get('tenant')->id();$id=(int)$request->route('id');$actor=(int)($request->get('user')['id']??0);$db=Database::getInstance();
        $run=$db->selectOne("SELECT created_by FROM payroll_runs WHERE id=? AND tenant_id=? AND status='pending_approval'",[$id,$tenantId]);
        if(!$run||(int)$run['created_by']===$actor){Session::flash('error','A different authorized user must approve this submitted payroll.');return $response->redirect('/hr/payroll');}
        $db->statement("UPDATE payroll_runs SET status='approved',approved_by=?,approved_at=NOW(),updated_at=NOW() WHERE id=? AND tenant_id=? AND status='pending_approval'",[$actor,$id,$tenantId]);Session::flash('success','Payroll approved.');return $response->redirect('/hr/payroll/'.$id);
    }

    public function markPayrollPaid(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.pay');$tenantId=(int)$request->get('tenant')->id();$id=(int)$request->route('id');$actor=(int)($request->get('user')['id']??0);
        $method=(string)$request->input('payment_method','');$reference=mb_substr(trim((string)$request->input('payment_reference','')),0,120);
        if(!in_array($method,['bank','mpesa','cash','other'],true)){Session::flash('error','Choose how the payroll was disbursed.');return $response->redirect('/hr/payroll/'.$id);}
        $changed=Database::getInstance()->statement("UPDATE payroll_runs SET status='paid',paid_by=?,paid_at=NOW(),payment_method=?,payment_reference=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND status='approved'",[$actor,$method,$reference?:null,$id,$tenantId]);Session::flash($changed?'success':'error',$changed?'Payroll marked paid.':'Only an approved payroll run can be marked paid.');return $response->redirect('/hr/payroll/'.$id);
    }

    public function payrollDetail(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.view');$tenantId=(int)$request->get('tenant')->id();$id=(int)$request->route('id');$db=Database::getInstance();
        $run=$db->selectOne("SELECT p.*,c.name AS created_by_name,a.name AS approved_by_name FROM payroll_runs p JOIN users c ON c.id=p.created_by LEFT JOIN users a ON a.id=p.approved_by WHERE p.id=? AND p.tenant_id=?",[$id,$tenantId]);if(!$run)return $response->status(404)->view('errors/404');
        $items=$db->select("SELECT i.*,u.name,u.phone,u.email FROM payroll_items i JOIN users u ON u.id=i.user_id WHERE i.payroll_run_id=? AND i.tenant_id=? ORDER BY u.name",[$id,$tenantId]);
        return $this->render($request,$response,'payroll_detail',['title'=>'Payroll '.$run['period'],'run'=>$run,'items'=>$items]);
    }

    /** Download a complete payroll register for one generated run. */
    public function payrollPdf(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('payroll.view');
        $tenant = $request->get('tenant');
        $tenantId = (int)$tenant->id();
        $id = (int)$request->route('id');
        $db = Database::getInstance();
        $run = $db->selectOne(
            "SELECT p.*,c.name AS created_by_name,a.name AS approved_by_name,f.name AS paid_by_name
             FROM payroll_runs p JOIN users c ON c.id=p.created_by
             LEFT JOIN users a ON a.id=p.approved_by LEFT JOIN users f ON f.id=p.paid_by
             WHERE p.id=? AND p.tenant_id=?",
            [$id, $tenantId]
        );
        if (!$run) return $response->status(404)->view('errors/404');
        $items = $db->select(
            "SELECT i.*,u.name FROM payroll_items i
             JOIN users u ON u.id=i.user_id AND u.tenant_id=i.tenant_id
             WHERE i.payroll_run_id=? AND i.tenant_id=? ORDER BY u.name",
            [$id, $tenantId]
        );

        $currency = (string)$run['currency_code'];
        $money = static fn(int $minor): string => e(Money::ofMinor($minor, $currency)->format());
        $rows = '';
        foreach ($items as $item) {
            $rows .= '<tr><td>' . e($item['name']) . '<br><small>' . e($item['employee_number'] ?? '') . '</small></td>'
                . '<td>' . e($item['department'] ?? '-') . '</td>'
                . '<td class="num">' . $money((int)$item['base_salary_minor']) . '</td>'
                . '<td class="num">' . $money((int)$item['allowance_minor']) . '</td>'
                . '<td class="num">' . $money((int)$item['deduction_minor']) . '</td>'
                . '<td class="num">' . (int)$item['unpaid_leave_days'] . ' days / ' . $money((int)$item['leave_deduction_minor']) . '</td>'
                . '<td class="num"><strong>' . $money((int)$item['net_pay_minor']) . '</strong></td></tr>';
        }
        if ($rows === '') $rows = '<tr><td colspan="7">No employees were included in this payroll run.</td></tr>';

        $paidInfo = '';
        if ($run['status'] === 'paid') {
            $paidInfo = '<p class="meta">Paid on ' . e(date('d M Y H:i', strtotime((string)$run['paid_at'])))
                . ' via ' . e(strtoupper((string)($run['payment_method'] ?? 'other')))
                . (!empty($run['payment_reference']) ? ' · Reference ' . e($run['payment_reference']) : '')
                . (!empty($run['paid_by_name']) ? ' · Recorded by ' . e($run['paid_by_name']) : '') . '</p>';
        }
        $bodyText = \theme_color('text');
        $mutedText = \theme_color('text-muted');
        $border = \theme_color('surface-border');
        $tint = \theme_color('surface-tint');
        $sidebar = \theme_color('sidebar-bg');
        $sidebarText = \theme_color('sidebar-text');
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>
            @page{margin:28px 30px}body{font-family:DejaVu Sans,Arial,sans-serif;font-size:9px;color:' . $bodyText . '}
            h1{font-size:20px;margin:0 0 4px}.meta{color:' . $mutedText . ';margin:4px 0}
            .summary{margin:14px 0;padding:10px;background:' . $tint . ';border:1px solid ' . $border . '}
            table{width:100%;border-collapse:collapse;margin-top:12px}thead{display:table-header-group}
            th{background:' . $sidebar . ';color:' . $sidebarText . ';text-align:left}th,td{border:1px solid ' . $border . ';padding:6px;vertical-align:top}
            tr{page-break-inside:avoid}tbody tr:nth-child(even){background:' . $tint . '}.num{text-align:right;white-space:nowrap}
            small{color:' . $mutedText . '}.footer{margin-top:16px;font-size:8px;color:' . $mutedText . '}
        </style></head><body><h1>' . e($tenant->productName()) . ' - Payroll Register</h1>'
            . '<p class="meta">Pay period: <strong>' . e($run['period']) . '</strong> · Status: <strong>' . e(ucwords(str_replace('_', ' ', $run['status']))) . '</strong></p>'
            . '<p class="meta">Prepared by ' . e($run['created_by_name'])
            . (!empty($run['approved_by_name']) ? ' · Approved by ' . e($run['approved_by_name']) : '') . '</p>' . $paidInfo
            . '<div class="summary">Employees: <strong>' . count($items) . '</strong> &nbsp; Gross: <strong>' . $money((int)$run['gross_total_minor'])
            . '</strong> &nbsp; Deductions: <strong>' . $money((int)$run['deduction_total_minor'])
            . '</strong> &nbsp; Net payable: <strong>' . $money((int)$run['net_total_minor']) . '</strong></div>'
            . '<table><thead><tr><th>Employee</th><th>' . e(t('common.auto.department')) . '</th><th>' . e(t('common.auto.base_salary')) . '</th><th>' . e(t('common.auto.allowance')) . '</th><th>' . e(t('common.auto.regular_deduction')) . '</th><th>' . e(t('common.auto.unpaid_leave')) . '</th><th>Net pay</th></tr></thead><tbody>'
            . $rows . '</tbody></table><p class="footer">Generated ' . e(date('d M Y H:i')) . '</p></body></html>';
        $html = \App\Services\PdfBranding::decorate($html, $tenant, 'Payroll Register ' . $run['period']);
        $pdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        return $response->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="payroll-' . preg_replace('/[^0-9-]/', '', (string)$run['period']) . '.pdf"')
            ->binary($pdf->output(), 'application/pdf');
    }

    /** Download the current worker's payslip from a paid payroll run only. */
    public function myPayrollPdf(Request $request, Response $response): Response
    {
        $tenant = $request->get('tenant');
        $tenantId = (int)$tenant->id();
        $userId = (int)($request->get('user')['id'] ?? 0);
        $id = (int)$request->route('id');
        $item = Database::getInstance()->selectOne(
            "SELECT i.*,u.name,p.period,p.currency_code,p.paid_at,p.payment_method,p.payment_reference
             FROM payroll_items i
             JOIN payroll_runs p ON p.id=i.payroll_run_id AND p.tenant_id=i.tenant_id
             JOIN users u ON u.id=i.user_id AND u.tenant_id=i.tenant_id
             WHERE i.payroll_run_id=? AND i.tenant_id=? AND i.user_id=? AND p.status='paid'",
            [$id, $tenantId, $userId]
        );
        if (!$item) return $response->status(404)->view('errors/404');

        $currency = (string)$item['currency_code'];
        $money = static fn(int $minor): string => e(Money::ofMinor($minor, $currency)->format());
        $paidOn = $item['paid_at'] ? date('d M Y H:i', strtotime((string)$item['paid_at'])) : '-';
        $bodyText = \theme_color('text');
        $mutedText = \theme_color('text-muted');
        $border = \theme_color('surface-border');
        $tint = \theme_color('surface-tint');
        $sidebar = \theme_color('sidebar-bg');
        $html = '<!doctype html><html><head><meta charset="utf-8"><style>
            @page{margin:42px}body{font-family:DejaVu Sans,Arial,sans-serif;color:' . $bodyText . ';font-size:11px}
            h1{font-size:22px;margin:0 0 4px}h2{font-size:14px;margin:22px 0 8px;color:' . $bodyText . '}
            .muted{color:' . $mutedText . '}.panel{border:1px solid ' . $border . ';background:' . $tint . ';padding:14px;margin:16px 0}
            table{width:100%;border-collapse:collapse}td{border-bottom:1px solid ' . $border . ';padding:9px 4px}
            td:last-child{text-align:right;font-weight:bold;white-space:nowrap}.total{font-size:14px;border-top:2px solid ' . $sidebar . '}
            .footer{margin-top:26px;color:' . $mutedText . ';font-size:9px}
        </style></head><body><h1>' . e($tenant->productName()) . '</h1><p class="muted">' . e(t('common.auto.employee_payslip')) . '</p>'
            . '<div class="panel"><strong>' . e($item['name']) . '</strong><br>' . e($item['employee_number'] ?? '')
            . (!empty($item['department']) ? ' · ' . e($item['department']) : '')
            . '<br>Pay period: ' . e($item['period']) . '<br>Paid on: ' . e($paidOn)
            . '<br>Payment method: ' . e(strtoupper((string)($item['payment_method'] ?? 'other')))
            . (!empty($item['payment_reference']) ? '<br>Reference: ' . e($item['payment_reference']) : '') . '</div>'
            . '<h2>' . e(t('common.auto.pay_details')) . '</h2><table>'
            . '<tr><td>' . e(t('common.auto.base_salary')) . '</td><td>' . $money((int)$item['base_salary_minor']) . '</td></tr>'
            . '<tr><td>' . e(t('common.auto.allowance')) . '</td><td>' . $money((int)$item['allowance_minor']) . '</td></tr>'
            . '<tr><td>' . e(t('common.auto.regular_deductions')) . '</td><td>- ' . $money((int)$item['deduction_minor']) . '</td></tr>'
            . '<tr><td>Unpaid leave (' . (int)$item['unpaid_leave_days'] . ' days)</td><td>- ' . $money((int)$item['leave_deduction_minor']) . '</td></tr>'
            . '<tr class="total"><td>Net paid</td><td>' . $money((int)$item['net_pay_minor']) . '</td></tr>'
            . '</table><p class="footer">Generated electronically on ' . e(date('d M Y H:i')) . '.</p></body></html>';
        $html = \App\Services\PdfBranding::decorate($html, $tenant, 'Payslip ' . $item['period']);
        $pdf = new \Dompdf\Dompdf(['enable_remote' => false]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->render();
        return $response->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="payslip-' . preg_replace('/[^0-9-]/', '', (string)$item['period']) . '.pdf"')
            ->binary($pdf->output(), 'application/pdf');
    }

    public function myPayroll(Request $request, Response $response): Response
    {
        $user=$request->get('user');$rows=Database::getInstance()->select("SELECT i.*,p.period,p.currency_code,p.paid_at FROM payroll_items i JOIN payroll_runs p ON p.id=i.payroll_run_id AND p.tenant_id=i.tenant_id WHERE i.tenant_id=? AND i.user_id=? AND p.status='paid' ORDER BY p.period DESC",[(int)$request->get('tenant')->id(),(int)($user['id']??0)]);
        return $this->render($request,$response,'my_payroll',['title'=>'My Payslips','items'=>$rows]);
    }

    public function myLeave(Request $request, Response $response): Response
    {
        $user=$request->get('user');$rows=Database::getInstance()->select("SELECT * FROM hr_leave_requests WHERE tenant_id=? AND user_id=? ORDER BY created_at DESC",[(int)$request->get('tenant')->id(),(int)($user['id']??0)]);
        return $this->render($request,$response,'my_leave',['title'=>'My Leave','requests'=>$rows]);
    }

    public function requestLeave(Request $request, Response $response): Response
    {
        $tenantId=(int)$request->get('tenant')->id();$userId=(int)($request->get('user')['id']??0);$type=(string)$request->input('leave_type','annual');$start=(string)$request->input('start_date','');$end=(string)$request->input('end_date','');$reason=mb_substr(trim((string)$request->input('reason','')),0,1000);
        if(!in_array($type,['annual','sick','compassionate','unpaid','other'],true)||!$this->validDate($start)||!$this->validDate($end)||$start>$end||$reason===''){Session::flash('error','Complete the leave type, valid dates and reason.');return $response->redirect('/my/leave');}
        Database::getInstance()->insert("INSERT INTO hr_leave_requests (tenant_id,user_id,leave_type,start_date,end_date,reason) VALUES (?,?,?,?,?,?)",[$tenantId,$userId,$type,$start,$end,$reason]);Session::flash('success','Leave request sent to HR.');return $response->redirect('/my/leave');
    }

    private function validDate(string $value): bool { $d=\DateTime::createFromFormat('!Y-m-d',$value);return $d!==false&&$d->format('Y-m-d')===$value; }

    private function render(Request $request,Response $response,string $view,array $data):Response
    {
        $data+=['locale'=>$request->get('locale','en'),'isRtl'=>$request->get('is_rtl',false),'tenant'=>$request->get('tenant'),'user'=>$request->get('user'),'gate'=>$request->get('gate')];
        ob_start();extract($data);include base_path('app/Views/admin/hr/'.$view.'.php');$content=ob_get_clean();
        return $response->view('layouts/app',$data+['content'=>$content]);
    }
}
