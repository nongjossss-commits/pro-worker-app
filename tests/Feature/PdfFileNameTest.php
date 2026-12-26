<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\PdfTemplate;
use App\Services\PdfGeneratorService;
use Tests\TestCase;

/**
 * Automated PDF file names (owner, 2026-12-26): the English name first (Thai only when there is
 * no English name), and spaces — no underscores.
 */
class PdfFileNameTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private function fileName(array $emp): string
    {
        $t = new PdfTemplate(['name' => 'ตม.7']);
        $e = new Employee();
        $e->setRawAttributes(array_merge(['id' => 7284, 'employeeNameEn' => null, 'employeeNameTh' => null], $emp), true);

        return app(PdfGeneratorService::class)->generateFilename($t, $e);
    }

    public function test_english_name_first_with_spaces(): void
    {
        $this->assertSame('ตม.7 NAING YE AUNG 7284.pdf', $this->fileName(['employeeNameEn' => 'NAING YE AUNG', 'employeeNameTh' => 'เนียง เย อ่อง']));
        $this->assertSame('ตม.7 ชาน มา อ่อง 7284.pdf', $this->fileName(['employeeNameTh' => 'ชาน มา อ่อง']));
        $this->assertSame('ตม.7 Unknown 7284.pdf', $this->fileName([]));
        // characters a file name can't hold become spaces
        $this->assertSame('ตม.7 A B 7284.pdf', $this->fileName(['employeeNameEn' => 'A/B']));
        $this->assertStringNotContainsString('_', $this->fileName(['employeeNameEn' => 'MIN MIN THEIN HTOO']));
    }

    public function test_excel_and_csv_names_have_spaces_not_underscores(): void
    {
        $this->assertSame('employers export 2026-12-26.xlsx', \App\Support\DownloadFileName::spaced('employers_export_2026-12-26.xlsx'));
        $this->assertSame('notifications ninety day report 2026-12-26.csv', \App\Support\DownloadFileName::spaced('notifications_ninety_day_report_2026-12-26.csv'));

        \Spatie\Permission\Models\Role::findOrCreate('super-admin');
        $this->actingAs(\App\Models\User::factory()->create()->assignRole('super-admin'));
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $res = $this->get(route('employers.export'));
        $res->assertOk();
        $cd = rawurldecode((string) $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('employers export '.date('Y-m-d').'.xlsx', $cd);
    }
}
