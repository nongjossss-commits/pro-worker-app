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
    /** small pictures made for this document (employee photos, logo) — removed when done */
    protected array $thumbFiles = [];
    protected array $thumbCache = [];
    /** text at the foot of every page of ours */
    protected string $footer = '';

    /** Problems met while building (a file that could not be drawn …) — shown in the Download Center. */
    public array $notes = [];

    /**
     * What goes in besides the summary page (2026-11-30) — the user ticks them when
     * downloading / viewing; anything not ticked is left out of the file.
     */
    public const PARTS = [
        'approval' => 'เอกสารอนุมัติที่ลงนาม',
        'qr' => 'QR / ช่องทางชำระเงิน',
        'slips' => 'สลิป / หลักฐานการชำระเงิน',
        'receipts' => 'ใบเสร็จจากระบบผู้รับเงิน',
        'evidence' => 'หลักฐานการดำเนินงาน',
    ];

    /** @var array<string,bool> */
    protected array $include = [];

    /** [] (or nothing ticked-list given) = everything, as before; else only the listed parts */
    public static function normalizeParts(?array $parts): array
    {
        $out = [];
        foreach (array_keys(self::PARTS) as $k) {
            $out[$k] = $parts === null || in_array($k, $parts, true);
        }

        return $out;
    }

    protected function wants(string $part): bool
    {
        return $this->include[$part] ?? true;
    }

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
    public function toFile(ExpenseClaim $claim, Collection $expenses, array $groups, string $mode, string $dir, ?callable $tick = null, ?array $parts = null): array
    {
        $this->notes = [];
        $this->include = self::normalizeParts($parts);
        $this->accent = $this->brandRgb();
        $this->footer = (BrandService::current()['app_name'] ?? config('app.name')) . ' · ใบเบิกค่าใช้จ่าย ' . $claim->claim_no . ' · พิมพ์ ' . now()->format('d/m/Y H:i');
        // say on every page what was left out on purpose, so nobody takes it for missing
        $left = array_values(array_intersect_key(self::PARTS, array_filter($this->include, fn ($on) => ! $on)));
        if ($left) {
            $this->footer .= ' · ไม่รวม: ' . implode(', ', $left);
        }
        $this->numberChannels($groups);
        // in the order of the list on the summary page (by channel, then person)
        $people = $this->orderedPeople($groups, $expenses);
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
            // 2026-12-23 (เจ้าของ): QR ใช้แค่ ~25% บนของหน้า — อีก ~75% เป็นหลักฐานการดำเนินงานของคนแรกในช่องทางนั้น
            // (ประหยัดกระดาษ) · ลำดับ: ช่องทาง → คนที่จ่ายผ่านช่องทางนั้น → สลิป/ใบเสร็จของช่องทาง
            // a person gets pages only for their proof-of-work files (2026-11-30)
            $firstGroup = [];
            foreach ($groups as $gi => $g) {
                foreach ($g['expenses'] as $e) {
                    $firstGroup[$e->employee_id] ??= $gi;
                }
            }
            foreach ($groups as $gi => $g) {
                $open = false;
                if ($g['channel'] && $this->wants('qr')) {
                    $open = $this->channelPages($pdf, $claim, $g['channel'], $g['expenses'], $g['total'], false);
                }
                $step();
                foreach ($people as $personExpenses) {
                    if (($firstGroup[$personExpenses->first()->employee_id] ?? null) !== $gi) {
                        continue;
                    }
                    if ($this->personPages($pdf, $claim, $personExpenses, false, $open)) {
                        $open = false;   // the room under the QR is used
                    }
                    $step();
                    $flush(false);
                }
                // slips / receipts of this channel (a page each) — the room under the QR if nobody used it
                $this->proofPages($pdf, $claim, $g['channel']?->id, $g['channel'] ? 'ช่องทาง #' . ($this->channelNo[$g['channel']->id] ?? '?') : 'ไม่ระบุช่องทาง', $open);
                $flush(false);
            }
            // the slips / receipts attached together for the whole claim, in the order attached (2026-12-23)
            $this->proofPages($pdf, $claim, null, 'รวมทั้งใบเบิก', false, true);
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
            foreach ($this->thumbFiles as $f) {
                @unlink($f);
            }
            $this->thumbFiles = [];
            $this->thumbCache = [];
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
        $zip->addFile($file, '00 ' . $claim->claim_no . ' summary.pdf');   // spaces, no underscores (2026-12-26)
        $this->cleanupTempImages();
        $step();
        foreach ($groups as $g) {
            $step();
        }

        $n = 0;
        foreach ($people as $personExpenses) {
            $pdf = $this->newPdf();
            $channels = $personExpenses->pluck('paymentChannel')->filter()->unique('id')->values();
            if ($this->wants('qr') && $channels->count() === 1) {
                // one channel: QR on the top quarter, the person's page under it (2026-12-23)
                $channel = $channels->first();
                $members = $expenses->where('payment_channel_id', $channel->id);
                $open = $this->channelPages($pdf, $claim, $channel, $members, round((float) $members->sum('total'), 2), false);
                $this->personPages($pdf, $claim, $personExpenses, true, $open);
                $this->proofPages($pdf, $claim, $channel->id, 'ช่องทาง #' . ($this->channelNo[$channel->id] ?? '?'));
            } else {
                $this->personPages($pdf, $claim, $personExpenses, true); // a file of its own: always the person's page
                foreach ($channels as $channel) {
                    $members = $expenses->where('payment_channel_id', $channel->id);
                    if ($this->wants('qr')) {
                        $this->channelPages($pdf, $claim, $channel, $members, round((float) $members->sum('total'), 2));
                    } else {
                        $this->proofPages($pdf, $claim, $channel->id, 'ช่องทาง #' . ($this->channelNo[$channel->id] ?? '?'));
                    }
                }
            }
            $emp = $personExpenses->first()->employee;
            $name = $emp ? ($emp->getRawOriginal('employeeNameEn') ?: $emp->employeeNameTh) : ('employee ' . $personExpenses->first()->employee_id);
            $file = $dir . DIRECTORY_SEPARATOR . sprintf('%03d.pdf', ++$n);
            $pdf->Output('F', $file);
            $zip->addFile($file, sprintf('%02d %s.pdf', $n, trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\- ]+/u', ' ', (string) $name))) ?: 'employee'));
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

    /**
     * The summary (2026-11-30, new look): a header in the brand colour, cards
     * for who asked / approved / paid and the total, then everybody by payment
     * channel — one row per person with their photo, name, passport / work
     * permit, employer, each expense line and their total — the grand total
     * (in words too), the total per channel and the signatures.
     */
    protected function cover(Fpdi $pdf, ExpenseClaim $claim, Collection $expenses, array $groups): void
    {
        $pdf->AddPage('P', 'A4');
        $pdf->SetAutoPageBreak(false); // rows break pages themselves (a row is never cut in two)
        $this->coverHeader($pdf, $claim, $expenses, $groups);

        $this->sectionTitle($pdf, 'รายการเบิกจ่าย', 'แยกตามช่องทางชำระเงิน · เรียงตามลำดับลูกจ้าง');
        $no = 0;
        foreach ($groups as $g) {
            $this->channelStrip($pdf, $claim, $g);
            $zebra = false;
            foreach ($g['expenses']->groupBy('employee_id') as $personExpenses) {
                $this->personRow($pdf, $personExpenses->values(), ++$no, $zebra, function () use ($pdf, $claim, $g) {
                    $this->continuedPage($pdf, $claim);
                    $this->channelStrip($pdf, $claim, $g, true);
                });
                $zebra = ! $zebra;
            }
            $pdf->Ln(3);
        }
        $this->grandTotal($pdf, $claim, $expenses);
        $this->channelSummary($pdf, $claim, $groups);
        $this->signatures($pdf, $claim);
        $pdf->SetAutoPageBreak(true, 12);
    }

    protected function coverHeader(Fpdi $pdf, ExpenseClaim $claim, Collection $expenses, array $groups): void
    {
        $a = $this->accent;
        $app = BrandService::current()['app_name'] ?? config('app.name');
        // colour band
        $pdf->SetFillColor(...$a);
        $pdf->Rect(0, 0, 210, 34, 'F');
        $pdf->SetFillColor(...$this->shade($a, -0.25));
        $pdf->Rect(0, 34, 210, 1.4, 'F');
        $x = 12;
        if ($logo = $this->logoThumb()) {
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(12, 6, 22, 22, 'F');
            $this->placeImage($pdf, $logo, 13, 7, 20, 20);
            $x = 38;
        }
        $pdf->SetTextColor(255, 255, 255);
        $this->font($pdf, 10);
        $pdf->SetXY($x, 6);
        $pdf->Cell(100, 5, $this->fit($pdf, (string) $app, 100), 0, 0);
        $this->font($pdf, 22);
        $this->bold($pdf, $x, 11.5, 100, 10, 'ใบเบิกค่าใช้จ่ายดำเนินงาน');
        $this->font($pdf, 10);
        $pdf->SetXY($x, 22.5);
        $pdf->Cell(100, 5, 'EXPENSE CLAIM', 0, 0);
        // number + status, on the right
        $this->font($pdf, 10);
        $pdf->SetXY(120, 6);
        $pdf->Cell(78, 5, $this->t('เลขที่เอกสาร'), 0, 0, 'R');
        $this->font($pdf, 19);
        $this->bold($pdf, 120, 11, 78, 9, $claim->claim_no, 'R');
        $this->font($pdf, 11);
        // in Thai whatever the language of the background job
        $label = $this->t(['pending' => 'รออนุมัติ', 'approved' => 'อนุมัติแล้ว', 'paid' => 'จ่ายแล้ว', 'cancelled' => 'ยกเลิก'][$claim->status] ?? $claim->statusLabel());
        $pw = $pdf->GetStringWidth($label) + 8;
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(198 - $pw, 22, $pw, 6.5, 'F');
        $pdf->SetTextColor(...$this->statusRgb($claim->status));
        $pdf->SetXY(198 - $pw, 22);
        $pdf->Cell($pw, 6.5, $label, 0, 0, 'C');
        $pdf->SetTextColor(0, 0, 0);

        // what the claim is for, if given (2026-12-02) — a short line right under the band
        $y = 41;
        if ($claim->title) {
            $this->font($pdf, 12);
            $pdf->SetXY(12, 36.5);
            $pdf->Cell(186, 5.5, $this->fit($pdf, $this->t($claim->title), 186), 0, 0, 'L');
            $y = 47;
        }

        // cards: requester · approval / payment · total
        $creator = Signatory::forUser($claim->creator)?->name ?? '-';
        $this->infoCard($pdf, 12, $y, 60, 24, 'ผู้ขอเบิก', [$creator, 'วันที่ ' . $claim->created_at->format('d/m/Y H:i')]);
        $lines = [];
        if ($claim->cancelled_at) {
            $lines[] = 'ยกเลิก ' . $claim->cancelled_at->format('d/m/Y');
        }
        if ($claim->approved_at) {
            $lines[] = 'อนุมัติ ' . $claim->approved_at->format('d/m/Y') . ($claim->approval_method === 'paper' ? ' (ลงนามในเอกสาร)' : ' (ในระบบ)');
            $lines[] = 'โดย ' . ($claim->approval_method === 'paper' ? ($claim->approval_signer_name ?: '-') : (Signatory::forUser($claim->approver)?->name ?? '-'));
        } elseif (! $claim->cancelled_at) {
            $lines[] = 'รออนุมัติ';
        }
        if ($claim->paid_at) {
            $lines[] = 'จ่ายแล้ว ' . $claim->paid_at->format('d/m/Y') . ($claim->paidBankAccount ? ' — ' . $claim->paidBankAccount->bank_name . ' ' . $claim->paidBankAccount->account_number : '');
        }
        $this->infoCard($pdf, 74, $y, 60, 24, 'การอนุมัติ / การจ่ายเงิน', $lines);
        // the total: tinted, big
        $pdf->SetFillColor(...$this->tint($a, 0.12));
        $pdf->Rect(136, $y, 62, 24, 'F');
        $pdf->SetFillColor(...$a);
        $pdf->Rect(136, $y, 1.4, 24, 'F');
        $this->font($pdf, 9.5);
        $pdf->SetTextColor(...$this->shade($a, -0.3));
        $pdf->SetXY(140, $y + 2);
        $pdf->Cell(56, 4.5, $this->t('ยอดเบิกรวม'), 0, 0);
        $this->font($pdf, 20);
        $pdf->SetTextColor(...$this->shade($a, -0.15));
        $this->bold($pdf, 140, $y + 7, 56, 9, number_format((float) $expenses->sum('total'), 2) . ' บาท', 'R');
        $this->font($pdf, 9.5);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->SetXY(140, $y + 17);
        $people = $expenses->pluck('employee_id')->unique()->count();
        $pdf->Cell(56, 4.5, $this->t($people . ' คน · ' . $expenses->count() . ' รายการ · ' . count(array_filter($groups, fn ($g) => $g['channel'])) . ' ช่องทาง'), 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + 27);

        if ($claim->note) {
            $this->font($pdf, 10.5);
            $text = $this->t('หมายเหตุ: ' . $claim->note);
            $nb = max(1, (int) ceil($pdf->GetStringWidth($text) / 180));
            $h = 4 + $nb * 5;
            $top = $pdf->GetY();
            $pdf->SetFillColor(255, 248, 225);
            $pdf->Rect(12, $top, 186, $h, 'F');
            $pdf->SetXY(15, $top + 2);
            $pdf->MultiCell(180, 5, $text, 0, 'L');
            $pdf->SetY($top + $h + 3);
        }
    }

    /** A light card: small grey label, then lines (the first one darker). */
    protected function infoCard(Fpdi $pdf, float $x, float $y, float $w, float $h, string $label, array $lines): void
    {
        $pdf->SetFillColor(246, 247, 249);
        $pdf->Rect($x, $y, $w, $h, 'F');
        $pdf->SetFillColor(...$this->accent);
        $pdf->Rect($x, $y, 1.4, $h, 'F');
        $this->font($pdf, 9.5);
        $pdf->SetTextColor(120, 120, 120);
        $pdf->SetXY($x + 4, $y + 2);
        $pdf->Cell($w - 6, 4.5, $this->t($label), 0, 0);
        $yy = $y + 7.5;
        foreach (array_slice($lines, 0, 3) as $i => $line) {
            $this->font($pdf, $i === 0 ? 12 : 10);
            $pdf->SetTextColor(...($i === 0 ? [30, 30, 30] : [90, 90, 90]));
            $pdf->SetXY($x + 4, $yy);
            $pdf->Cell($w - 6, 5, $this->fit($pdf, $line, $w - 6), 0, 0);
            $yy += $i === 0 ? 5.5 : 4.8;
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    protected function sectionTitle(Fpdi $pdf, string $title, string $sub = ''): void
    {
        if ($pdf->GetY() > 262) {
            $pdf->AddPage('P', 'A4');
            $pdf->SetY(12);
        }
        $y = $pdf->GetY() + 1;
        $this->font($pdf, 14);
        $pdf->SetTextColor(...$this->shade($this->accent, -0.2));
        $this->bold($pdf, 12, $y, 120, 7, $title);
        $tw = $pdf->GetStringWidth($this->t($title));
        if ($sub !== '') {
            $this->font($pdf, 9.5);
            $pdf->SetTextColor(130, 130, 130);
            $pdf->SetXY(12 + $tw + 4, $y + 1.2);
            $pdf->Cell(100, 6, $this->t($sub), 0, 0);
        }
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(...$this->tint($this->accent, 0.45));
        $pdf->SetLineWidth(0.4);
        $pdf->Line(12, $y + 8, 198, $y + 8);
        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetY($y + 10);
    }

    /** The head of one payment channel in the list: number, how, payee, people, amount, slip / receipt. */
    protected function channelStrip(Fpdi $pdf, ExpenseClaim $claim, array $g, bool $continued = false): void
    {
        if ($pdf->GetY() > 255) {
            $this->continuedPage($pdf, $claim);
        }
        $y = $pdf->GetY();
        $ch = $g['channel'];
        $base = $ch ? $this->accent : [220, 53, 69];
        $pdf->SetFillColor(...$this->tint($base, 0.13));
        $pdf->Rect(12, $y, 186, 11.5, 'F');
        $pdf->SetFillColor(...$base);
        $pdf->Rect(12, $y, 1.6, 11.5, 'F');
        $this->font($pdf, 12);
        $pdf->SetTextColor(...$this->shade($base, -0.25));
        $title = $ch ? 'ช่องทาง #' . ($this->channelNo[$ch->id] ?? '?') : 'ยังไม่ระบุช่องทางชำระเงิน';
        $this->bold($pdf, 16, $y + 0.8, 40, 6, $title . ($continued ? ' (ต่อ)' : ''));
        $tw = $pdf->GetStringWidth($this->t($title . ($continued ? ' (ต่อ)' : ''))) + 6;
        $pdf->SetTextColor(40, 40, 40);
        $this->font($pdf, 11);
        if ($ch) {
            $pdf->SetXY(16 + $tw, $y + 0.8);
            $pdf->Cell(130 - $tw, 6, $this->fit($pdf, $this->channelText($ch), 130 - $tw), 0, 0);
        }
        // proof status (slip / receipt) under the title
        $pk = $claim->channelProofs($ch?->id);
        $this->font($pdf, 9);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->SetXY(16, $y + 6.3);
        $pdf->Cell(120, 4.5, $this->t('สลิปโอนเงิน: ' . ($pk->where('kind', 'slip')->count() ? 'มี (' . $pk->where('kind', 'slip')->count() . ')' : 'ยังไม่มี')
            . '   ·   ใบเสร็จผู้รับเงิน: ' . ($pk->where('kind', 'receipt')->count() ? 'มี (' . $pk->where('kind', 'receipt')->count() . ')' : 'ยังไม่มี')
            . ($ch && ! empty($ch->files) ? '   ·   QR / ไฟล์ช่องทาง อยู่ในหน้าช่องทาง #' . ($this->channelNo[$ch->id] ?? '?') : '')), 0, 0);
        // people + amount on the right
        $this->font($pdf, 10);
        $pdf->SetXY(140, $y + 0.8);
        $pdf->Cell(55, 5, $this->t($g['expenses']->pluck('employee_id')->unique()->count() . ' คน'), 0, 0, 'R');
        $this->font($pdf, 13);
        $pdf->SetTextColor(...$this->shade($base, -0.25));
        $this->bold($pdf, 140, $y + 5.3, 55, 6, number_format((float) $g['total'], 2) . ' บาท', 'R');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + 13);
    }

    /**
     * One person: number, photo, name / Thai name / passport / work permit /
     * employer on the left, each expense (job + lines) in the middle, their
     * total on the right. Starts a new page (via $onBreak) rather than cut.
     */
    protected function personRow(Fpdi $pdf, Collection $personExpenses, ?int $no, bool $zebra, ?callable $onBreak = null): void
    {
        $first = $personExpenses->first();
        $emp = $first->employee;
        // the middle column: [kind, text, amount]
        $items = [];
        foreach ($personExpenses as $e) {
            $items[] = ['job', trim(($e->context_label ?? '') . ' · บันทึก ' . $e->created_at->format('d/m/Y')), null];
            foreach ($e->lines as $l) {
                $items[] = ['line', $l->description, (float) $l->amount];
            }
            if ($e->lines->isEmpty()) {
                $items[] = ['line', '-', (float) $e->total];
            }
            if ($e->note) {
                $items[] = ['note', 'หมายเหตุ: ' . $e->note, null];
            }
        }
        $itemsH = array_sum(array_map(fn ($it) => $it[0] === 'line' ? 5 : 4.4, $items));
        $files = $personExpenses->sum(fn ($e) => $e->files->count());
        $h = max($files ? 27.5 : 23, $itemsH + 5); // the left column: name + 3 lines (+ the files line)
        if ($pdf->GetY() + $h > 282 && $onBreak) {
            $onBreak();
        }
        $y = $pdf->GetY();
        if ($zebra) {
            $pdf->SetFillColor(250, 250, 251);
            $pdf->Rect(12, $y, 186, $h, 'F');
        }
        // number
        if ($no !== null) {
            $this->font($pdf, 10);
            $pdf->SetTextColor(150, 150, 150);
            $pdf->SetXY(12, $y + 2);
            $pdf->Cell(7, 5, (string) $no, 0, 0, 'C');
        }
        // photo (or initials)
        $px = 19.5;
        if ($ph = $this->photoThumb($emp)) {
            $pdf->Image($ph, $px, $y + 2.5, 15, 18);
        } else {
            $pdf->SetFillColor(...$this->tint($this->accent, 0.2));
            $pdf->Rect($px, $y + 2.5, 15, 18, 'F');
            $this->font($pdf, 14);
            $pdf->SetTextColor(...$this->shade($this->accent, -0.2));
            $pdf->SetXY($px, $y + 8);
            $pdf->Cell(15, 6, $this->t($this->initials($first)), 0, 0, 'C');
        }
        $pdf->SetDrawColor(220, 220, 225);
        $pdf->Rect($px, $y + 2.5, 15, 18, 'D');
        // who
        $ix = 37;
        $iw = 58;
        $this->font($pdf, 12.5);
        $pdf->SetTextColor(25, 25, 25);
        $this->bold($pdf, $ix, $y + 2, $iw, 5.5, $this->personName($first), 'L', true);
        $this->font($pdf, 9.5);
        $pdf->SetTextColor(95, 95, 95);
        $yy = $y + 7.6;
        foreach (array_filter([
            $emp ? trim(($emp->employeeTitleTh ?? '') . ' ' . ($emp->employeeNameTh ?? '')) : null,
            trim(($emp?->employeePassport ? 'พาสปอร์ต ' . $emp->employeePassport : '') . ($emp?->employeeWorkPermit ? '   WP ' . $emp->employeeWorkPermit : '')
                . (($t = $emp?->workPermitTypeLabel()) ? '   (' . $t . ')' : '')), // + ประเภทใบอนุญาตทำงาน (2026-11-30)
            $first->employer->employerNameTh ?? null,
        ]) as $line) {
            $pdf->SetXY($ix, $yy);
            $pdf->Cell($iw, 4.2, $this->fit($pdf, $line, $iw), 0, 0);
            $yy += 4.2;
        }
        if ($files) {
            $this->font($pdf, 9);
            $pdf->SetTextColor(...$this->shade($this->accent, -0.15));
            $pdf->SetXY($ix, $yy + 0.3);
            $pdf->Cell($iw, 4, $this->t('แนบหลักฐาน ' . $files . ' ไฟล์ ' . ($this->wants('evidence') ? '(หน้าถัดไปของเอกสาร)' : '(ไม่รวมในไฟล์นี้)')), 0, 0);
        }
        // what was spent
        $mx = 97;
        $yy = $y + 2.2;
        foreach ($items as [$kind, $text, $amount]) {
            if ($kind === 'job') {
                $this->font($pdf, 9);
                $pdf->SetTextColor(...$this->shade($this->accent, -0.15));
                $pdf->SetXY($mx, $yy);
                $pdf->Cell(74, 4.4, $this->fit($pdf, $text, 74), 0, 0);
                $yy += 4.4;
            } elseif ($kind === 'note') {
                $this->font($pdf, 9);
                $pdf->SetTextColor(130, 130, 130);
                $pdf->SetXY($mx, $yy);
                $pdf->Cell(74, 4.4, $this->fit($pdf, $text, 74), 0, 0);
                $yy += 4.4;
            } else {
                $this->font($pdf, 11);
                $pdf->SetTextColor(45, 45, 45);
                $pdf->SetXY($mx + 2, $yy);
                $pdf->Cell(50, 5, $this->fit($pdf, $text, 50), 0, 0);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->Cell(22, 5, number_format((float) $amount, 2), 0, 0, 'R');
                $yy += 5;
            }
        }
        // their total
        $this->font($pdf, 13);
        $pdf->SetTextColor(20, 20, 20);
        $this->bold($pdf, 172, $y + 2, 25, 6, number_format((float) $personExpenses->sum('total'), 2), 'R');
        $this->font($pdf, 8.5);
        $pdf->SetTextColor(140, 140, 140);
        $pdf->SetXY(172, $y + 8);
        $pdf->Cell(25, 4, $this->t('บาท'), 0, 0, 'R');
        // line under the row
        $pdf->SetDrawColor(232, 232, 236);
        $pdf->Line(12, $y + $h, 198, $y + $h);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + $h);
    }

    /** A follow-on page of the summary: a slim band with the claim number. */
    protected function continuedPage(Fpdi $pdf, ExpenseClaim $claim): void
    {
        $pdf->AddPage('P', 'A4');
        $pdf->SetFillColor(...$this->accent);
        $pdf->Rect(0, 0, 210, 9, 'F');
        $this->font($pdf, 10.5);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY(12, 1.5);
        $pdf->Cell(186, 6, $this->t('ใบเบิกค่าใช้จ่ายดำเนินงาน · ' . $claim->claim_no . ' (ต่อ)'), 0, 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY(14);
    }

    protected function grandTotal(Fpdi $pdf, ExpenseClaim $claim, Collection $expenses): void
    {
        if ($pdf->GetY() > 258) {
            $this->continuedPage($pdf, $claim);
        }
        $y = $pdf->GetY() + 1;
        $total = (float) $expenses->sum('total');
        $this->font($pdf, 10);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->SetXY(12, $y + 1);
        $pdf->Cell(95, 5, $this->t($expenses->pluck('employee_id')->unique()->count() . ' คน · ' . $expenses->count() . ' รายการ'), 0, 0);
        $pdf->SetFillColor(...$this->accent);
        $pdf->Rect(110, $y, 88, 13, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $this->font($pdf, 12);
        $pdf->SetXY(114, $y + 3.5);
        $pdf->Cell(30, 6, $this->t('รวมทั้งสิ้น'), 0, 0);
        $this->font($pdf, 17);
        $this->bold($pdf, 140, $y + 2.6, 55, 8, number_format($total, 2) . ' บาท', 'R');
        $this->font($pdf, 10);
        $pdf->SetTextColor(...$this->shade($this->accent, -0.25));
        $pdf->SetXY(12, $y + 14);
        $pdf->Cell(186, 5, $this->t('(' . $this->bahtText($total) . ')'), 0, 0, 'R');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + 22);
    }

    /** How much to pay through each channel — a light table. */
    protected function channelSummary(Fpdi $pdf, ExpenseClaim $claim, array $groups): void
    {
        $need = 22 + count($groups) * 7;
        if ($pdf->GetY() + min($need, 60) > 282) {
            $this->continuedPage($pdf, $claim);
        }
        $this->sectionTitle($pdf, 'สรุปยอดที่ต้องชำระตามช่องทาง');
        $w = [16, 100, 16, 28, 26];
        $x = 12;
        $y = $pdf->GetY();
        $pdf->SetFillColor(...$this->accent);
        $pdf->Rect($x, $y, 186, 7, 'F');
        $this->font($pdf, 10);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY($x, $y);
        foreach (['ช่องทาง', 'รายละเอียด', 'คน', 'ยอดชำระ', 'สลิป / ใบเสร็จ'] as $i => $l) {
            $pdf->Cell($w[$i], 7, $this->t($l), 0, 0, $i === 1 ? 'L' : 'C');
        }
        $pdf->SetTextColor(40, 40, 40);
        $y += 7;
        foreach ($groups as $k => $g) {
            if ($y > 280) {
                $this->continuedPage($pdf, $claim);
                $y = $pdf->GetY();
            }
            if ($k % 2) {
                $pdf->SetFillColor(248, 248, 250);
                $pdf->Rect($x, $y, 186, 7, 'F');
            }
            $pk = $claim->channelProofs($g['channel']?->id);
            $this->font($pdf, 10.5);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w[0], 7, $g['channel'] ? $this->t('#' . $this->channelNo[$g['channel']->id]) : '-', 0, 0, 'C');
            $pdf->Cell($w[1], 7, $this->fit($pdf, $g['channel'] ? $this->channelText($g['channel']) : 'ยังไม่ระบุช่องทางชำระเงิน', $w[1]), 0, 0);
            $pdf->Cell($w[2], 7, (string) $g['expenses']->pluck('employee_id')->unique()->count(), 0, 0, 'C');
            $pdf->Cell($w[3], 7, number_format($g['total'], 2), 0, 0, 'R');
            $pdf->Cell($w[4], 7, $this->t(($pk->where('kind', 'slip')->count() ? 'มี' : '-') . ' / ' . ($pk->where('kind', 'receipt')->count() ? 'มี' : '-')), 0, 0, 'C');
            $y += 7;
        }
        // slips / receipts attached together for the whole claim (2026-12-23)
        $cp = $claim->combinedProofs();
        if ($cp->isNotEmpty()) {
            $this->font($pdf, 10.5);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w[0] + $w[1] + $w[2] + $w[3], 7, $this->t('หลักฐานรวมของทั้งใบเบิก — สลิป ' . $cp->where('kind', 'slip')->count() . ' · ใบเสร็จ ' . $cp->where('kind', 'receipt')->count() . ' (หน้าท้ายเอกสาร)'), 0, 0, 'L');
            $pdf->Cell($w[4], 7, $this->t(($cp->where('kind', 'slip')->count() ? 'มี' : '-') . ' / ' . ($cp->where('kind', 'receipt')->count() ? 'มี' : '-')), 0, 0, 'C');
            $y += 7;
        }
        $pdf->SetDrawColor(...$this->tint($this->accent, 0.45));
        $pdf->Line($x, $y, $x + 186, $y);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetY($y + 2);
    }

    /**
     * The payment channel (2026-12-23 compact): details on the left, QR on the right,
     * together about the top quarter of the page — returns true when the rest of the page
     * is free for what follows (the first proof of work / slip goes there).
     * $withProofs: also print this channel's slips / receipts right after (old callers).
     */
    protected function channelPages(Fpdi $pdf, ExpenseClaim $claim, PaymentChannel $channel, Collection $members, float $total, bool $withProofs = true): bool
    {
        $label = 'ช่องทาง #' . ($this->channelNo[$channel->id] ?? '?');
        $pdf->AddPage('P', 'A4');
        $this->band($pdf, 'ช่องทางชำระเงิน #' . ($this->channelNo[$channel->id] ?? '?') . ' — ' . $claim->claim_no);
        $top = 21;
        $images = [];
        $pdfs = [];
        foreach ($channel->files ?? [] as $f) {
            $path = Storage::disk('local')->path($f['path']);
            $kind = file_exists($path) ? $this->fileKind($path) : null;
            if ($kind === 'image' && ($img = $this->normalizeImage($path))) {
                $this->tempImageFiles[] = $img;
                $images[] = $img;
            } elseif ($kind === 'pdf') {
                $pdfs[] = [$path, $f['name'] ?? ''];
            } else {
                $this->notes[] = 'ไฟล์ช่องทางชำระเงินเปิดไม่ได้: ' . ($f['name'] ?? basename($f['path']));
            }
        }
        // QR box on the right (one or more pictures side by side), 62 mm high
        $qrH = 62;
        $textW = $images ? 116 : 186;
        if ($images) {
            $boxX = 12 + $textW + 4;
            $boxW = 198 - $boxX;
            $each = ($boxW - 2 * (count($images) - 1)) / count($images);
            foreach ($images as $i => $img) {
                $this->placeImage($pdf, $img, $boxX + $i * ($each + 2), $top, $each, $qrH);
            }
        }
        // details on the left
        $pdf->SetXY(12, $top);
        $this->font($pdf, 13);
        $pdf->MultiCell($textW, 6, $this->t($this->channelText($channel)), 0, 'L');
        if ($channel->note) {
            $this->font($pdf, 10);
            $pdf->SetX(12);
            $pdf->MultiCell($textW, 4.6, $this->t($channel->note), 0, 'L');
        }
        $this->font($pdf, 14);
        $pdf->SetTextColor(...$this->accent);
        $pdf->SetX(12);
        $pdf->MultiCell($textW, 7, $this->t('ยอดชำระผ่านช่องทางนี้: ' . number_format($total, 2) . ' บาท'), 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $this->font($pdf, 9.5);
        $names = $members->map(fn ($e) => $this->personName($e) . ' (' . number_format((float) $e->total, 2) . ')')->implode(', ');
        $pdf->SetX(12);
        $pdf->MultiCell($textW, 4.4, $this->t('ลูกจ้าง ' . $members->pluck('employee_id')->unique()->count() . ' คน: ' . $names), 0, 'L');
        $bottom = max($pdf->GetY(), $images ? $top + $qrH : 0) + 3;
        $pdf->SetDrawColor(190, 190, 190);
        $pdf->Line(12, $bottom, 198, $bottom);
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetY($bottom + 2);
        $open = $pdf->GetY() < 140;   // a long list of names can fill the page — then what follows starts a new page

        foreach ($pdfs as [$path, $name]) {   // a QR sent as a PDF: its own pages, as before
            $this->pdfPages($pdf, $path, 'QR / ช่องทางชำระเงิน #' . ($this->channelNo[$channel->id] ?? '?'), $name);
            $open = false;
        }
        if ($withProofs) {
            $this->proofPages($pdf, $claim, $channel->id, $label, $open);
            $open = false;
        }

        return $open;
    }

    /** The slips, then the receipts, of one payment channel — one page each (2026-11-28). */
    protected function proofPages(Fpdi $pdf, ExpenseClaim $claim, ?int $channelId, string $label, bool $open = false, bool $combined = false): void
    {
        $proofs = $combined ? $claim->combinedProofs() : $claim->channelProofs($channelId);   // 2026-12-23
        foreach (['slip' => 'สลิป / หลักฐานการชำระเงิน', 'receipt' => 'ใบเสร็จจากระบบผู้รับเงิน'] as $kind => $kindLabel) {
            if (! $this->wants($kind === 'slip' ? 'slips' : 'receipts')) {
                continue;
            }
            foreach ($proofs->where('kind', $kind) as $p) {
                $path = Storage::disk('local')->path($p->path);
                $fk = file_exists($path) ? $this->fileKind($path) : null;
                $title = $kindLabel . ' — ' . $label . ' — ' . $claim->claim_no;
                if ($fk === 'image' && ($img = $this->normalizeImage($path))) {
                    $this->tempImageFiles[] = $img;
                    if ($open) {   // under the QR (2026-12-23)
                        $y = $this->bandAt($pdf, $title, $pdf->GetY());
                        $this->placeImage($pdf, $img, 12, $y + 1, 186, 284 - $y - 1);
                        $open = false;
                    } else {
                        $pdf->AddPage('P', 'A4');
                        $this->band($pdf, $title);
                        $this->placeImage($pdf, $img, 10, 22, 190, 262);
                    }
                } elseif ($fk === 'pdf') {
                    $open = false;
                    $this->pdfPages($pdf, $path, $title, $p->original_name ?? '');
                } else {
                    $this->notice($pdf, 'ไฟล์เปิดไม่ได้: ' . ($p->original_name ?: basename($p->path)) . ' (' . $kindLabel . ')');
                }
            }
        }
    }

    /**
     * One person's proof-of-work files (2026-11-30): only when there are any
     * ($always = the per-person ZIP, where the file is about this person).
     * The first page starts with the person's row (photo, details, lines);
     * an image fits under it when there is room, else every file has its own page.
     */
    protected function personPages(Fpdi $pdf, ExpenseClaim $claim, Collection $personExpenses, bool $always = false, bool $open = false): bool
    {
        $files = $this->wants('evidence')
            ? $personExpenses->flatMap(fn ($e) => $e->files->map(fn ($f) => [$e, $f]))->values()
            : collect();
        if ($files->isEmpty() && ! $always) {
            return false;
        }
        // pictures first: the first one fits on the page with the person's details
        $files = $files->sortBy(fn ($pair) => $pair[1]->isImage() ? 0 : 1)->values();
        $first = $personExpenses->first();
        $title = ($files->isNotEmpty() ? 'หลักฐานการดำเนินงาน — ' : '') . $this->personName($first) . ' — ' . $claim->claim_no;
        $pdf->SetAutoPageBreak(false);
        if ($open) {   // the free part of the QR page (2026-12-23)
            $pdf->SetY($this->bandAt($pdf, $title, $pdf->GetY()));
        } else {
            $pdf->AddPage('P', 'A4');
            $this->band($pdf, $title);
            $pdf->SetY(21);
        }
        $this->personRow($pdf, $personExpenses, null, false, fn () => $this->continuedPage($pdf, $claim));
        if ($always) {
            $this->font($pdf, 10.5);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->SetXY(12, $pdf->GetY() + 2);
            foreach ($personExpenses as $e) {
                $pdf->Cell(186, 5.5, $this->t('ช่องทางชำระเงิน: ' . ($e->paymentChannel ? '#' . ($this->channelNo[$e->payment_channel_id] ?? '?') . ' ' . $this->channelText($e->paymentChannel) : 'ยังไม่ระบุ')), 0, 2);
            }
            $pdf->SetTextColor(0, 0, 0);
        }
        // what follows: the files, in order
        if ($files->isNotEmpty()) {
            $this->font($pdf, 9.5);
            $pdf->SetTextColor(110, 110, 110);
            $list = $files->map(fn ($pair, $i) => ($i + 1) . ') ' . ($pair[1]->original_name ?: basename($pair[1]->path)) . ($pair[1]->isImage() ? '' : ' (PDF)'))->implode('   ');
            $pdf->SetXY(12, $pdf->GetY() + 1.5);
            $pdf->MultiCell(186, 4.5, $this->t('ไฟล์แนบ ' . $files->count() . ' ไฟล์: ' . $list), 0, 'L');
            $pdf->SetTextColor(0, 0, 0);
        }
        $pdf->SetAutoPageBreak(true, 12);
        $room = 284 - $pdf->GetY();

        foreach ($files as $i => [$e, $f]) {
            $path = Storage::disk('local')->path($f->path);
            $kind = file_exists($path) ? $this->fileKind($path) : null;
            $title = 'หลักฐานการดำเนินงาน — ' . $this->personName($e) . ' (' . ($i + 1) . '/' . $files->count() . ')';
            if ($kind === 'image' && ($img = $this->normalizeImage($path))) {
                $this->tempImageFiles[] = $img;
                if ($i === 0 && $room >= ($open ? 90 : 110)) { // under the person's row
                    $this->placeImage($pdf, $img, 12, $pdf->GetY() + 4, 186, $room - 6);
                } else {
                    $pdf->AddPage('P', 'A4');
                    $this->band($pdf, $title);
                    $this->placeImage($pdf, $img, 10, 22, 190, 262);
                }
            } elseif ($kind === 'pdf') {
                $this->pdfPages($pdf, $path, $title, $f->original_name ?? '');
            } else {
                $this->notice($pdf, 'ไฟล์หลักฐานเปิดไม่ได้: ' . ($f->original_name ?: basename($f->path)) . ' (' . $this->personName($e) . ')');
            }
        }
        return $open;
    }

    // ── look (2026-11-30) ────────────────────────────────────────────────

    /** The brand's main colour (Super Admin → Branding), as RGB. */
    protected function brandRgb(): array
    {
        $hex = ltrim((string) (BrandService::current()['primary_color'] ?? ''), '#');
        if (! preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return [234, 88, 12];
        }

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** a colour mixed with white: 0 = white, 1 = the colour */
    protected function tint(array $rgb, float $k): array
    {
        return array_map(fn ($c) => (int) round($c * $k + 255 * (1 - $k)), $rgb);
    }

    /** darker (k < 0) */
    protected function shade(array $rgb, float $k): array
    {
        return array_map(fn ($c) => (int) max(0, min(255, round($c * (1 + $k)))), $rgb);
    }

    protected function statusRgb(string $status): array
    {
        return ['pending' => [217, 119, 6], 'approved' => [13, 110, 253], 'paid' => [25, 135, 84], 'cancelled' => [108, 117, 125]][$status] ?? [80, 80, 80];
    }

    /** Heavier text (the Thai font has no bold): drawn twice, a hair apart. */
    protected function bold(Fpdi $pdf, float $x, float $y, float $w, float $h, string $text, string $align = 'L', bool $fit = false): void
    {
        $t = $fit ? $this->fit($pdf, $text, $w) : $this->t($text);
        foreach ([0, 0.18] as $dx) {
            $pdf->SetXY($x + $dx, $y);
            $pdf->Cell($w, $h, $t, 0, 0, $align);
        }
    }

    protected function initials(EmployeeExpense $e): string
    {
        $name = trim((string) ($e->employee?->getRawOriginal('employeeNameEn') ?: $e->employee?->employeeNameTh));
        $parts = preg_split('/\s+/u', $name) ?: [];

        // a Thai leading vowel (เ แ โ ใ ไ) is not the initial: "เจ…" → "จ"
        return mb_strtoupper(implode('', array_map(fn ($p) => mb_substr(preg_replace('/^[เแโใไ]/u', '', $p) ?: $p, 0, 1), array_slice(array_filter($parts), 0, 2)))) ?: '?';
    }

    /** The employee's photo, cut to 5:6 and made small (the same file again for a second row). */
    protected function photoThumb($employee): ?string
    {
        if (! $employee) {
            return null;
        }
        $raw = $employee->getRawOriginal('employeePhoto');
        $path = $raw ? Storage::disk('public')->path($raw) : null;

        return $path ? $this->thumb($path, 300, 360, true) : null;
    }

    /** The active brand logo (raster images only), small. */
    protected function logoThumb(): ?string
    {
        $logo = BrandService::current()['active_logo'] ?? null;
        if (! $logo || ! Storage::disk('public')->exists($logo)) {
            return null;
        }

        return $this->thumb(Storage::disk('public')->path($logo), 400, 400, false);
    }

    /** A small JPEG of a picture (white behind transparency, upright), or null when it is not a picture. */
    protected function thumb(string $path, int $maxW, int $maxH, bool $crop): ?string
    {
        $key = $path . '|' . $maxW . 'x' . $maxH . ($crop ? 'c' : '');
        if (array_key_exists($key, $this->thumbCache)) {
            return $this->thumbCache[$key];
        }
        $out = null;
        try {
            if (is_file($path) && filesize($path) <= 40 * 1048576 && function_exists('imagecreatefromstring')) {
                $data = file_get_contents($path);
                $src = $data ? @imagecreatefromstring($data) : false;
                if ($src) {
                    $src = $this->applyExifOrientation($src, $this->jpegOrientation($data));
                    $w = imagesx($src);
                    $h = imagesy($src);
                    [$sx, $sy, $sw, $sh] = [0, 0, $w, $h];
                    if ($crop) { // centre part with the box's shape (a face is usually in the upper middle)
                        $ratio = $maxW / $maxH;
                        if ($w / $h > $ratio) {
                            $sw = (int) round($h * $ratio);
                            $sx = (int) round(($w - $sw) / 2);
                        } else {
                            $sh = (int) round($w / $ratio);
                            $sy = (int) round(($h - $sh) * 0.25);
                        }
                        [$tw, $th] = [$maxW, $maxH];
                    } else {
                        $k = min(1, $maxW / $w, $maxH / $h);
                        [$tw, $th] = [max(1, (int) round($w * $k)), max(1, (int) round($h * $k))];
                    }
                    $dst = imagecreatetruecolor($tw, $th);
                    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $sw, $sh);
                    imagedestroy($src);
                    $base = tempnam(sys_get_temp_dir(), 'ec_thumb_');
                    $out = $base . '.jpg';
                    @unlink($base);
                    imagejpeg($dst, $out, 85);
                    imagedestroy($dst);
                    $this->thumbFiles[] = $out;
                }
                unset($data);
            }
        } catch (Throwable $e) {
            Log::warning('ExpenseClaimPdf: picture skipped: ' . $e->getMessage());
            $out = null;
        }

        return $this->thumbCache[$key] = $out;
    }

    /**
     * People in the order of the summary list (channel by channel), each with
     * all of their expenses on the claim.
     */
    protected function orderedPeople(array $groups, Collection $expenses): Collection
    {
        $order = [];
        foreach ($groups as $g) {
            foreach ($g['expenses'] as $e) {
                $order[$e->employee_id] = true;
            }
        }
        $by = $expenses->groupBy('employee_id');

        return collect(array_keys($order))->map(fn ($id) => $by->get($id))->filter()->values();
    }

    protected function bahtText(float $amount): string
    {
        $units = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน', 'ล้าน'];
        $nums = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
        $amount = round($amount, 2);
        $baht = (int) floor($amount);
        $satang = (int) round(($amount - $baht) * 100);
        $words = $this->numberToThaiWords($baht, $nums, $units);

        return ($words === '' ? 'ศูนย์' : $words) . 'บาท' . ($satang > 0 ? $this->numberToThaiWords($satang, $nums, $units) . 'สตางค์' : 'ถ้วน');
    }

    protected function numberToThaiWords(int $n, array $nums, array $units): string
    {
        if ($n === 0) {
            return '';
        }
        if ($n >= 1000000) {
            return $this->numberToThaiWords(intdiv($n, 1000000), $nums, $units) . 'ล้าน' . $this->numberToThaiWords($n % 1000000, $nums, $units);
        }
        $str = (string) $n;
        $len = strlen($str);
        $result = '';
        for ($i = 0; $i < $len; $i++) {
            $digit = (int) $str[$i];
            $position = $len - $i - 1;
            if ($digit === 0) {
                continue;
            }
            if ($position === 0 && $digit === 1 && $len > 1) {
                $result .= 'เอ็ด';
            } elseif ($position === 1 && $digit === 2) {
                $result .= 'ยี่' . $units[$position];
            } elseif ($position === 1 && $digit === 1) {
                $result .= $units[$position];
            } else {
                $result .= $nums[$digit] . $units[$position];
            }
        }

        return $result;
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
                if (property_exists($pdf, 'foreignPages')) {
                    $pdf->foreignPages[$pdf->PageNo()] = true;
                }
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
        if ($pdf->GetY() > 236) {
            $pdf->AddPage('P', 'A4');
            $pdf->SetY(14);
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
        $pdf->SetDrawColor(225, 225, 230);
        foreach ($cols as $i => [$role, $who, $date, $extra]) {
            $x = 12 + $i * 62;
            $pdf->Rect($x + 1, $top - 3, 60, 44, 'D');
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
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetXY(12, $top + 42);
    }

    /** The scanned approval signed on paper, after the cover (2026-11-28). */
    protected function approvalDocPages(Fpdi $pdf, ExpenseClaim $claim): void
    {
        if (! $this->wants('approval') || $claim->approval_method !== 'paper' || ! $claim->approval_doc_path) {
            return;
        }
        $path = Storage::disk('local')->path($claim->approval_doc_path);
        $fk = file_exists($path) ? $this->fileKind($path) : null;
        $title = 'เอกสารอนุมัติที่ลงนาม — ' . ($claim->approval_signer_name ?: '-') . ' — ' . $claim->claim_no;
        if ($fk === 'image' && ($img = $this->normalizeImage($path))) {
            $this->tempImageFiles[] = $img;
            $pdf->AddPage('P', 'A4');
            $this->band($pdf, $title);
            $this->placeImage($pdf, $img, 10, 22, 190, 262);
        } elseif ($fk === 'pdf') {
            $this->pdfPages($pdf, $path, $title, basename($path));
        } else {
            $this->notice($pdf, 'ไฟล์เอกสารอนุมัติเปิดไม่ได้');
        }
    }

    /** A thinner title band part-way down a page; returns the Y under it (2026-12-23). */
    protected function bandAt(Fpdi $pdf, string $title, float $y): float
    {
        $this->font($pdf, 11);
        $pdf->SetFillColor(...$this->accent);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY(12, $y);
        $pdf->Cell(186, 6.5, $this->fit($pdf, '  ' . $title, 186), 0, 1, 'L', true);
        $pdf->SetTextColor(0, 0, 0);

        return $y + 8;
    }

    protected function band(Fpdi $pdf, string $title): void
    {
        $this->font($pdf, 13);
        $pdf->SetFillColor(...$this->accent);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY(12, 10);
        $pdf->Cell(186, 8, $this->fit($pdf, '  ' . $title, 186), 0, 1, 'L', true);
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
        // page number at the foot of our own pages (2026-11-30) — not on pages taken from a PDF file
        $pdf = new class extends Fpdi {
            public string $footerText = '';
            public bool $thaiFont = false;
            public array $foreignPages = [];

            public function Footer()
            {
                if ($this->footerText === '' || isset($this->foreignPages[$this->PageNo()])) {
                    return;
                }
                $this->thaiFont ? $this->SetFont('THSarabunNew', '', 10) : $this->SetFont('Arial', '', 7);
                $this->SetDrawColor(225, 225, 230);
                $this->Line(12, 288, 198, 288);
                $this->SetTextColor(140, 140, 140);
                $this->SetXY(12, 288.5);
                $this->Cell(140, 5, $this->footerText, 0, 0, 'L');
                $this->Cell(46, 5, $this->PageNo() . ' / {nb}', 0, 0, 'R');
                $this->SetTextColor(0, 0, 0);
                $this->SetDrawColor(0, 0, 0);
            }
        };
        $pdf->AliasNbPages();
        $pdf->SetAutoPageBreak(true, 12);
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
        $pdf->thaiFont = $this->thai;
        $pdf->footerText = $this->t($this->footer);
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
        $text = strtr($text, ['›' => '>', '·' => '|', '×' => 'x', '฿' => '']);
        $enc = @iconv('UTF-8', $this->thai ? 'cp874//IGNORE' : 'ISO-8859-1//TRANSLIT', $text);

        return $enc === false ? $text : $enc;
    }
}
