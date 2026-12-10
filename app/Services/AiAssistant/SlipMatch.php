<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Carbon;

/**
 * ฝ่ายการเงิน: จับคู่สลิปโอน/ชำระเงิน กับใบเสร็จกรมการจัดหางาน (2026-12-10) — รายงานอย่างเดียว ไม่แก้ข้อมูล
 * ความรู้ที่เจ้าของยืนยัน (docs/ai-knowledge/e-workpermit.md ข้อ 4):
 *   ยอดสลิป ≠ ยอดใบเสร็จ — ส่วนต่างคือค่าธรรมเนียมการชำระ 10 บาท (400 → 410, 1,800 → 1,810)
 *   จับคู่ด้วยเลขที่คำขอ/วันที่ก่อน แล้วยอมรับส่วนต่างค่าธรรมเนียม ไม่ใช่มองว่ายอดผิด
 * ลำดับ: 1) เลขที่คำขอบนสลิป (Ref) ตรงกับใบเสร็จ · 2) ยอด = ใบเสร็จ + 10 (หรือเท่ากัน) และวันที่ห่างไม่เกิน 1 วัน
 */
class SlipMatch
{
    public const FEE = 10.0;

    /** @return array{slips: array, receipts: array, summary: array} */
    public static function plan(array $result): array
    {
        $receipts = [];
        $slips = [];
        foreach ($result['files'] ?? [] as $f) {
            foreach ($f['requests'] ?? [] as $no => $g) {
                if (in_array('gov_receipt', $g['kinds'] ?? [], true) && (float) ($g['total'] ?? 0) > 0) {
                    $receipts[] = ['key' => $no.'|'.$f['file'], 'request_no' => (string) $no, 'file' => $f['file'], 'name' => (string) ($g['name'] ?? ''),
                        'total' => round((float) $g['total'], 2), 'items' => $g['items'] ?? [], 'date' => $g['payment_date'] ?? null,
                        'pages' => $g['pages'] ?? [], 'kind' => ReceiptKind::guess($g)['kind'] ?? null, 'slip' => null];
                }
            }
            foreach ($f['pages'] ?? [] as $p) {
                if (($p['type'] ?? '') === 'payment_slip' && ! empty($p['slip'])) {
                    $slips[] = $p['slip'] + ['file' => $f['file'], 'page' => $p['page'], 'image' => $p['image'] ?? null, 'match' => null, 'how' => null, 'note' => null];
                }
            }
        }
        $used = [];
        foreach ($slips as &$s) {
            $amount = $s['amount'] ?? null;
            // 1) เลขที่คำขอบนสลิป
            $byNo = array_values(array_filter($receipts, fn ($r) => in_array($r['request_no'], $s['request_nos'] ?? [], true) && ! isset($used[$r['key']])));
            if (count($byNo) === 1) {
                $r = $byNo[0];
                $s['match'] = $r['key'];
                $s['how'] = 'request_no';
                $s['note'] = self::diffNote($amount, $r['total']);
                $used[$r['key']] = true;

                continue;
            }
            // 2) ยอด + วันที่
            if ($amount === null) {
                $s['note'] = 'no_amount';

                continue;
            }
            $cands = array_values(array_filter($receipts, fn ($r) => ! isset($used[$r['key']]) && self::feeOk($amount, $r['total'])
                && (! $s['date'] || ! $r['date'] || abs(Carbon::parse($s['date'])->diffInDays(Carbon::parse($r['date']))) <= 1)));
            if (count($cands) === 1) {
                $s['match'] = $cands[0]['key'];
                $s['how'] = 'amount_date';
                $s['note'] = self::diffNote($amount, $cands[0]['total']);
                $used[$cands[0]['key']] = true;
            } else {
                $s['note'] = $cands ? 'ambiguous' : 'no_receipt';
                $s['candidates'] = array_column($cands, 'key');
            }
        }
        unset($s);
        foreach ($receipts as &$r) {
            $r['slip'] = collect($slips)->search(fn ($s) => $s['match'] === $r['key']);
            $r['slip'] = $r['slip'] === false ? null : $r['slip'];
        }
        unset($r);
        $paid = array_sum(array_map(fn ($s) => (float) ($s['amount'] ?? 0), $slips));
        $billed = array_sum(array_column($receipts, 'total'));

        return ['slips' => $slips, 'receipts' => $receipts, 'summary' => [
            'slips' => count($slips), 'receipts' => count($receipts),
            'matched' => count(array_filter($slips, fn ($s) => $s['match'])),
            'slips_alone' => count(array_filter($slips, fn ($s) => ! $s['match'])),
            'receipts_alone' => count(array_filter($receipts, fn ($r) => $r['slip'] === null)),
            'paid' => round($paid, 2), 'receipts_total' => round($billed, 2),
            'fees' => round(array_sum(array_map(fn ($r) => $r['slip'] !== null ? (float) ($slips[$r['slip']]['amount'] ?? 0) - $r['total'] : 0, $receipts)), 2),
        ]];
    }

    public static function feeOk(?float $slip, float $receipt): bool
    {
        return $slip !== null && (abs($slip - $receipt - self::FEE) < 0.01 || abs($slip - $receipt) < 0.01);
    }

    /** ok_fee = ต่าง 10 บาท (ค่าธรรมเนียม) · ok_same = เท่ากัน · amount_diff = ต่างแบบอื่น (คนต้องดู) */
    private static function diffNote(?float $slip, float $receipt): string
    {
        return match (true) {
            $slip === null => 'no_amount',
            abs($slip - $receipt - self::FEE) < 0.01 => 'ok_fee',
            abs($slip - $receipt) < 0.01 => 'ok_same',
            default => 'amount_diff',
        };
    }
}
