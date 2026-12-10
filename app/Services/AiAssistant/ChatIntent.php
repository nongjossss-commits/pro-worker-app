<?php

namespace App\Services\AiAssistant;

use App\Http\Controllers\AiAssistantController;
use App\Models\AiChatIntake;
use App\Models\AiRequest;
use App\Models\Employer;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Support\Facades\Cache;

/**
 * สมอง AI ช่วยตีความคำสั่งที่แนบไฟล์ (2026-12-10)
 * ชั้น 1 — กฎจับคำ (ChatIntake::parse): เข้าใจแล้วทำทันที เร็ว ไม่ต้องรอ
 * ชั้น 2 — ไม่แน่ใจ: ส่งข้อความ + ชื่อไฟล์ + งานที่ผู้ใช้มีสิทธิ์ ให้สมอง AI ในเครื่องออฟฟิศคิด (IntentBrain ฝั่ง AI Team Hub)
 *          ผลที่ได้ ตรวจซ้ำที่นี่: เลือกได้เฉพาะงานในรายการ · นายจ้างต้องเป็นคนที่ผู้ใช้มองเห็น
 * ชั้น 3 — เครื่อง AI ปิด / คิดไม่สำเร็จ / ไม่แน่ใจ: ใช้ค่าเดาเดิม (ตรวจว่ามีในระบบหรือยัง) หรือถามกลับด้วยคำถามที่ AI ตั้ง
 */
class ChatIntent
{
    /** ส่งให้สมอง AI คิด — คืน null ถ้าเครื่อง AI ไม่ออนไลน์ (ให้ใช้ค่าเดาเดิม) */
    public static function queue(AiChatIntake $in, User $u, string $text, string $label): ?AiRequest
    {
        if (! AiAssistantController::online() || trim($text) === '') {
            return null;
        }

        return AiRequest::create(['user_id' => $u->id, 'message' => $label, 'status' => 'queued', 'data' => [
            'intake' => ['id' => $in->id, 'status' => 'thinking'],
            'intent_req' => [
                'intake' => $in->id,
                'text' => mb_substr(trim(($in->command ?? '')), 0, 1500),
                'files' => collect($in->files)->pluck('name')->take(30)->values()->all(),
                'choices' => ChatIntake::actionChoices($u, $in->files ?? []),
                'employers' => Employer::query()->orderBy('employerNameTh')->limit(300)->get(['employerNameTh', 'employerNameEn'])
                    ->map(fn ($e) => $e->employerNameTh ?: $e->employerNameEn)->filter()->values()->all(),
                'state' => array_diff_key($in->state ?? [], array_flip(['auto', 'employer_choices', 'ai_question'])),
            ],
        ]]);
    }

    /** เรียกตอนหน้าแชทดึงสถานะ (ทำในนามผู้ใช้ → สิทธิ์/นายจ้างที่มองเห็นถูกต้อง) */
    public static function resolve(AiRequest $r): AiRequest
    {
        $req = $r->data['intent_req'] ?? null;
        if (! $req || ! in_array($r->status, ['done', 'failed'], true)) {
            return $r;
        }
        $lock = Cache::lock('ai-intent:'.$r->id, 30);
        if (! $lock->get()) {
            return $r;
        }
        try {
            $r->refresh();
            if (empty($r->data['intent_req'])) {
                return $r;                                                    // อีกคำขอทำไปแล้ว
            }
            $in = AiChatIntake::find($req['intake']);
            $u = User::find($r->user_id);
            if (! $in || ! $u || $in->status !== 'asking') {
                $r->update(['data' => array_diff_key($r->data, ['intent_req' => 1]), 'status' => 'done', 'reply' => $r->reply ?: __('This request has already been handled.')]);

                return $r;
            }
            $st = $in->state ?? [];
            $res = $r->status === 'done' ? ($r->data['intent'] ?? []) : [];
            $allowed = collect($req['choices'] ?? [])->pluck('value')->all();

            if (! empty($res['action']) && in_array($res['action'], $allowed, true)) {
                $st['action'] = $res['action'];
                unset($st['auto']);
            } elseif ($r->status === 'done' && ! empty($res['question'])) {
                unset($st['action'], $st['auto']);                            // AI ไม่แน่ใจ → ถามกลับด้วยคำถามของ AI (+ ปุ่ม + พิมพ์ตอบได้)
                $st['ai_question'] = mb_substr($res['question'], 0, 300);
            }
            // ส่วนอื่นที่ AI เข้าใจ: ตรวจซ้ำด้วยข้อมูลจริงก่อนใช้
            if (! empty($res['employer']) && empty($st['employer_id'])) {
                $p = ChatIntake::parse('นายจ้าง '.$res['employer'], []);
                if (! empty($p['employer_id'])) {
                    $st['employer_id'] = $p['employer_id'];
                }
            }
            foreach (['grouping', 'destination', 'start_date'] as $k) {
                if (! empty($res[$k]) && empty($st[$k])) {
                    $st[$k] = $res[$k];
                }
            }
            if (! empty($res['work_type']) && empty($st['work_type_id'])) {
                $wt = WorkType::query()->get(['id', 'name'])->first(fn ($w) => mb_stripos($w->name, $res['work_type']) !== false || mb_stripos($res['work_type'], $w->name) !== false);
                if ($wt) {
                    $st['work_type_id'] = $wt->id;
                }
            }
            $in->state = $st;
            $in->save();
            $why = ! empty($res['action']) && ! empty($res['reason']) ? $res['reason'] : null;

            $out = app(AiAssistantController::class)->step($in, $u, $r->message, $r);   // เติมคำตอบลงข้อความเดิม
            if ($why && $out->reply) {
                $out->update(['reply' => '💡 '.$why."\n\n".$out->reply]);
            } elseif ($why) {
                $out->update(['data' => ($out->data ?? []) + ['note' => $why]]);
            }

            return $out;
        } finally {
            $lock->release();
        }
    }
}
