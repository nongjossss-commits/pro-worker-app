<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\AiChatIntake;
use App\Models\AiKnowledge;
use App\Models\AiRequest;
use App\Models\Employee;
use App\Services\AiAssistant\BatchEdit;
use App\Services\AiAssistant\ChatIntake;
use App\Services\AiAssistant\DocsHub;
use App\Services\AiAssistant\EmployeeQuery;
use App\Services\AiAssistant\ResolutionEdit;
use App\Services\AiAssistant\WorkflowEdit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

/**
 * ผู้ช่วย AI — ฝั่งพนักงาน (ปุ่มลอยมุมขวาล่าง, partials/_ai_assistant)
 * สิทธิ์: use-ai-assistant · คำถามเข้าคิว ai_requests แล้วเครื่อง AI ในออฟฟิศมารับไปตอบ
 */
class AiAssistantController extends Controller
{
    /** สถานะเครื่อง AI + ประวัติล่าสุดของผู้ใช้คนนี้ */
    public function state(Request $request): JsonResponse
    {
        $items = AiRequest::where('user_id', $request->user()->id)->latest('id')->limit(20)->get()->reverse()->values()
            ->map(fn ($r) => \App\Services\AiAssistant\ChatFollowup::resolve(\App\Services\AiAssistant\ChatIntent::resolve($r)));

        return response()->json([
            'online' => self::online(),
            'items' => $items->map->toClient(),
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => 'required|string|max:2000']);
        $user = $request->user();

        // กันกดรัว: งานที่ยังรออยู่ของคนนี้ไม่เกิน 3 ข้อ
        if (AiRequest::where('user_id', $user->id)->whereIn('status', ['queued', 'working'])->count() >= 3) {
            return response()->json(['message' => __('Please wait for the AI assistant to answer your earlier questions first.')], 429);
        }
        // มีงานไฟล์ที่ยังถามค้างอยู่ (แชทรับไฟล์) → ข้อความนี้อาจเป็นคำตอบ/คำสั่งเพิ่ม เช่น พิมพ์ชื่อนายจ้าง หรือ "อัปเดตคนเดิม"
        $open = AiChatIntake::where('user_id', $user->id)->where('status', 'asking')->where('updated_at', '>=', now()->subHours(self::KEEP_HOURS))->latest('id')->first();
        if ($open && empty($open->state['kept']) && $open->updated_at->lt(now()->subMinutes(30))) {
            $open = null;                                                   // งานที่ถามค้าง (ไม่ใช่ไฟล์ที่เก็บไว้) หมดเวลา 30 นาทีเหมือนเดิม
        }
        // ไฟล์ที่ส่งไว้ก่อน (ให้ดู / เก็บไว้): ข้อความใหม่เกี่ยวกับไฟล์นั้นไหม — ไม่เกี่ยว = คำถามทั่วไปตามปกติ
        if ($open && ! empty($open->state['kept']) && ! preg_match('/^(ยกเลิก|cancel)\b/iu', trim($data['message']))) {
            $text = trim($data['message']);
            $more = ChatIntake::parse($text, $open->files ?? []);
            if (! empty($more['auto'])) {
                unset($more['action'], $more['auto']);
            }
            $recentLook = AiRequest::where('user_id', $user->id)->where('created_at', '>=', now()->subMinutes(20))->latest('id')->first();
            $recentLook = $recentLook && (int) ($recentLook->data['look']['intake'] ?? 0) === $open->id;
            $work = (bool) preg_match('/สร้าง|อัปเดต|อัพเดท|อัพเดต|อัปเดท|แนบ|เพิ่ม|บันทึก|แก้|ใส่|เติม|create|update|attach|add|save/iu', $text);
            if (empty($more['action']) && ! $work && (ChatIntake::refersToFiles($text) || ($recentLook && ChatIntake::purpose($text) === 'look'))) {
                $more['action'] = 'look';                                   // ถามเรื่องไฟล์ที่ส่งไว้ → ให้ AI ดูไฟล์แล้วตอบ
            }
            if (empty($more['action'])) {
                if (! $work) {
                    $open = null;                                           // ไม่เกี่ยวกับไฟล์ → คำถามทั่วไป
                }
                // สั่งงานแต่ยังไม่ครบ → ไปทางถามกลับเหมือนงานไฟล์ปกติ (ด้านล่าง)
            } else {
                $st = array_diff_key($open->state ?? [], ['action' => 1, 'ai_question' => 1]);
                $open->state = array_merge($st, $more, $more['action'] === 'look' ? ['look_q' => $text] : []);
                $open->command = $more['action'] === 'look' ? ($open->command ?? '') : trim(($open->command ?? '')."\n".$text);

                return response()->json(['item' => $this->step($open, $user, $text)->toClient(), 'online' => self::online()]);
            }
        }
        if ($open) {
            $text = trim($data['message']);
            if (preg_match('/^(ยกเลิก|cancel)\b/iu', $text)) {
                $open->update(['status' => 'cancelled']);
                Storage::disk(AiChatIntake::DISK)->deleteDirectory($open->dir());
                $r = AiRequest::create(['user_id' => $user->id, 'message' => $text, 'status' => 'done', 'reply' => __('Cancelled. Nothing was sent.'), 'data' => ['intake' => ['id' => $open->id, 'status' => 'cancelled']]]);

                return response()->json(['item' => $r->toClient(), 'online' => self::online()]);
            }
            $st = $open->state ?? [];
            $pending = ChatIntake::next($open, $user)['key'] ?? null;
            if ($pending === 'set_id') {                                    // พิมพ์ "#12" / "ชุด 12" แทนกดปุ่ม
                $id = BatchEdit::ref($text)['id'] ?? null;
                if ($id && in_array($id, array_map('intval', $st['set_choices'] ?? []), true)) {
                    $open->state = $st + ['set_id' => $id];

                    return response()->json(['item' => $this->step($open, $user, $text)->toClient(), 'online' => self::online()]);
                }
            }
            if ($pending === 'start_date' && ($d = BatchEdit::date($text))) {   // พิมพ์วันเริ่มงาน เช่น "15" หรือ "15/12"
                $open->state = $st + ['start_date' => $d];

                return response()->json(['item' => $this->step($open, $user, $text)->toClient(), 'online' => self::online()]);
            }
            $more = ($st['action'] ?? '') === 'batch_edit' ? [] : ChatIntake::parse($text, $open->files);
            if (! empty($more['auto'])) {
                unset($more['action'], $more['auto']);                      // ค่าเดา "ตรวจก่อน" ไม่ทับสิ่งที่ผู้ใช้สั่งไว้แล้ว
            }
            // กำลังถามว่า "จะให้ทำอะไร" แล้วผู้ใช้พิมพ์ตอบแบบที่กฎจับคำไม่เข้าใจ → ให้สมอง AI ตีความ
            if ($pending === 'action' && empty($more['action'])) {
                $open->command = trim(($open->command ?? '')."\n".$text);
                $open->state = array_merge($open->state ?? [], $more);
                $open->save();
                if ($q = \App\Services\AiAssistant\ChatIntent::queue($open, $user, $text, $text)) {
                    return response()->json(['item' => $q->toClient(), 'online' => self::online()]);
                }
            }
            if ($more) {
                $open->state = array_merge($open->state ?? [], $more);
                $open->command = trim(($open->command ?? '')."\n".$text);

                return response()->json(['item' => $this->step($open, $user, $text)->toClient(), 'online' => self::online()]);
            }
        }
        // สอน AI ผ่านแชท: "จดไว้ว่า …" / "จำไว้ว่า …" → สมุดความรู้ (หน้า "AI อยากถาม")
        if (DocsHub::canUpdate($user) && preg_match('/^\s*(?:ai\s*)?(?:ช่วย)?(?:จดไว้ว่า|จำไว้ว่า|จดจำไว้ว่า|จดไว้นะว่า|จำไว้นะว่า|remember that)\s*[:：]?\s*(.{5,})$/isu', trim($data['message']), $m)) {
            $k = AiKnowledge::create(['rule' => trim($m[1]), 'source' => 'chat', 'created_by' => $user->id]);
            ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: จดความรู้จากแชท — '.Str::limit($k->rule, 120), null, null, ['ai_knowledge_id' => $k->id]);
            $r = AiRequest::create(['user_id' => $user->id, 'message' => trim($data['message']), 'status' => 'done',
                'reply' => __('Noted. I added this to the AI knowledge book and will use it from now on. You can edit or turn it off on the "The AI wants to ask" page.'), 'finished_at' => now()]);

            return response()->json(['item' => $r->toClient(), 'online' => self::online()]);
        }
        // มติลงทะเบียน / มติต่ออายุ: ใส่วันนัด หรือ ติ๊กขั้น (ต้องมีคำว่า "มติ") → ใบเสนอแก้ไข
        if (DocsHub::canUpdate($user) && ($rs = ResolutionEdit::parse(trim($data['message'])))) {
            $in = AiChatIntake::create(['user_id' => $user->id, 'command' => trim($data['message']), 'files' => [], 'status' => 'asking',
                'state' => ['action' => 'batch_edit', 'mode' => 'resolution', 'cmd' => $rs, 'fields' => [], 'set_id' => 'all']]);
            ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สั่งงานมติผ่านแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit(trim($data['message']), 300)]);

            return response()->json(['item' => $this->step($in, $user, trim($data['message']))->toClient(), 'online' => self::online()]);
        }
        // ติ๊กขั้นงานใน Workflow เช่น "ติ๊กขั้น 1 ให้ AUNG, MYA นายจ้าง BBB" → ใบเสนอแก้ไข (ติ๊กอย่างเดียว ไม่ปิดงาน)
        if (DocsHub::canUpdate($user) && ($tk = WorkflowEdit::parseStep(trim($data['message'])))) {
            $in = AiChatIntake::create(['user_id' => $user->id, 'command' => trim($data['message']), 'files' => [], 'status' => 'asking',
                'state' => ['action' => 'batch_edit', 'mode' => 'tick', 'cmd' => $tk, 'fields' => [], 'set_id' => 'all']]);
            ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สั่งติ๊กขั้นงาน Workflow ผ่านแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit(trim($data['message']), 300)]);

            return response()->json(['item' => $this->step($in, $user, trim($data['message']))->toClient(), 'online' => self::online()]);
        }
        // ใส่วันนัดในการ์ด Workflow เช่น "ใส่วันนัด 15/12 09:00 ให้ Workflow เปลี่ยนนายจ้าง นายจ้าง BBB ที่ยังไม่มีนัด" → ใบเสนอแก้ไข
        if (DocsHub::canUpdate($user) && ($ap = WorkflowEdit::parse(trim($data['message'])))) {
            $in = AiChatIntake::create(['user_id' => $user->id, 'command' => trim($data['message']), 'files' => [], 'status' => 'asking',
                'state' => ['action' => 'batch_edit', 'mode' => 'appointment', 'cmd' => $ap, 'fields' => [], 'set_id' => 'all']]);
            ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สั่งใส่วันนัด Workflow ผ่านแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit(trim($data['message']), 300)]);

            return response()->json(['item' => $this->step($in, $user, trim($data['message']))->toClient(), 'online' => self::online()]);
        }
        // สั่งแก้ข้อมูลเป็นชุด เช่น "ชุดเปลี่ยนนายจ้าง 5 คนเมื่อ 3 วันก่อน เริ่มงานวันที่ 15 อัปเดตให้ด้วย" → ใบเสนอแก้ไขให้คนอนุมัติ
        if (DocsHub::canUpdate($user) && DocsHub::canCreate($user) && ($cmd = BatchEdit::parse(trim($data['message'])))) {
            return response()->json(['item' => $this->batch($user, trim($data['message']), $cmd)->toClient(), 'online' => self::online()]);
        }
        $r = AiRequest::create(['user_id' => $user->id, 'message' => trim($data['message']), 'status' => 'queued']);

        return response()->json(['item' => $r->toClient(), 'online' => self::online()]);
    }

    /** หาชุดที่สั่ง → ตรงชุดเดียวทำใบเสนอเลย ไม่งั้นถามว่าชุดไหน */
    private function batch($user, string $text, array $cmd): AiRequest
    {
        // ค้นจากเงื่อนไข (เช่น ใบอนุญาตหมดอายุวันที่ …) หรือ ล้างวันที่ พ.ศ. → ไม่ต้องเลือกชุด
        if (! empty($cmd['convert_be']) || ! empty($cmd['query'])) {
            $st = ['action' => 'batch_edit', 'mode' => ! empty($cmd['convert_be']) ? 'convert_be' : 'query', 'fields' => $cmd['fields'], 'query' => $cmd['query'] ?? null, 'set_id' => 'all'];
            $in = AiChatIntake::create(['user_id' => $user->id, 'command' => $text, 'files' => [], 'status' => 'asking', 'state' => $st]);
            ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สั่งแก้ข้อมูลตามเงื่อนไขผ่านแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit($text, 300)]);

            return $this->step($in, $user, $text);
        }
        $sets = BatchEdit::candidates($user, $cmd['ref']);
        $exact = $sets->isNotEmpty() && $cmd['ref'] !== [];
        if (! $exact) {
            $sets = DocsHub::docJobs($user)->filter(fn ($j) => ! empty($j->created_employees))->take(6)->values();
        }
        if ($sets->isEmpty()) {
            return AiRequest::create(['user_id' => $user->id, 'message' => $text, 'status' => 'done',
                'reply' => __('I can update a set of employees created through the AI document hub, but there is no such set yet.')]);
        }
        $st = ['action' => 'batch_edit', 'fields' => $cmd['fields'], 'ref' => $cmd['ref'], 'set_exact' => $exact, 'set_choices' => $sets->pluck('id')->take(6)->all()];
        if ($exact && $sets->count() === 1) {
            $st['set_id'] = $sets->first()->id;
        }
        $in = AiChatIntake::create(['user_id' => $user->id, 'command' => $text, 'files' => [], 'status' => 'asking', 'state' => $st]);
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สั่งแก้ข้อมูลเป็นชุดผ่านแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit($text, 300)]);

        return $this->step($in, $user, $text);
    }

    /**
     * แชทรับไฟล์ (2026-12-09): ไฟล์/รูป/ZIP + คำสั่ง → อ่านคำสั่ง → ถามกลับถ้าไม่ครบ → ส่งงานเข้าฮับเอกสาร
     * คำตอบสร้างทันทีที่เซิร์ฟเวอร์ (ไม่เข้าคิวเครื่อง AI) · การบันทึกจริงยังต้องมีคนอนุมัติในฮับ
     */
    public function intake(Request $request): JsonResponse
    {
        $request->validate([
            'message' => 'nullable|string|max:2000',
            'files' => 'required|array|min:1|max:30',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png,xlsx,xls,csv,zip|max:81920',
        ]);
        $u = $request->user();
        // 2026-12-17: ส่งไฟล์มาให้ดู/ถาม/เก็บไว้ ได้ทุกคนที่ใช้ผู้ช่วย AI — งานสร้าง/อัปเดต ยังขึ้นกับสิทธิ์เหมือนเดิม (actionChoices)
        self::expireKept($u->id);
        $text = trim((string) $request->input('message', ''));
        $in = AiChatIntake::create(['user_id' => $u->id, 'command' => $text, 'files' => [], 'status' => 'asking']);
        try {
            $files = ChatIntake::store($in, $request->file('files'));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            Storage::disk(AiChatIntake::DISK)->deleteDirectory($in->dir());
            $in->delete();

            return response()->json(['message' => $e->getMessage()], 422);
        }
        $in->update(['files' => $files, 'state' => ChatIntake::parse($text, $files)]);
        ActivityLogHelper::logAction('upload', 'ผู้ช่วย AI: ส่งไฟล์ '.count($files).' ไฟล์ในแชท', null, null, ['ai_chat_intake_id' => $in->id, 'command' => Str::limit($text, 300)]);
        $label = ($text !== '' ? $text."\n" : '').'📎 '.__(':n file(s)', ['n' => count($files)]).': '.Str::limit(collect($files)->pluck('name')->implode(', '), 200);
        // กฎจับคำไม่แน่ใจ (ค่าเดา) แต่ผู้ใช้พิมพ์อะไรมา → ให้สมอง AI ช่วยตีความก่อน (เครื่อง AI ปิด = ใช้ค่าเดาเดิม)
        if (! empty($in->state['auto']) && ($q = \App\Services\AiAssistant\ChatIntent::queue($in, $u, $text, $label))) {
            return response()->json(['item' => $q->toClient(), 'online' => self::online()]);
        }

        return response()->json(['item' => $this->step($in, $u, $label)->toClient(), 'online' => self::online()]);
    }

    public function intakeAnswer(Request $request, AiChatIntake $intake): JsonResponse
    {
        $u = $request->user();
        abort_unless($intake->user_id === $u->id, 404);
        if ($intake->status !== 'asking') {
            return response()->json(['message' => __('This request has already been handled.')], 409);
        }
        $data = $request->validate(['key' => 'required|string|max:30', 'value' => 'nullable', 'label' => 'nullable|string|max:300']);
        if ($data['key'] === 'cancel') {
            $intake->update(['status' => 'cancelled']);
            Storage::disk(AiChatIntake::DISK)->deleteDirectory($intake->dir());
            $r = AiRequest::create(['user_id' => $u->id, 'message' => __('Cancel'), 'status' => 'done', 'reply' => __('Cancelled. Nothing was sent.'), 'data' => ['intake' => ['id' => $intake->id, 'status' => 'cancelled']]]);

            return response()->json(['item' => $r->toClient(), 'online' => self::online()]);
        }
        ChatIntake::answer($intake, $data['key'], $data['value'], $u);
        $intake->save();

        return response()->json(['item' => $this->step($intake, $u, (string) ($data['label'] ?? $data['value']))->toClient(), 'online' => self::online()]);
    }

    /** ถามข้อถัดไป หรือส่งงานเข้าฮับ → บันทึกเป็นข้อความในแชท */
    /** @param  AiRequest|null  $into  ข้อความเดิมที่จะเติมคำตอบลงไป (ตอนสมอง AI ตีความคำสั่งเสร็จ) แทนการสร้างข้อความใหม่ */
    public function step(AiChatIntake $in, $u, string $message, ?AiRequest $into = null): AiRequest
    {
        $q = ChatIntake::next($in, $u);
        $in->save();
        if ($q) {
            if (empty($q['choices']) && empty($q['select'])) {
                $in->update(['status' => 'cancelled']);

                return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'done',
                    'reply' => __('Your account cannot do this with these files.'), 'data' => ['intake' => ['id' => $in->id, 'status' => 'cancelled']]]);
            }
            $known = ! empty($in->state['action']) ? __('So far I understand:')."\n".ChatIntake::summary($in)."\n\n" : '';

            return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'done',
                'reply' => $known.$q['question'], 'data' => ['intake' => ['id' => $in->id, 'status' => 'asking', 'ask' => $q]]]);
        }
        if (in_array($in->state['action'] ?? '', ['look', 'keep'], true)) {
            return $this->lookOrKeep($in, $u, $message, $into);
        }
        try {
            $jobs = ChatIntake::dispatch($in, $u);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $in->update(['status' => 'cancelled']);

            return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'done', 'reply' => $e->getMessage() ?: __('Something went wrong, please try again.'),
                'data' => ['intake' => ['id' => $in->id, 'status' => 'cancelled']]]);
        }
        $in->update(['status' => 'sent', 'result' => ['jobs' => $jobs]]);
        Storage::disk(AiChatIntake::DISK)->deleteDirectory($in->dir());
        DocsHub::forget();
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: ส่งงานจากแชทเข้าฮับเอกสาร', null, null, ['ai_chat_intake_id' => $in->id, 'jobs' => $jobs]);
        $wait = match ($in->state['action'] ?? '') {
            'update_excel' => __('Open it to check the columns, then choose what to fill.'),
            'batch_edit' => __('Nothing is saved yet. Open it to check before and after for each person, then save.'),
            default => __('The AI computer is reading the documents now. When it is done, open it to check and approve.'),
        };
        $note = '';
        // ตรวจ / อัปเดตคนเดิมจากเอกสาร: ไม่ต้องให้ผู้ใช้กดเปิดเอง — แชทรออ่านเสร็จแล้วตอบผลให้ (ChatFollowup)
        $act = $in->state['action'] ?? '';
        if (in_array($act, ['check_exists', 'update_people'], true) && ($j = collect($jobs)->firstWhere('type', 'update'))) {
            return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => \App\Services\AiAssistant\ChatFollowup::STATUS,
                'data' => ['intake' => ['id' => $in->id, 'status' => 'sent', 'links' => $jobs], 'follow' => ['job' => $j['id'], 'mode' => $act === 'check_exists' ? 'check' : 'update']]]);
        }

        return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'done',
            'reply' => __('Sent to the AI document hub:')."\n".ChatIntake::summary($in)."\n\n".$wait.$note,
            'data' => ['intake' => ['id' => $in->id, 'status' => 'sent', 'links' => $jobs]]]);
    }

    /** ไฟล์ที่ส่งไว้ (ให้ดู / เก็บไว้) อยู่ได้นานเท่านี้ ก่อนลบทิ้ง */
    public const KEEP_HOURS = 3;

    /**
     * ส่งไฟล์มาให้ดู หรือเก็บไว้ใช้ต่อ (2026-12-17) — ไม่ส่งเข้าฮับเอกสาร ไม่บันทึกอะไร
     *  look: ให้เครื่อง AI ดูไฟล์ (รูป/PDF/Excel) แล้วตอบคำถาม · keep: รับไว้เฉยๆ รอคำสั่งถัดไป
     * ไฟล์ยังเก็บไว้ (KEEP_HOURS) — พิมพ์ต่อได้ เช่น "รูปนี้ผิดตรงไหน" หรือ "งั้นสร้างลูกจ้างจากไฟล์นี้เลย"
     */
    private function lookOrKeep(AiChatIntake $in, $u, string $message, ?AiRequest $into): AiRequest
    {
        $st = $in->state ?? [];
        $act = $st['action'];
        $question = trim((string) ($st['look_q'] ?? $in->command ?? ''));
        unset($st['action'], $st['auto'], $st['look_q'], $st['ai_question']);
        $st['kept'] = true;
        $in->state = $st;
        $in->status = 'asking';
        $in->save();
        $names = Str::limit(collect($in->files)->pluck('name')->implode(', '), 200);
        ActivityLogHelper::logAction('view', 'ผู้ช่วย AI: '.($act === 'look' ? 'ให้ AI ดูไฟล์ในแชท' : 'ส่งไฟล์ไว้ในแชท (ยังไม่สั่งงาน)'), null, null, ['ai_chat_intake_id' => $in->id]);
        if ($act === 'look') {
            return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'queued',
                'data' => ['intake' => ['id' => $in->id, 'status' => 'looking'], 'look' => ['intake' => $in->id, 'question' => Str::limit($question, 1500, '')]]]);
        }
        $choices = array_values(array_filter(ChatIntake::actionChoices($u, $in->files ?? []), fn ($c) => $c['value'] !== 'keep'));

        return $this->make($into, ['user_id' => $u->id, 'message' => $message, 'status' => 'done',
            'reply' => __('Got it — I kept :n file(s) and have not done anything with them yet: :names', ['n' => count($in->files ?? []), 'names' => $names])."\n\n"
                .__('They stay here for :h hours. Just type what you want, e.g. "what is wrong in this picture?" or "create employees from the files I sent".', ['h' => self::KEEP_HOURS]),
            'data' => ['intake' => ['id' => $in->id, 'status' => 'asking', 'ask' => ['key' => 'action', 'question' => '', 'choices' => $choices]]]]);
    }

    /** ไฟล์ที่ส่งไว้เกินเวลา → ลบทิ้ง */
    public static function expireKept(int $userId): void
    {
        AiChatIntake::where('user_id', $userId)->where('status', 'asking')->where('updated_at', '<', now()->subHours(self::KEEP_HOURS))->limit(20)->get()
            ->each(function ($in) {
                Storage::disk(AiChatIntake::DISK)->deleteDirectory($in->dir());
                $in->update(['status' => 'expired']);
            });
    }

    private function make(?AiRequest $into, array $a): AiRequest
    {
        if (! $into) {
            return AiRequest::create($a);
        }
        unset($a['user_id'], $a['message']);
        $into->update($a + ['reply' => null, 'error' => null, 'finished_at' => ($a['status'] ?? '') === 'done' ? now() : null]);

        return $into;
    }

    public function show(Request $request, AiRequest $aiRequest): JsonResponse
    {
        abort_unless($aiRequest->user_id === $request->user()->id, 404);
        \App\Services\AiAssistant\ChatFollowup::resolve(\App\Services\AiAssistant\ChatIntent::resolve($aiRequest));

        return response()->json(['item' => $aiRequest->toClient(), 'online' => self::online()]);
    }

    /**
     * รหัสลูกจ้างตามตัวกรองที่ AI นับไว้ — ให้หน้าต่างเดิมของโปรแกรม (ส่งออกขั้นสูง / ดาวน์โหลดเอกสาร)
     * ทำงานต่อ · คิดตามสิทธิ์ของคนที่กด ณ ตอนกด
     */
    public function ids(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $request->user();
        abort_unless($aiRequest->user_id === $user->id && $user->can('view-employees'), 403);
        $f = $aiRequest->data['query']['filters'] ?? null;
        abort_unless(is_array($f), 404);
        $f = EmployeeQuery::normalize($f);
        $ids = EmployeeQuery::build($f)->limit(EmployeeQuery::MAX_ROWS)->pluck('employees.id')->map(fn ($id) => (int) $id)->values();

        return response()->json(['ids' => $ids, 'description' => EmployeeQuery::describe($f), 'capped' => $ids->count() >= EmployeeQuery::MAX_ROWS]);
    }

    public function clear(Request $request): JsonResponse
    {
        AiRequest::where('user_id', $request->user()->id)->whereNotIn('status', ['queued', 'working'])->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * ดาวน์โหลด Excel ตามตัวกรองที่ AI สรุปไว้ — พนักงานต้องกดเอง (AI ไม่ดาวน์โหลดเอง)
     * ตัวกรองถูกตรวจซ้ำที่นี่ และคิดตามสิทธิ์ของคนที่กด
     */
    public function export(Request $request, AiRequest $aiRequest)
    {
        $user = $request->user();
        abort_unless($aiRequest->user_id === $user->id && $user->can('view-employees'), 403);
        $exp = $aiRequest->data['export'] ?? null;
        abort_unless(is_array($exp) && isset($exp['filters']), 404);

        $f = EmployeeQuery::normalize($exp['filters']);
        $doc = $f['doc'] ?? null;
        $rows = EmployeeQuery::build($f)->limit(EmployeeQuery::MAX_ROWS)->get();
        $title = EmployeeQuery::describe($f);
        $stamp = now()->format('Ymd_His');
        $dir = storage_path('app/tmp/ai-export-'.Str::random(10));
        File::ensureDirectoryExists($dir);

        ActivityLogHelper::logAction('export', 'ผู้ช่วย AI: ดาวน์โหลดรายชื่อลูกจ้าง ('.$title.') '.$rows->count().' คน', null, null, ['ai_request_id' => $aiRequest->id, 'filters' => $f]);

        if (($exp['split'] ?? null) === 'employer') {
            $zipPath = $dir.'/AI_'.$stamp.'.zip';
            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            foreach ($rows->groupBy('employer_id') as $group) {
                $name = $group->first()->employer?->employerNameTh ?: $group->first()->employer?->employerNameEn ?: 'ไม่มีนายจ้าง';
                $file = $dir.'/'.self::safeName($name).'.xlsx';
                self::writeXlsx($file, $title.' — '.$name, $group, $doc);
                $zip->addFile($file, basename($file));
            }
            $zip->close();

            return response()->download($zipPath, \App\Support\DownloadFileName::spaced('AI_'.self::safeName($title).'_'.$stamp.'.zip'))->deleteFileAfterSend();
        }

        $file = $dir.'/AI_'.$stamp.'.xlsx';
        self::writeXlsx($file, $title, $rows, $doc);

        return response()->download($file, \App\Support\DownloadFileName::spaced('AI_'.self::safeName($title).'_'.$stamp.'.xlsx'))->deleteFileAfterSend();
    }

    public static function online(): bool
    {
        // ตัวตอบแชทเท่านั้น (ตัวอ่านเอกสารทำงานอยู่ไม่ได้แปลว่าแชทตอบได้)
        $seen = Cache::get(AiHubController::SEEN_CHAT_KEY);
        if ($seen && (now()->timestamp - (int) $seen) < 30) {
            return true;
        }

        // 2026-12-17: ตัวตอบแชทกำลังคิดคำถามยาว/รอการ์ดจอ (ไม่ได้มาถามงานใหม่เกิน 30 วินาที) ≠ ออฟไลน์
        // ยังมีคำถามที่เครื่อง AI รับไปไม่เกิน 5 นาที → ยังออนไลน์ (กำลังทำงาน)
        return \App\Models\AiRequest::where('status', 'working')->where('claimed_at', '>', now()->subMinutes(5))->exists();
    }

    private static function writeXlsx(string $path, string $title, $rows, ?string $doc): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Employees');
        $head = ['ลำดับ', 'ชื่อ (อังกฤษ)', 'ชื่อ (ไทย)', 'นายจ้าง', 'สัญชาติ', 'เลขพาสปอร์ต', 'สถานะ'];
        if ($doc) {
            $head[] = 'วันหมดอายุ'.EmployeeQuery::DOCS[$doc][1];
            $head[] = 'เหลือ (วัน)';
        }
        $sheet->setCellValue('A1', $title.' ('.now()->format('d/m/Y H:i').')');
        $sheet->fromArray($head, null, 'A2');
        $line = 3;
        foreach ($rows->values() as $i => $e) {
            /** @var Employee $e */
            $r = EmployeeQuery::row($e, $doc);
            $vals = [$i + 1, $r['name'], $r['name_th'], $r['employer'], $r['nationality'], $r['passport'], $r['status']];
            if ($doc) {
                $vals[] = $r['expiry'];
                $vals[] = $r['days_left'];
            }
            // เขียนเป็นข้อความทั้งหมด (เลขพาสปอร์ตขึ้นต้นด้วย 0 ต้องไม่หาย)
            foreach ($vals as $c => $v) {
                $sheet->setCellValueExplicit([$c + 1, $line], (string) ($v ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            $line++;
        }
        $sheet->getStyle('A2:'.$sheet->getHighestColumn().'2')->getFont()->setBold(true);
        foreach (range(1, count($head)) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        (new Xlsx($book))->save($path);
    }

    private static function safeName(string $s): string
    {
        $s = preg_replace('/[\\\\\/:*?"<>|\s]+/u', '_', $s);

        return Str::limit(trim($s, '_.') ?: 'export', 60, '');
    }
}
