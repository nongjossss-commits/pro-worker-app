<?php

namespace Tests\Feature;

use App\Models\AiChatIntake;
use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\User;
use App\Services\AiAssistant\ChatIntake;
use App\Services\AiAssistant\SlipMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — ฝ่ายการเงิน: จับคู่สลิปโอน/ชำระเงิน กับใบเสร็จกรมการจัดหางาน (รายงานอย่างเดียว) */
class AiSlipMatchTest extends TestCase
{
    use RefreshDatabase;

    private function docResult(): array
    {
        $receipt = fn ($no, $name, $items, $date) => ['kinds' => ['gov_receipt', 'gov_receipt'], 'total' => array_sum($items), 'items' => $items, 'name' => $name, 'payment_date' => $date, 'pages' => [1, 2]];
        $slip = fn ($page, $amount, $date, $reqs = [], $sure = true) => ['page' => $page, 'type' => 'payment_slip', 'image' => "pages/s-{$page}.jpg",
            'slip' => ['amount' => $amount, 'sure' => $sure, 'date' => $date, 'time' => '10:15', 'payee' => '', 'ref' => 'TX'.$page, 'request_nos' => $reqs, 'ocr_amounts' => [$amount]]];

        return ['files' => [
            ['file' => 'receipts.pdf', 'pages' => [], 'requests' => [
                '69144400814344' => $receipt('69144400814344', 'AUNG', [100, 300], '2026-12-08'),
                '69144400814345' => $receipt('69144400814345', 'MYA', [100, 300], '2026-12-08'),
                '69112000000001' => $receipt('69112000000001', 'HLA', [1800], '2026-12-09'),
                '69112000000002' => $receipt('69112000000002', 'KO', [1800], '2026-12-01'),
            ]],
            ['file' => 'slips.pdf', 'requests' => [], 'pages' => [
                $slip(1, 410.0, '2026-12-08', ['69144400814345']),   // เลขคำขอบนสลิป → MYA
                $slip(2, 410.0, '2026-12-08'),                       // ยอด+วัน → AUNG (เหลือคนเดียว)
                $slip(3, 1810.0, '2026-12-09'),                      // ยอด+วัน → HLA (KO วันไม่ตรง)
                $slip(4, 999.0, '2026-12-09'),                       // ไม่มีใบเสร็จ
                $slip(5, 415.0, '2026-12-08', ['69144400814344']),   // เลขตรงแต่ AUNG ถูกจับคู่ไปแล้ว → ไม่มีคู่
            ]],
        ]];
    }

    public function test_pairs_by_request_number_then_amount_plus_fee_and_date(): void
    {
        $p = SlipMatch::plan($this->docResult());
        $by = collect($p['slips'])->keyBy('page');
        $this->assertSame('69144400814345|receipts.pdf', $by[1]['match']);
        $this->assertSame('request_no', $by[1]['how']);
        $this->assertSame('ok_fee', $by[1]['note'], '410 vs 400 = the 10 baht payment fee, not an error');
        $this->assertSame('69144400814344|receipts.pdf', $by[2]['match']);
        $this->assertSame('amount_date', $by[2]['how']);
        $this->assertSame('69112000000001|receipts.pdf', $by[3]['match']);
        $this->assertNull($by[4]['match']);
        $this->assertSame('no_receipt', $by[4]['note']);
        $this->assertNull($by[5]['match']);
        $this->assertSame(['slips' => 5, 'receipts' => 4, 'matched' => 3, 'slips_alone' => 2, 'receipts_alone' => 1],
            array_intersect_key($p['summary'], array_flip(['slips', 'receipts', 'matched', 'slips_alone', 'receipts_alone'])));
        $this->assertSame(30.0, $p['summary']['fees']);
        $this->assertSame('mou_renew', collect($p['receipts'])->firstWhere('request_no', '69112000000001')['kind']);
        $this->assertTrue(SlipMatch::feeOk(1810, 1800));
        $this->assertFalse(SlipMatch::feeOk(1820, 1800));
    }

    public function test_report_page_and_chat_routing(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);

        $this->post(route('ai-updates.slips'), ['files' => [UploadedFile::fake()->create('slip.pdf', 10, 'application/pdf')]])->assertRedirect();
        $job = AiUpdateJob::where('kind', 'finance')->firstOrFail();
        $this->assertSame('queued', $job->status);
        $job->docJob->update(['status' => 'done', 'result' => $this->docResult()]);
        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('69144400814345')->assertSee('1,810.00');
        $this->assertSame('done', $job->fresh()->status, 'report only — nothing to save');

        $in = AiChatIntake::create(['user_id' => $u->id, 'command' => 'x', 'files' => [['name' => 'a.pdf', 'ext' => 'pdf', 'path' => 'x']], 'state' => [], 'status' => 'asking']);
        $st = ChatIntake::parse('ตรวจสลิปกับใบเสร็จชุดนี้ให้หน่อย', $in->files);
        $this->assertSame('check_slips', $st['action']);
    }
}
