<?php

namespace App\Services\Expenses;

use App\Models\EmployeeExpense;
use App\Models\ExpenseClaim;
use App\Models\PaymentChannel;
use App\Services\BrandService;
use App\Support\Signatory;
use App\Support\Pdf\MergesFilesIntoPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use setasign\Fpdi\Fpdi;
use Throwable;
use ZipArchive;

/**
 * Expense claim document (2026-11-27): a cover page (every person, what was
 * spent, totals, how much goes to each payment channel), then each payment
 * channel ONCE (QR / account — a shared one lists everybody paid through it),
 * then each person: their expense lines and every proof-of-work file
 * (images and PDF pages). single() = one PDF; perPersonZip() = a ZIP with the
 * cover + one PDF per person (with the channel they are paid through).
 * Files are put in with the same handling as the attachment downloads
 * (MergesFilesIntoPdf); a file that can't be drawn gets a notice page.
 */
class ExpenseClaimPdfService
{
    use MergesFilesIntoPdf;

    protected $tempImageFiles = [];
    protected $normalizedPdfs = [];
    protected bool $thai = false;
    protected array $accent = [234, 88, 12];
    protected array $channelNo = [];

    /** Problems met while building (a file that could not be drawn …) — shown in the Download Center. */
    public array $notes = [];

    /**
     * Build the document on disk (2026-11-28) — run in the background by
     * ProcessExpenseClaimPdf, like the employee downloads.
     *
     *  - 'single': one PDF; if PHP's memory runs short (many big slips /
     *    photos) the PDF is finished and the rest goes in a next part, and the
     *    parts are given together in a ZIP — instead of failing.
     *  - 'per_person': a ZIP with the summary + one PDF per person; each PDF is
     *    written to disk straight away, so its size does not add up in memory.
     *
     * @param  callable|null  $tick  fn(int $done, int $total) — progress
     * @return array{0: string, 1: string} [file path, extension]
     */
    public function toFile(ExpenseClaim $claim, Collection $expenses, array $groups, string $mode, string $dir, ?callable $tick = null): array
    {
        $this->notes = [];
        $this->numberChannels($groups);
        $people = $this->byPerson($expenses);
        $total = 1 + count($groups) + $people->count();
        $done = 0;
        $step = function () use (&$done, $total, $tick) {
            $done++;
            if ($tick) {
                $tick($done, $total);
            }
        };
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        try {
            if ($mode === 'per_person') {
                return [$this->perPersonZipTo($claim, $expenses, $groups, $people, $dir, $step), 'zip'];
            }

            $parts = [];
            $limit = (int) ($this->memoryLimitBytes() * 0.4);
            $pdf = $this->newPdf();
            $flush = function (bool $last) use (&$pdf, &$parts, $dir, $limit) {
                if (! $last && memory_get_usage(true) <= $limit) {
                    return;
                }
                if ($pdf->PageNo() > 0 || ! $parts) {
                    $path = $dir . DIRECTORY_SEPARATOR . 'part_' . (count($parts) + 1) . '.pdf';
                    $pdf->Output('F', $path);
                    $parts[] = $path;
                }
                $this->cleanupTempImages();
                $pdf = $last ? null : $this->newPdf();
                gc_collect_cycles();
            };

            $this->cover($pdf, $claim, $expenses, $groups);
            $this->approvalDocPages($pdf, $claim);
            $step();
            foreach ($groups as $g) {
                if ($g['channel']) {
                    $this->channelPages($pdf, $claim, $g['channel'], $g['expenses'], $g['total']);
                } else {
                    $this->proofPages($pdf, $claim, null, 'ไม่ระบุช่องทาง');
                }
                $step();
                $flush(false);
            }
            foreach ($people as $personExpenses) {
                $this->personPages($pdf, $claim, $personExpenses);
                $step();
                $flush(false);
            }
            $flush(true);

            if (count($parts) === 1) {
                return [$parts[0], 'pdf'];
            }
            // too big for one PDF in memory: the parts, in order, in a ZIP
            $zipPath = $dir . DIRECTORY_SEPARATOR . 'parts.zip';
            $zip = new ZipArchive();
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($parts as $i => $p) {
                $zip->addFile($p, sprintf('%s part %d of %d.pdf', $claim->claim_no, $i + 1, count($parts)));
            }
            $zip->close();
            $this->notes[] = 'เอกสารใหญ่มาก จึงแบ่งเป็น ' . count($parts) . ' ไฟล์ PDF ตามลำดับ (รวมใน ZIP)';

            return [$zipPath, 'zip'];
        } finally {
            $this->cleanupTempImages();
        }
    }

    protected function perPersonZipTo(ExpenseClaim $claim, Collection $expenses, array $groups, Collection $people, string $dir, callable $step): string
    {
        $zipPath = $dir . DIRECTORY_SEPARATOR . 'per_person.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $pdf = $this->newPdf();
        $this->cover($pdf, $claim, $expenses, $groups);
        $this->approvalDocPages($pdf, $claim);
        $file = $dir . DIRECTORY_SEPARATOR . '00.pdf';
        $pdf->Output('F', $file);
        $zip->addFile($file, '00_' . $claim->claim_no . '_summary.pdf');
        $this->cleanupTempImages();
        $step();
        foreach ($groups as $g) {
            $step();
        }

        $n = 0;
        foreach ($people as $personExpenses) {
            $pdf = $this->newPdf();
            $this->personPages($pdf, $claim, $personExpenses);
            foreach ($personExpenses->pluck('paymentChannel')->filter()->unique('id') as $channel) {
                $members = $expenses->where('payment_channel_id', $channel->id);
                $this->channelPages($pdf, $claim, $channel, $members, round((float) $members->sum('total'), 2));
            }
            $emp = $personExpenses->first()->employee;
            $name = $emp ? ($emp->getRawOriginal('employeeNameEn') ?: $emp->employeeNameTh) : ('employee_' . $personExpenses->first()->employee_id);
            $file = $dir . DIRECTORY_SEPARATOR . sprintf('%03d.pdf', ++$n);
            $pdf->Output('F', $file);
            $zip->addFile($file, sprintf('%02d_%s.pdf', $n, preg_replace('/[^\p{L}\p{N}\-_ ]+/u', '', (string) $name) ?: 'employee'));
            $this->cleanupTempImages();
            unset($pdf);
            gc_collect_cycles();
            $step();
        }
        $zip->close();

        return $zipPath;
    }

    protected function memoryLimitBytes(): int
    {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '' || $v === '-1') {
            return 8 * 1073741824;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    /** Expenses grouped by who gets the money: [channel|null, expenses, total]. */
    public static function groupByChannel(Collection $expenses): array
    {
        return $expenses->groupBy(fn ($e) => $e->payment_channel_id ?: 0)
            ->map(fn ($g, $id) => ['channel' => $id ? $g->first()->paymentChannel : null, 'expenses' => $g->values(), 'total' => round((float) $g->sum('total'), 2)])
            ->sortBy(fn ($g) => $g['channel'] ? 0 : 1)->values()->all();
    }

    /** The expenses on a claim (a cancelled one: those it had when cancelled). */
    public static function claimExpenses(ExpenseClaim $claim): Collection
    {
        $with = ['lines', 'files', 'paymentChannel', 'employee', 'employer'];

        return $claim->status === 'cancelled'
            ? EmployeeExpense::withTrashed()->with($with)->whereIn('id', collect($claim->snapshot['expense_ids'] ?? []))->get()
            : $claim->expenses()->with($with)->get();
    }

    // ── pages ────────────────────────────────────────────────────────────

    protected function cover(Fpdi $pdf, ExpenseClaim $claim, Collection $expenses, array $groups): void
    {
        $pdf->AddPage('P', 'A4');
        $app = BrandService::current()['app_name'] ?? config('app.name');
        $this->font($pdf, 18);
        $pdf->Cell(190, 9, $this->t($app . ' — ' . 'ใบเบิกค่าใช้จ่ายดำเนินงาน (Expense Claim)'), 0, 1, 'C');
        $this->font($pdf, 13);
        $pdf->Cell(190, 6, $this->t('เลขที่ ' . $claim->claim_no . '   ·   สถานะ: ' . $claim->statusLabel()), 0, 1, 'C');
        $this->font($pdf, 11);
        $meta = 'สร้างเมื่อ ' . $claim->created_at->format('d/m/Y H:i') . ' โดย ' . (Signatory::forUser($claim->creator)?->name ?? '-');
        if ($claim->approved_at) {
            $meta .= '   ·   อนุมัติ ' . $claim->approved_at->format('d/m/Y') . ' โดย '
                . ($claim->approval_method === 'paper' ? ($claim->approval_signer_name ?: '-') . ' (เอกสารลงนาม)' : (Signatory::forUser($claim->approver)?->name ?? '-'));
        }
        if ($claim->paid_at) {
            $meta .= '   ·   จ่ายแล้ว ' . $claim->paid_at->format('d/m/Y') . ($claim->paidBankAccount ? ' (' . $claim->paidBankAccount->bank_name . ')' : '');
        }
        $pdf->Cell(190, 5, $this->t($meta), 0, 1, 'C');
        if ($claim->note) {
            $pdf->MultiCell(190, 5, $this->t('หมายเหตุ: ' . $claim->note), 0, 'C');
        }
        $pdf->Ln(3);

        $w = [8, 52, 40, 52, 22, 16];
        $this->tableHead($pdf, $w, ['#', 'ลูกจ้าง', 'นายจ้าง / งาน', 'รายการ', 'จำนวนเงิน', 'ช่องทาง']);
        $this->font($pdf, 10);
        $i = 0;
        foreach ($expenses as $e) {
            if ($pdf->GetY() > 270) {
                $pdf->AddPage('P', 'A4');
                $this->tableHead($pdf, $w, ['#', 'ลูกจ้าง', 'นายจ้าง / งาน', 'รายการ', 'จำนวนเงิน', 'ช่องทาง']);
                $this->font($pdf, 10);
            }
            $lines = $e->lines->map(fn ($l) => $l->description . ' ' . number_format((float) $l->amount, 2))->implode(', ');
            $pdf->Cell($w[0], 6, (string) ++$i, 1, 0, 'C');
            $pp = $e->employee?->employeePassport;
            $pdf->Cell($w[1], 6, $this->fit($pdf, $this->personName($e) . ($pp ? ' (' . $pp . ')' : ''), $w[1]), 1);
            $pdf->Cell($w[2], 6, $this->fit($pdf, ($e->employer->employerNameTh ?? '-') . ' · ' . ($e->context_label ?? ''), $w[2]), 1);
            $pdf->Cell($w[3], 6, $this->fit($pdf, $lines, $w[3]), 1);
            $pdf->Cell($w[4], 6, number_format((float) $e->total, 2), 1, 0, 'R');
            $pdf->Cell($w[5], 6, $e->payment_channel_id ? $this->t('#' . ($this->channelNo[$e->payment_channel_id] ?? '?')) : '-', 1, 1, 'C');
        }
        $this->fillTint($pdf);
        $this->font($pdf, 12);
        $pdf->Cell(array_sum(array_slice($w, 0, 4)), 7, $this->t('รวมทั้งสิ้น (' . $expenses->count() . ' รายการ)'), 1, 0, 'R', true);
        $pdf->Cell($w[4] + $w[5], 7, number_format((float) $expenses->sum('total'), 2), 1, 1, 'R', true);

        // how much to pay through each channel
        $pdf->Ln(4);
        $this->font($pdf, 13);
        $pdf->Cell(190, 7, $this->t('ยอดที่ต้องชำระตามช่องทาง'), 0, 1);
        $cw = [16, 96, 18, 30, 30];
        $this->tableHead($pdf, $cw, ['ช่องทาง', 'รายละเอียด', 'จำนวนคน', 'ยอดชำระ', 'สลิป / ใบเสร็จ']);
        $this->font($pdf, 10);
        foreach ($groups as $g) {
            $pdf->Cell($cw[0], 6, $g['channel'] ? $this->t('#' . $this->channelNo[$g['channel']->id]) : '-', 1, 0, 'C');
            $pdf->Cell($cw[1], 6, $this->fit($pdf, $g['channel'] ? $this->channelText($g['channel']) : 'ยังไม่ระบุช่องทางชำระเงิน', $cw[1]), 1);
            $pdf->Cell($cw[2], 6, (string) $g['expenses']->pluck('employee_id')->unique()->count(), 1, 0, 'C');
            $pdf->Cell($cw[3], 6, number_format($g['total'], 2), 1, 0, 'R');
            $pk = $claim->proofs->where('payment_channel_id', $g['channel']?->id);
            $pdf->Cell($cw[4], 6, $this->t(($pk->where('kind', 'slip')->count() ? 'มี' : '-') . ' / ' . ($pk->where('kind', 'receipt')->count() ? 'มี' : '-')), 1, 1, 'C');
        }
        $this->signatures($pdf, $claim);
    }

    protected function channelPages(Fpdi $pdf, ExpenseClaim $claim, PaymentChannel $channel, Collection $members, float $total): void
    {
        $pdf->AddPage('P', 'A4');
        $this->band($pdf, 'ช่องทางชำระเงิน #' . ($this->channelNo[$channel->id] ?? '?') . ' — ' . $claim->claim_no);
        $this->font($pdf, 14);
        $pdf->Cell(190, 7, $this->t($this->channelText($channel)), 0, 1);
        if ($channel->note) {
            $this->font($pdf, 11);
            $pdf->MultiCell(190, 5, $this->t($channel->note));
        }
        $this->font($pdf, 16);
        $pdf->SetTextColor(...$this->accent);
        $pdf->Cell(190, 9, $this->t('ยอดชำระผ่านช่องทางนี้: ' . number_format($total, 2) . ' บาท'), 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $this->font($pdf, 10);
        $names = $members->map(fn ($e) => $this->personName($e) . ' (' . number_format((float) $e->total, 2) . ')')->implode(', ');
        $pdf->MultiCell(190, 5, $this->t('ลูกจ้าง ' . $members->pluck('employee_id')->unique()->count() . ' คน: ' . $names));
        $pdf->Ln(2);

        // QR images on this page (as big as fits), PDFs after it
        foreach ($channel->files ?? [] as $f) {
            $path = Storage::disk('local')->path($f['path']);
            $kind = file_exists($path) ? $this->fileKind($path) : null;
            if ($kind === 'image' && ($img = $this->normalizeImage($path))) {
                $this->tempImageFiles[] = $img;
                $top = $pdf->GetY() + 2;
                if ($top > 200) {
                    $pdf->AddPage('P', 'A4');
                    $top = 15;
                }
                $this->placeImage($pdf, $img, 30, $top, 150, 285 - $top);
                $pdf->SetY(285);
            } elseif ($kind === 'pdf') {
                $this->pdfPages($pdf, $path, 'QR / ช่องทางชำระเงิน #' . ($this->channelNo[$channel->id] ?? '?'), $f['name'] ?? '');
            } else {
                $this->notice($pdf, 'ไฟล์ช่องทางชำระเงินเปิดไม่ได้: ' . ($f['name'] ?? basename($f['path'])));
            }
        }
        $this->proofPages($pdf, $claim, $channel->id, 'ช่องทาง #' . ($this->channelNo[$channel->id] ?? '?'));
    }

    /** The slips, then the receipts, of one payment channel — one page each (2026-11-28). */
    protected function proofPages(Fpdi $pdf, ExpenseClaim $claim, ?int $channelId, string $label): void
    {
        foreach (['slip' => 'สลิป / หลักฐานการชำระเงิน', 'receipt' => 'ใบเสร็จจากระบบผู้รับเงิน'] as $kind => $kindLabel) {
            foreach ($claim->proofs->where('payment_channel_id', $channelId)->where('kind', $kind) as $p) {
                $path = Storage::disk('local')->path($p->path);
                $fk = file_exists($path) ? $this->fileKind($path) : null;
                $title = $kindLabel . ' — ' . $label . ' — ' . $claim->claim_no;
                if ($fk === 'image' && ($img = $this->normalizeImage($path))) {
                    $this->tempImageFiles[] = $img;
                    $pdf->AddPage('P', 'A4');
                    $this->band($pdf, $title);
                    $this->placeImage($pdf, $img, 10, 22, 190, 268);
                } elseif ($fk === 'pdf') {
                    $this->pdfPages($pdf, $path, $title, $p->original_name ?? '');
                } else {
                    $this->notice($pdf, 'ไฟล์เปิดไม่ได้: ' . ($p->original_name ?: basename($p->path)) . ' (' . $kindLabel . ')');
                }
            }
        }
    }

    protected function personPages(Fpdi $pdf, ExpenseClaim $claim, Collection $personExpenses): void
    {
        $first = $personExpenses->first();
        $pdf->AddPage('P', 'A4');
        $this->band($pdf, $this->personName($first) . ' — ' . $claim->claim_no);
        $emp = $first->employee;
        $this->font($pdf, 12);
        $info = array_filter([
            $emp?->employeeNameTh ? 'ชื่อไทย: ' . $emp->employeeNameTh : null,
            $emp?->employeePassport ? 'พาสปอร์ต: ' . $emp->employeePassport : null,
            $emp?->employeeWorkPermit ? 'Work Permit: ' . $emp->employeeWorkPermit : null,
            'นายจ้าง: ' . ($first->employer->employerNameTh ?? '-'),
        ]);
        $pdf->MultiCell(190, 6, $this->t(implode('   ·   ', $info)));
        $pdf->Ln(1);

        foreach ($personExpenses as $e) {
            $this->font($pdf, 12);
            $pdf->Cell(190, 6, $this->t(($e->context_label ?? '') . '   (บันทึก ' . $e->created_at->format('d/m/Y') . ($e->creator ? ' โดย ' . $e->creator->name : '') . ')'), 0, 1);
            $w = [140, 50];
            $this->tableHead($pdf, $w, ['รายการ', 'จำนวนเงิน']);
            $this->font($pdf, 11);
            foreach ($e->lines as $l) {
                $pdf->Cell($w[0], 6, $this->fit($pdf, $l->description, $w[0]), 1);
                $pdf->Cell($w[1], 6, number_format((float) $l->amount, 2), 1, 1, 'R');
            }
            $this->fillTint($pdf);
            $pdf->Cell($w[0], 6, $this->t('รวม'), 1, 0, 'R', true);
            $pdf->Cell($w[1], 6, number_format((float) $e->total, 2), 1, 1, 'R', true);
            $pdf->Cell(190, 6, $this->t('ช่องทางชำระเงิน: ' . ($e->paymentChannel ? '#' . ($this->channelNo[$e->payment_channel_id] ?? '?') . ' ' . $this->channelText($e->paymentChannel) : 'ยังไม่ระบุ')), 0, 1);
            if ($e->note) {
                $pdf->MultiCell(190, 5, $this->t('หมายเหตุ: ' . $e->note));
            }
            $pdf->Ln(2);
        }

        // proof of work: every file, one page each (PDF pages as they are)
        foreach ($personExpenses as $e) {
            foreach ($e->files as $f) {
                $path = Storage::disk('local')->path($f->path);
                $kind = file_exists($path) ? $this->fileKind($path) : null;
                $title = 'หลักฐานการดำเนินงาน — ' . $this->personName($e);
                if ($kind === 'image' && ($img = $this->normalizeImage($path))) {
                    $this->tempImageFiles[] = $img;
                    $pdf->AddPage('P', 'A4');
                    $this->band($pdf, $title);
                    $this->placeImage($pdf, $img, 10, 22, 190, 268);
                } elseif ($kind === 'pdf') {
                    $this->pdfPages($pdf, $path, $title, $f->original_name ?? '');
                } else {
                    $this->notice($pdf, 'ไฟล์หลักฐานเปิดไม่ได้: ' . ($f->original_name ?: basename($f->path)) . ' (' . $this->personName($e) . ')');
                }
            }
        }
    }

    // ── helpers ──────────────────────────────────────────────────────────

    protected function pdfPages(Fpdi $pdf, string $path, string $title, string $name): void
    {
        $count = $this->openPdfSource($pdf, $path);
        if ($count === null) {
            $this->notice($pdf, 'ไฟล์ PDF เปิดไม่ได้: ' . $name);

            return;
        }
        for ($i = 1; $i <= $count; $i++) {
            try {
                $tpl = $pdf->importPage($i);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                $this->font($pdf, 9);
                $pdf->SetXY(5, 3);
                $pdf->SetFillColor(255, 255, 255);
                $pdf->Cell(0, 5, $this->t($title . ' · ' . $name . ' (' . $i . '/' . $count . ')'), 0, 0, 'L', true);
            } catch (Throwable $e) {
                Log::warning("ExpenseClaimPdf: page $i of $path skipped: " . $e->getMessage());
            }
        }
    }

    protected function placeImage(Fpdi $pdf, string $img, float $x, float $y, float $maxW, float $maxH): void
    {
        [$w, $h] = getimagesize($img);
        $ratio = $w / max(1, $h);
        if ($maxW / $maxH > $ratio) {
            $nh = $maxH;
            $nw = $maxH * $ratio;
        } else {
            $nw = $maxW;
            $nh = $maxW / $ratio;
        }
        $pdf->Image($img, $x + ($maxW - $nw) / 2, $y, $nw, $nh);
    }

    protected function notice(Fpdi $pdf, string $text): void
    {
        $pdf->AddPage('P', 'A4');
        $this->font($pdf, 14);
        $pdf->SetTextColor(200, 0, 0);
        $pdf->MultiCell(190, 8, $this->t($text . ' — โปรดดูไฟล์ต้นฉบับในระบบ'));
        $this->notes[] = $text;
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Requester / approver / payer (2026-11-28): only the steps done so far are
     * signed — each with the signature of the staff record linked to that
     * user (Signatory), or just the name when none is linked. A paper approval
     * shows the person who signed it and that the original is attached.
     */
    protected function signatures(Fpdi $pdf, ExpenseClaim $claim): void
    {
        if ($pdf->GetY() > 228) {
            $pdf->AddPage('P', 'A4');
        }
        $pdf->Ln(8);
        $cols = [];
        $cols[] = ['ผู้ขอเบิก', Signatory::forUser($claim->creator), $claim->created_at, null];
        if ($claim->approved_at) {
            if ($claim->approval_method === 'paper') {
                $sig = $claim->approver ? Signatory::forUser($claim->approver) : null;
                $cols[] = ['ผู้อนุมัติ', new Signatory($claim->approval_signer_name ?: ($sig->name ?? '-'), null, false),
                    $claim->approval_signed_at ?? $claim->approved_at, 'ลงนามในเอกสารต้นฉบับ (แนบท้าย)'];
            } else {
                $cols[] = ['ผู้อนุมัติ', Signatory::forUser($claim->approver), $claim->approved_at, null];
            }
        } else {
            $cols[] = ['ผู้อนุมัติ', null, null, null];
        }
        $cols[] = $claim->paid_at ? ['ผู้จ่ายเงิน', Signatory::forUser($claim->payer), $claim->paid_at, null] : ['ผู้จ่ายเงิน', null, null, null];

        $top = $pdf->GetY();
        foreach ($cols as $i => [$role, $who, $date, $extra]) {
            $x = 10 + $i * 63.33;
            if ($who && $who->signaturePath && ($img = $this->normalizeImage($who->signaturePath))) {
                $this->tempImageFiles[] = $img;
                $this->placeImage($pdf, $img, $x + 6.67, $top, 50, 14);   // fits a 50 × 14 mm box
            }
            $this->font($pdf, 11);
            $pdf->SetXY($x, $top + 14);
            $pdf->Cell(63.33, 5, $this->t('ลงชื่อ ............................................'), 0, 2, 'C');
            $pdf->Cell(63.33, 5, $this->fit($pdf, '(' . ($who ? $who->name : '                              ') . ')', 62), 0, 2, 'C');
            $pdf->Cell(63.33, 5, $this->t($role), 0, 2, 'C');
            $this->font($pdf, 9);
            $pdf->SetTextColor(110, 110, 110);
            $pdf->Cell(63.33, 4, $this->t($date ? 'วันที่ ' . $date->format('d/m/Y') : 'ยังไม่ถึงขั้นตอนนี้'), 0, 2, 'C');
            if ($extra) {
                $pdf->Cell(63.33, 4, $this->t($extra), 0, 2, 'C');
            }
            $pdf->SetTextColor(0, 0, 0);
        }
        $pdf->SetXY(10, $top + 38);
    }

    /** The scanned approval signed on paper, after the cover (2026-11-28). */
    protected function approvalDocPages(Fpdi $pdf, ExpenseClaim $claim): void
    {
        if ($claim->approval_method !== 'paper' || ! $claim->approval_doc_path) {
            return;
        }
        $path = Storage::disk('local')->path($claim->approval_doc_path);
        $fk = file_exists($path) ? $this->fileKind($path) : null;
        $title = 'เอกสารอนุมัติที่ลงนาม — ' . ($claim->approval_signer_name ?: '-') . ' — ' . $claim->claim_no;
        if ($fk === 'image' && ($img = $this->normalizeImage($path))) {
            $this->tempImageFiles[] = $img;
            $pdf->AddPage('P', 'A4');
            $this->band($pdf, $title);
            $this->placeImage($pdf, $img, 10, 22, 190, 268);
        } elseif ($fk === 'pdf') {
            $this->pdfPages($pdf, $path, $title, basename($path));
        } else {
            $this->notice($pdf, 'ไฟล์เอกสารอนุมัติเปิดไม่ได้');
        }
    }

    protected function band(Fpdi $pdf, string $title): void
    {
        $this->font($pdf, 13);
        $pdf->SetFillColor(...$this->accent);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY(10, 10);
        $pdf->Cell(190, 8, $this->t('  ' . $title), 0, 1, 'L', true);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(2);
    }

    protected function tableHead(Fpdi $pdf, array $w, array $labels): void
    {
        $this->font($pdf, 10);
        $this->fillTint($pdf);
        foreach ($labels as $i => $l) {
            $pdf->Cell($w[$i], 6, $this->t($l), 1, 0, 'C', true);
        }
        $pdf->Ln();
    }

    protected function fillTint(Fpdi $pdf): void
    {
        $pdf->SetFillColor(...array_map(fn ($c) => (int) round($c * 0.15 + 255 * 0.85), $this->accent));
    }

    protected function channelText(PaymentChannel $c): string
    {
        if (! $c->isSpecified()) {
            return 'ยังไม่ระบุช่องทางชำระเงิน' . ($c->is_shared ? ' (กลุ่มใช้ร่วมกัน)' : '');
        }
        $kind = ['qr' => 'QR Code', 'bank' => 'บัญชีธนาคาร', 'other' => 'อื่น ๆ'][$c->kind] ?? $c->kind;
        $parts = array_filter([$c->payee_name, trim(($c->bank_name ?? '') . ' ' . ($c->account_number ?? ''))]);

        return $kind . ($parts ? ' — ' . implode(' / ', $parts) : '') . ($c->is_shared ? ' (ใช้ร่วมกัน)' : '');
    }

    protected function personName(EmployeeExpense $e): string
    {
        $emp = $e->employee;
        if (! $emp) {
            return '#' . $e->employee_id;
        }
        $en = trim(($emp->employeeTitleEn ?? '') . ' ' . ($emp->getRawOriginal('employeeNameEn') ?? ''));

        return $en ?: trim(($emp->employeeTitleTh ?? '') . ' ' . ($emp->employeeNameTh ?? ''));
    }

    protected function byPerson(Collection $expenses): Collection
    {
        return $expenses->groupBy('employee_id')->values();
    }

    protected function numberChannels(array $groups): void
    {
        $this->channelNo = [];
        $n = 0;
        foreach ($groups as $g) {
            if ($g['channel']) {
                $this->channelNo[$g['channel']->id] = ++$n;
            }
        }
    }

    /** Text cut to the cell width (FPDF does not wrap / clip Cell()). */
    protected function fit(Fpdi $pdf, string $text, float $width): string
    {
        $t = $this->t($text);
        if ($pdf->GetStringWidth($t) <= $width - 2) {
            return $t;
        }
        while ($t !== '' && $pdf->GetStringWidth($t . '...') > $width - 2) {
            $t = substr($t, 0, -1);
        }

        return $t . '...';
    }

    protected function newPdf(): Fpdi
    {
        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(true, 10);
        $fontDir = public_path('fonts');
        $r = new ReflectionClass($pdf);
        if ($r->hasProperty('fontpath')) {
            $p = $r->getProperty('fontpath');
            $p->setAccessible(true);
            $p->setValue($pdf, $fontDir . DIRECTORY_SEPARATOR);
        }
        $this->thai = file_exists($fontDir . DIRECTORY_SEPARATOR . 'THSarabunNew.php');
        if ($this->thai) {
            $pdf->AddFont('THSarabunNew', '', 'THSarabunNew.php');
        }
        $this->font($pdf, 12);

        return $pdf;
    }

    protected function font(Fpdi $pdf, float $size): void
    {
        $this->thai ? $pdf->SetFont('THSarabunNew', '', $size + 2) : $pdf->SetFont('Arial', '', $size - 2);
    }

    protected function t(string $text): string
    {
        // not in the Thai PDF font's code page (cp874) — would just disappear
        $text = strtr($text, ['›' => '>', '·' => '-', '×' => 'x', '฿' => '']);
        $enc = @iconv('UTF-8', $this->thai ? 'cp874//IGNORE' : 'ISO-8859-1//TRANSLIT', $text);

        return $enc === false ? $text : $enc;
    }
}
