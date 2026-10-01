<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EprReportModel;
use PHPUnit\Framework\TestCase;

class EprReportModelTest extends TestCase
{
    public function test_summarize_statuses_uses_current_epr_labels(): void
    {
        $rows = [
            ['status' => 'compliant'],
            ['status' => 'non_compliant'],
            ['status' => 'submitted'],
            ['status' => 'draft'],
            ['status' => 'draft'],
            ['status' => 'compliant'],
        ];

        $summary = EprReportModel::summarizeStatuses($rows);

        $this->assertSame(6, $summary['total_reports']);
        $this->assertSame(2, $summary['compliant']);
        $this->assertSame(1, $summary['non_compliant']);
        $this->assertSame(1, $summary['pending_review']);
        $this->assertSame(2, $summary['draft']);
    }
}
