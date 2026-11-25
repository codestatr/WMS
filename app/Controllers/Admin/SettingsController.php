<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\{Application, Database, Request, Response, Session};
use App\Services\SecretsService;

/**
 * SettingsController — tenant settings management.
 *
 * Tabs:
 *   branding        — product name, logo, colours, footer credit
 *   billing         — currency, invoice prefix, tax rates, grace days, dunning
 *   integrations    — M-Pesa, Africa's Talking SMS/USSD, KRA eTIMS, generic SMS gateway
 *   notifications   — per-event channel toggle (email/SMS/in-app), sender IDs
 *   content         — privacy policy HTML, terms HTML, USSD service code
 *   security        — 2FA enforcement, session timeout, password policy
 *
 * All settings are stored as key→value rows in tenant_settings.
 * Sensitive values (API keys, private keys) go into tenant_secrets.
 *
 * Permissions:
 *   settings.view   → read
 *   settings.manage → write
 */
class SettingsController
{
    public function __construct(private ?SecretsService $secrets = null) {}

    // Keys stored in tenant_settings (non-sensitive)
    private const SETTING_KEYS = [
        // Branding
        'product_name', 'primary_color', 'footer_credit_visible', 'logo_path',
        'contact_phone', 'contact_email', 'contact_website', 'contact_address',
        'brand_tagline', 'registration_number', 'tax_id', 'postal_address', 'company_city',
        'support_url', 'facebook_url', 'linkedin_url', 'instagram_url',
        'document_accent_color', 'document_accent_mode', 'footer_note', 'logo_position', 'logo_size',
        // Billing
        'currency_code', 'invoice_prefix', 'default_tax_rate', 'grace_days',
        'dunning_enabled', 'dunning_day_1', 'dunning_day_2', 'dunning_day_3',
        // Integrations (non-secret)
        'sms_provider', 'sms_username', 'sms_sender_id', 'sms_env',
        'ussd_provider', 'ussd_service_code',
        'mpesa_env', 'mpesa_shortcode', 'mpesa_transaction_type',
        'kra_etims_device_serial', 'kra_etims_taxpayer_pin',
        'kra_etims_sandbox', 'kra_etims_private_key_path',
        'dumping_alert_email',
        // Notification toggles
        'notify_invoice_email', 'notify_invoice_sms',
        'notify_payment_email', 'notify_payment_sms',
        'notify_schedule_email', 'notify_schedule_sms',
        'notify_ticket_email', 'notify_ticket_sms',
        // Content
        'privacy_policy_html', 'terms_html',
        // Security
        'require_2fa', 'session_timeout_minutes', 'min_password_length',
    ];

    // ── Show / Save ───────────────────────────────────────────────────────────

    public function show(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.view');
        $tenantId = $request->get('tenant')->id();
        $db       = Database::getInstance();
        $tab      = $request->input('tab', 'branding');

        // Load all settings for this tenant
        $rawSettings = $db->select(
            "SELECT `key`, `value` FROM tenant_settings WHERE tenant_id=?", [$tenantId]
        );
        $settings = [];
        foreach ($rawSettings as $row) {
            $settings[$row['key']] = $row['value'];
        }
        unset($settings['mpesa_passkey']);

        // Also pull tenant table values that can be updated here
        $tenant = $db->selectOne("SELECT * FROM tenants WHERE id=? LIMIT 1", [$tenantId]);

        // Merge tenant columns into settings for the form
        foreach (['product_name', 'primary_color', 'default_locale', 'timezone', 'currency_code', 'invoice_prefix'] as $col) {
            if (!isset($settings[$col]) && isset($tenant[$col])) {
                $settings[$col] = $tenant[$col];
            }
        }

        $locales    = $db->select("SELECT code, name_en FROM locales WHERE enabled=1 ORDER BY tier, name_en", []);
        $timezones  = \DateTimeZone::listIdentifiers(\DateTimeZone::AFRICA);
        $categories = $db->select(
            "SELECT id, name FROM waste_categories WHERE (tenant_id=? OR tenant_id IS NULL) AND is_active=1 ORDER BY name",
            [$tenantId]
        );
        $secretStatus = [];
        foreach ([
            'mpesa_consumer_key', 'mpesa_consumer_secret', 'mpesa_passkey',
            'mpesa_initiator_name', 'mpesa_initiator_password',
        ] as $secretKey) {
            $secretStatus[$secretKey] = $this->secretStore()->has($tenantId, $secretKey);
        }

        return $this->view($response, $request, 'admin/settings/index', [
            'title'      => 'Settings',
            'tab'        => $tab,
            'settings'   => $settings,
            'tenant'     => $tenant,
            'locales'    => $locales,
            'timezones'  => $timezones,
            'categories' => $categories,
            'secretStatus' => $secretStatus,
        ]);
    }

    public function save(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $tenantId = $request->get('tenant')->id();
        $tab      = $request->input('tab', 'branding');
        $db       = Database::getInstance();

        if ($tab === 'integrations') {
            $mpesaEnv = $request->input('mpesa_env');
            $mpesaType = $request->input('mpesa_transaction_type');
            if ($mpesaEnv !== null && !in_array($mpesaEnv, ['sandbox', 'production'], true)) {
                Session::flash('error', 'Choose a valid M-Pesa environment.');
                return $response->redirect('/settings?tab=integrations');
            }
            if ($mpesaType !== null && !in_array($mpesaType, ['CustomerPayBillOnline', 'CustomerBuyGoodsOnline'], true)) {
                Session::flash('error', 'Choose a valid M-Pesa STK transaction type.');
                return $response->redirect('/settings?tab=integrations');
            }
        }

        if ($tab === 'branding') {
            $color = trim((string) $request->input('primary_color', ''));
            if ($color !== '' && !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color)) {
                Session::flash('error', 'Enter a valid brand colour.');
                return $response->redirect('/settings?tab=branding');
            }
            $email = trim((string) $request->input('contact_email', ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Session::flash('error', 'Enter a valid company contact email.');
                return $response->redirect('/settings?tab=branding');
            }
            foreach (['contact_website', 'support_url', 'facebook_url', 'linkedin_url', 'instagram_url'] as $urlKey) {
                $url = trim((string) $request->input($urlKey, ''));
                if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('/^https?:\/\//i', $url))) {
                    Session::flash('error', 'Enter valid website and social links beginning with http:// or https://.');
                    return $response->redirect('/settings?tab=branding');
                }
            }
            $accentMode = (string) $request->input('document_accent_mode', 'system');
            if (!in_array($accentMode, ['system', 'custom'], true)) {
                Session::flash('error', 'Choose a valid document colour mode.');
                return $response->redirect('/settings?tab=branding');
            }
            $accent = trim((string) $request->input('document_accent_color', ''));
            if ($accent !== '' && !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $accent)) {
                Session::flash('error', 'Enter a valid document accent colour.');
                return $response->redirect('/settings?tab=branding');
            }
            $logoPosition = (string) $request->input('logo_position', 'left');
            $logoSize = (string) $request->input('logo_size', 'medium');
            if (!in_array($logoPosition, ['left', 'center', 'right'], true)
                || !in_array($logoSize, ['small', 'medium', 'large'], true)) {
                Session::flash('error', 'Choose a valid logo layout.');
                return $response->redirect('/settings?tab=branding');
            }
        }

        // Collect values for the current tab
        $tabKeys  = $this->keysForTab($tab);
        $saved    = 0;

        foreach ($tabKeys as $key) {
            $raw = $request->input($key);
            if ($raw === null) continue;

            $value = is_array($raw) ? implode(',', $raw) : mb_substr(trim((string)$raw), 0, 5000);

            // Checkboxes
            if (in_array($key, ['footer_credit_visible','dunning_enabled','require_2fa',
                'notify_invoice_email','notify_invoice_sms','notify_payment_email',
                'notify_payment_sms','notify_schedule_email','notify_schedule_sms',
                'notify_ticket_email','notify_ticket_sms','kra_etims_sandbox'], true)) {
                $value = $request->bool($key, false) ? '1' : '0';
            }

            $db->statement(
                "INSERT INTO tenant_settings (tenant_id, `key`, `value`, updated_at)
                 VALUES (?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()",
                [$tenantId, $key, $value]
            );
            $saved++;
        }

        if ($tab === 'integrations') {
            foreach ([
                'mpesa_consumer_key', 'mpesa_consumer_secret', 'mpesa_passkey',
                'mpesa_initiator_name', 'mpesa_initiator_password',
            ] as $secretKey) {
                $secretValue = trim((string) $request->input($secretKey, ''));
                if ($secretValue !== '') {
                    $this->secretStore()->put($tenantId, $secretKey, $secretValue);
                    $saved++;
                }
            }
        }

        // Sync select fields back to tenants table too
        $syncCols = ['currency_code', 'invoice_prefix', 'default_locale', 'timezone', 'product_name', 'primary_color'];
        $updates  = [];
        $upBinds  = [];
        foreach ($syncCols as $col) {
            $val = $request->input($col);
            if ($val !== null && in_array($col, $tabKeys, true)) {
                $updates[]  = "`{$col}` = ?";
                $upBinds[]  = mb_substr(trim((string)$val), 0, 255);
            }
        }
        if ($updates) {
            $upBinds[] = $tenantId;
            $db->statement(
                "UPDATE tenants SET " . implode(', ', $updates) . ", updated_at=NOW() WHERE id=?",
                $upBinds
            );
        }

        Session::flash('success', ucfirst($tab) . ' settings saved.');
        return $response->redirect('/settings?tab=' . urlencode($tab));
    }

    // ── Logo upload ───────────────────────────────────────────────────────────

    public function updateTheme(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $theme = (string)$request->input('theme', '');
        if (!in_array($theme, ['light', 'dark'], true)) {
            return $response->status(422)->json(['error' => 'Choose light or dark mode.']);
        }

        Database::getInstance()->statement(
            "INSERT INTO tenant_settings (tenant_id, `key`, `value`, updated_at)
             VALUES (?, 'theme_mode', ?, NOW())
             ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()",
            [(int)$request->get('tenant')->id(), $theme]
        );
        return $response->json(['ok' => true, 'theme' => $theme]);
    }

    public function uploadLogo(Request $request, Response $response): Response
    {
        $request->get('gate')?->authorize('settings.manage');
        $tenantId = $request->get('tenant')->id();

        $file = $_FILES['logo'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Upload failed or no file selected.');
            return $response->redirect('/settings?tab=branding');
        }

        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $image = @getimagesize($file['tmp_name']);
        $validImageTypes = [
            'image/png'  => ['png'],
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/webp' => ['webp'],
        ];
        if (!$image || !isset($validImageTypes[$image['mime']])
            || !in_array($ext, $validImageTypes[$image['mime']], true)) {
            Session::flash('error', 'Choose a valid PNG, JPG, or WebP image.');
            return $response->redirect('/settings?tab=branding');
        }

        // Max 500 KB
        if ($file['size'] > 512000) {
            Session::flash('error', 'Logo file must be under 500 KB.');
            return $response->redirect('/settings?tab=branding');
        }

        $dir      = storage_path("tenants/{$tenantId}/");
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $filename = 'logo_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest     = $dir . $filename;

        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            Session::flash('error', 'Could not save uploaded file.');
            return $response->redirect('/settings?tab=branding');
        }

        $path = "tenants/{$tenantId}/{$filename}";
        $db   = Database::getInstance();
        $db->statement(
            "INSERT INTO tenant_settings (tenant_id, `key`, `value`, updated_at)
             VALUES (?,?,?,NOW())
             ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()",
            [$tenantId, 'logo_path', $path]
        );
        $db->statement("UPDATE tenants SET logo_path=?, updated_at=NOW() WHERE id=?", [$path, $tenantId]);

        Session::flash('success', 'Logo uploaded.');
        return $response->redirect('/settings?tab=branding');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function keysForTab(string $tab): array
    {
        return match ($tab) {
            'branding'      => ['product_name', 'primary_color', 'footer_credit_visible', 'default_locale', 'timezone',
                                'contact_phone', 'contact_email', 'contact_website', 'contact_address',
                                'brand_tagline', 'registration_number', 'tax_id', 'postal_address', 'company_city',
                                'support_url', 'facebook_url', 'linkedin_url', 'instagram_url',
                                'document_accent_color', 'document_accent_mode', 'footer_note', 'logo_position', 'logo_size'],
            'billing'       => ['currency_code', 'invoice_prefix', 'default_tax_rate', 'grace_days',
                                'dunning_enabled', 'dunning_day_1', 'dunning_day_2', 'dunning_day_3'],
            'integrations'  => ['sms_provider', 'sms_username', 'sms_sender_id', 'sms_env',
                                'ussd_provider', 'ussd_service_code', 'dumping_alert_email',
                                'mpesa_env', 'mpesa_shortcode', 'mpesa_transaction_type',
                                'kra_etims_device_serial', 'kra_etims_taxpayer_pin',
                                'kra_etims_sandbox', 'kra_etims_private_key_path'],
            'notifications' => ['notify_invoice_email', 'notify_invoice_sms',
                                'notify_payment_email', 'notify_payment_sms',
                                'notify_schedule_email', 'notify_schedule_sms',
                                'notify_ticket_email', 'notify_ticket_sms'],
            'content'       => ['privacy_policy_html', 'terms_html', 'ussd_service_code'],
            'security'      => ['require_2fa', 'session_timeout_minutes', 'min_password_length'],
            default         => [],
        };
    }

    private function secretStore(): SecretsService
    {
        return $this->secrets ??= Application::getInstance()->make(SecretsService::class);
    }

    private function view(Response $res, Request $req, string $view, array $data): Response
    {
        ob_start();
        extract(array_merge($data, [
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
        $file = base_path("app/Views/{$view}.php");
        if (file_exists($file)) include $file;
        $content = ob_get_clean();

        return $res->view('layouts/app', array_merge($data, [
            'content' => $content,
            'locale' => $req->get('locale', 'en'),
            'isRtl'  => $req->get('is_rtl', false),
            'tenant' => $req->get('tenant'),
            'user'   => $req->get('user'),
            'gate'   => $req->get('gate'),
        ]));
    }
}
