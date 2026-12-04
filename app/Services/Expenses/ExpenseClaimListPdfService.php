<?php

namespace App\Services\Expenses;

use App\Services\BrandService;
use Carbon\Carbon;
use ReflectionClass;
use setasign\Fpdi\Fpdi;

/**
 * A printable summary of the Expense Claims list (2026-12-02) — whatever is
 * filtered on the "claims" tab (status + search + date range): one row per
 * claim, then day / week / month subtotals. Same FPDI + THSarabunNew + CP874
 * pattern as FinanceDailySummaryPdfService, just the amber accent used for
 * expense claims elsewhere in the UI.
 */
class ExpenseClaimListPdfService
{
    protected string $fontDir;
    protected bool $fontLoaded = false;
    protected array $color = [217, 119, 6]; // amber — same accent as the Expense Claims menu

    public function __construct()
    {
        $this->fontDir = public_path('fonts');
    }

    /** $groups: ['day' => [...], 'week' => [...], 'month' => [...]], each [{label, n, total}]. */
    public function generate(Carbon $from, Carbon $to, string $statusLabel, $claims, array $groups): string
    {
        $pdf = new Fpdi();
        $this->setupFont($pdf);
        $pdf->AddPage('P', 'A4');

        $this->renderHeader($pdf, $from, $to, $statusLabel);
        $this->renderList($pdf, $claims);
        $this->renderSummary($pdf, 'สรุปรายวัน', $groups['day'] ?? []);
        $this->renderSummary($pdf, 'สรุปรายสัปดาห์', $groups['week'] ?? []);
        $this->renderSummary($pdf, 'สรุปรายเดือน', $groups['month'] ?? []);

        return $pdf->Output('S');
    }

    protected function ensureSpace(Fpdi $pdf, float $rowHeight, array $widths, array $headerLabels): void
    {
        if ($pdf->GetY() + $rowHeight > 280) {
            $pdf->AddPage('P', 'A4');
            $this->tableHeader($pdf, $widths, $headerLabels);
        }
    }

    protected function setupFont(Fpdi $pdf): void
    {
        $reflection = new ReflectionClass($pdf);
        if ($reflection->hasProperty('fontpath')) {
            $property = $reflection->getProperty('fontpath');
            $property->setAccessible(true);
            $property->setValue($pdf, $this->fontDir . DIRECTORY_SEPARATOR);
        }

        if (file_exists($this->fontDir . DIRECTORY_SEPARATOR . 'THSarabunNew.php')) {
            $pdf->AddFont('THSarabunNew', '', 'THSarabunNew.php');
            $pdf->SetFont('THSarabunNew', '', 14);
            $this->fontLoaded = true;
        } else {
            $pdf->SetFont('Arial', '', 12);
        }
    }

    protected function txt(string $text): string
    {
        if ($this->fontLoaded) {
            $encoded = @iconv('UTF-8', 'cp874//IGNORE', $text);

            return $encoded === false ? $text : $encoded;
        }
        $encoded = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);

        return $encoded === false ? $text : $encoded;
    }

    protected function tint(array $rgb, float $whiteAmount = 0.85): array
    {
        return array_map(fn ($c) => (int) round($c * (1 - $whiteAmount) + 255 * $whiteAmount), $rgb);
    }

    protected function sectionTitle(Fpdi $pdf, string $title): void
    {
        $pdf->Ln(6);
        $pdf->SetFont('THSarabunNew', '', 13);
        $pdf->SetFillColor($this->color[0], $this->color[1], $this->color[2]);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->Cell(190, 8, '  ' . $this->txt($title), 0, 1, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(1);
    }

    protected function tableHeader(Fpdi $pdf, array $widths, array $labels): void
    {
        $tint = $this->tint($this->color);
        $pdf->SetFont('THSarabunNew', '', 10);
        $pdf->SetFillColor($tint[0], $tint[1], $tint[2]);
        foreach ($labels as $i => $label) {
            $align = $i === 0 || $i === 1 ? 'L' : 'C';
            $pdf->Cell($widths[$i], 6, $this->txt($label), 1, 0, $align, true);
        }
        $pdf->Ln();
    }

    protected function totalRowFill(Fpdi $pdf): void
    {
        $tint = $this->tint($this->color, 0.82);
        $pdf->SetFillColor($tint[0], $tint[1], $tint[2]);
    }

    protected function renderHeader(Fpdi $pdf, Carbon $from, Carbon $to, string $statusLabel): void
    {
        $appName = BrandService::current()['app_name'];

        $pdf->SetFont('THSarabunNew', '', 16);
        $pdf->Cell(190, 8, $this->txt($appName . ' — รายการใบเบิกค่าใช้จ่าย'), 0, 1, 'C');

        $pdf->SetFont('THSarabunNew', '', 12);
        $period = $from->isSameDay($to) ? $from->format('d/m/Y') : $from->format('d/m/Y') . ' — ' . $to->format('d/m/Y');
        $pdf->Cell(190, 6, $this->txt($period . ' · ' . __('Status') . ': ' . $statusLabel), 0, 1, 'C');
        $pdf->Cell(190, 5, $this->txt('พิมพ์เมื่อ ' . now()->format('d/m/Y H:i')), 0, 1, 'C');

        $pdf->SetLineWidth(0.3);
        $pdf->Line(10, $pdf->GetY() + 2, 200, $pdf->GetY() + 2);
        $pdf->Ln(6);
    }

    protected function renderList(Fpdi $pdf, $claims): void
    {
        $this->sectionTitle($pdf, 'รายการใบเบิก (' . $claims->count() . ' รายการ)');

        $widths = [22, 60, 20, 24, 20, 20, 24];
        $labels = ['เลขที่', 'ชื่อเรื่อง', 'วันที่สร้าง', 'สถานะ', 'วันที่อนุมัติ', 'วันที่จ่าย', 'ยอดเงิน'];
        $this->tableHeader($pdf, $widths, $labels);

        $pdf->SetFont('THSarabunNew', '', 10);
        if ($claims->isEmpty()) {
            $pdf->Cell(array_sum($widths), 6, $this->txt('ไม่มีข้อมูลในช่วงนี้'), 1, 1, 'C');

            return;
        }

        foreach ($claims as $i => $c) {
            $this->ensureSpace($pdf, 6, $widths, $labels);
            $zebra = $i % 2 === 1;
            $pdf->SetFillColor(248, 249, 250);
            $pdf->Cell($widths[0], 6, $this->txt($c->claim_no), 1, 0, 'L', $zebra);
            $pdf->Cell($widths[1], 6, $this->txt($c->title ?: '-'), 1, 0, 'L', $zebra);
            $pdf->Cell($widths[2], 6, $this->txt($c->created_at->format('d/m/Y')), 1, 0, 'C', $zebra);
            [$fill, $text] = $this->statusColors($c->statusColor());
            $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
            $pdf->SetTextColor($text[0], $text[1], $text[2]);
            $pdf->Cell($widths[3], 6, $this->txt($c->statusLabel()), 1, 0, 'C', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFillColor(248, 249, 250);
            $pdf->Cell($widths[4], 6, $this->txt($c->approved_at?->format('d/m/Y') ?: '-'), 1, 0, 'C', $zebra);
            $pdf->Cell($widths[5], 6, $this->txt($c->paid_at?->format('d/m/Y') ?: '-'), 1, 0, 'C', $zebra);
            $pdf->Cell($widths[6], 6, number_format((float) $c->total, 2), 1, 1, 'R', $zebra);
        }

        $this->ensureSpace($pdf, 6, $widths, $labels);
        $pdf->SetFont('THSarabunNew', '', 10);
        $this->totalRowFill($pdf);
        $pdf->Cell($widths[0] + $widths[1] + $widths[2] + $widths[3] + $widths[4] + $widths[5], 6, $this->txt('รวมทั้งหมด'), 1, 0, 'R', true);
        $pdf->Cell($widths[6], 6, number_format((float) $claims->sum('total'), 2), 1, 1, 'R', true);
    }

    /** Light fill + dark text matching the status badge colour used on screen (statusColor()). */
    protected function statusColors(string $bsColor): array
    {
        return match ($bsColor) {
            'warning' => [[255, 243, 205], [133, 100, 4]],
            'info' => [[209, 236, 241], [12, 84, 96]],
            'success' => [[212, 237, 218], [21, 87, 36]],
            default => [[226, 227, 229], [56, 61, 65]],
        };
    }

    /** $groups: [{label, n, total}] — day / week / month subtotal table. */
    protected function renderSummary(Fpdi $pdf, string $title, array $groups): void
    {
        $this->sectionTitle($pdf, $title);

        $widths = [100, 40, 50];
        $labels = ['ช่วง', 'จำนวนใบเบิก', 'ยอดรวม'];
        $this->tableHeader($pdf, $widths, $labels);

        $pdf->SetFont('THSarabunNew', '', 10);
        if (! $groups) {
            $pdf->Cell(array_sum($widths), 6, $this->txt('ไม่มีข้อมูลในช่วงนี้'), 1, 1, 'C');

            return;
        }
        foreach ($groups as $i => $g) {
            $this->ensureSpace($pdf, 6, $widths, $labels);
            $zebra = $i % 2 === 1;
            $pdf->SetFillColor(248, 249, 250);
            $pdf->Cell($widths[0], 6, $this->txt($g['label']), 1, 0, 'L', $zebra);
            $pdf->Cell($widths[1], 6, (string) $g['n'], 1, 0, 'C', $zebra);
            $pdf->Cell($widths[2], 6, number_format((float) $g['total'], 2), 1, 1, 'R', $zebra);
        }
    }
}
