<?php

namespace Tests\Feature;

use App\Services\PdfGeneratorService;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

/**
 * 2026-12-17
 *  - the real stamp size (mm) set on the employer is printed at that size, even when it is
 *    bigger than the template's stamp box (it used to shrink to the box)
 *  - signature / stamp pictures link to /storage/... (the public disk), not /private-files/...
 */
class StampSizeAndSignatureUrlTest extends TestCase
{
    private function drawStamp(float $areaW, float $areaH, ?float $realW, ?float $realH): array
    {
        $png = tempnam(sys_get_temp_dir(), 'stmp') . '.png';
        $img = imagecreatetruecolor(100, 100);
        imagepng($img, $png);
        imagedestroy($img);

        $pdf = new class extends Fpdi {
            public array $drawn = [];

            public function Image($file, $x = null, $y = null, $w = 0, $h = 0, $type = '', $link = '')
            {
                $this->drawn = compact('x', 'y', 'w', 'h');
            }
        };
        $pdf->AddPage('P', [210, 297]);

        $service = app(PdfGeneratorService::class);
        $m = new \ReflectionMethod($service, 'renderStampWithAspect');
        $m->setAccessible(true);
        $m->invoke($service, $pdf, $png, 100.0, 100.0, $areaW, $areaH, $realW, $realH);
        @unlink($png);

        return $pdf->drawn;
    }

    public function test_real_size_bigger_than_the_box_is_printed_at_real_size(): void
    {
        $d = $this->drawStamp(17, 24, 40, 40);
        $this->assertEqualsWithDelta(40, $d['w'], 0.01);
        $this->assertEqualsWithDelta(40, $d['h'], 0.01);
        // centred on the box: box centre is (108.5, 112)
        $this->assertEqualsWithDelta(108.5 - 20, $d['x'], 0.01);
        $this->assertEqualsWithDelta(112 - 20, $d['y'], 0.01);
    }

    public function test_real_size_smaller_than_the_box_is_unchanged(): void
    {
        $d = $this->drawStamp(50, 50, 30, 30);
        $this->assertEqualsWithDelta(30, $d['w'], 0.01);
        $this->assertEqualsWithDelta(110, $d['x'], 0.01);
    }

    public function test_size_bigger_than_the_page_shrinks_to_fit_on_the_page(): void
    {
        $d = $this->drawStamp(17, 24, 300, 300);
        $this->assertEqualsWithDelta(210, $d['w'], 0.01);
        $this->assertGreaterThanOrEqual(0, $d['x']);
        $this->assertLessThanOrEqual(297, $d['y'] + $d['h'] + 0.01);
    }

    public function test_no_real_size_still_fits_inside_the_box(): void
    {
        $d = $this->drawStamp(17, 24, null, null);
        $this->assertEqualsWithDelta(17, $d['w'], 0.01);
        $this->assertEqualsWithDelta(17, $d['h'], 0.01);
    }

    public function test_signature_pages_link_to_the_public_storage_address(): void
    {
        $this->assertStringContainsString('/storage/signatures/x.png', Storage::disk('public')->url('signatures/x.png'));

        // a bare Storage::url() uses the default (private) disk → /private-files/… → broken picture
        $bad = [];
        foreach (['admin/witnesses/index', 'agents/edit', 'employers/edit', 'importers/edit', 'previews/_importer_data',
            'super-admin/download-profiles/edit', 'super-admin/settings'] as $view) {
            $src = file_get_contents(resource_path('views/' . $view . '.blade.php'));
            if (preg_match('/(?<![>\w])Storage::url\(/', $src)) {
                $bad[] = $view;
            }
        }
        $this->assertSame([], $bad);
    }
}
