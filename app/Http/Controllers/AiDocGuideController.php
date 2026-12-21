<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\AiDocGuide;
use App\Models\AiDocGuideMark;
use App\Models\AiDocGuidePage;
use App\Models\WorkPermitType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * สมุดคู่มือเอกสารของ AI (2026-12-21 เจ้าของ) — ขั้น 1: หน้าสอน
 *
 * คนสอน AI ทีละแบบเอกสาร: ชื่อ หมวด ช่วงที่ใช้ได้ รอยต่อ หมายเหตุ ประเภทใบอนุญาตทำงาน
 * + หน้าตัวอย่าง (PDF หลายหน้าแปลงเป็นรูปในเบราว์เซอร์ด้วย pdf.js / รูป) + กรอบไฮไลต์ "ตรงนี้คือช่องอะไร" พร้อมคำอธิบาย
 * สิทธิ์: ใช้ผู้ช่วย AI + แก้ข้อมูลลูกจ้างได้ (เหมือนสมุดความรู้ — route middleware)
 * ขั้น 2 (ยังไม่ทำ): เครื่อง AI อ่านเอกสารจริงตามคู่มือนี้
 */
class AiDocGuideController extends Controller
{
    public function index(Request $request)
    {
        $cat = (string) $request->query('category', '');
        $guides = AiDocGuide::query()->withCount(['pages', 'marks'])->with('updater:id,name', 'workPermitType:id,name')
            ->when($cat !== '' && isset(AiDocGuide::categories()[$cat]), fn ($q) => $q->where('category', $cat))
            ->orderBy('category')->orderByDesc('valid_from')->orderBy('name')->get();

        return view('ai-guides.index', ['guides' => $guides, 'cat' => $cat, 'categories' => AiDocGuide::categories(),
            'counts' => AiDocGuide::query()->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category')]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $guide = AiDocGuide::create($data + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        ActivityLogHelper::logAction('create', 'สมุดคู่มือเอกสาร AI: เพิ่มแบบเอกสาร "'.$guide->name.'"', AiDocGuide::class, $guide->id);

        return redirect()->route('ai-guides.edit', $guide)->with('success', __('Saved. Now add sample pages and draw boxes on them.'));
    }

    public function edit(AiDocGuide $guide)
    {
        $guide->load(['pages.marks', 'creator:id,name', 'updater:id,name']);

        return view('ai-guides.edit', [
            'guide' => $guide, 'categories' => AiDocGuide::categories(), 'fields' => AiDocGuide::fields(),
            'permitTypes' => WorkPermitType::query()->orderBy('name')->get(['id', 'name']),
            'pagesJson' => $guide->pages->map(fn ($p) => $this->pageJson($p))->values(),
        ]);
    }

    public function update(Request $request, AiDocGuide $guide)
    {
        $guide->update($this->validated($request) + ['updated_by' => $request->user()->id]);
        ActivityLogHelper::logAction('update', 'สมุดคู่มือเอกสาร AI: แก้ข้อมูลแบบเอกสาร "'.$guide->name.'"', AiDocGuide::class, $guide->id);

        return back()->with('success', __('Saved'));
    }

    public function destroy(Request $request, AiDocGuide $guide)
    {
        $guide->delete();                                                  // ลบแบบซอฟต์ — หน้าตัวอย่างยังอยู่ ถ้าต้องกู้คืน
        ActivityLogHelper::logAction('delete', 'สมุดคู่มือเอกสาร AI: ลบแบบเอกสาร "'.$guide->name.'"', AiDocGuide::class, $guide->id);

        return redirect()->route('ai-guides.index')->with('success', __('Deleted'));
    }

    /** หน้าตัวอย่าง 1 หน้า (รูป) — PDF แปลงเป็นรูปทีละหน้าในเบราว์เซอร์แล้วส่งมาทีละหน้า */
    public function addPage(Request $request, AiDocGuide $guide): JsonResponse
    {
        $data = $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:15360',
            'source_name' => 'nullable|string|max:255',
            'page_no' => 'nullable|integer|min:1|max:500',
        ]);
        abort_if($guide->pages()->count() >= 60, 422, __('A document type can have at most 60 sample pages.'));
        $file = $data['image'];
        [$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0];
        $path = $file->storeAs($guide->dir(), Str::random(24).'.'.strtolower($file->getClientOriginalExtension() ?: 'png'), AiDocGuide::DISK);
        $page = $guide->pages()->create([
            'path' => $path, 'source_name' => Str::limit((string) ($data['source_name'] ?? $file->getClientOriginalName()), 250, ''),
            'page_no' => (int) ($data['page_no'] ?? 1), 'width' => (int) $w, 'height' => (int) $h,
            'sort' => (int) $guide->pages()->max('sort') + 1,
        ]);
        $guide->update(['updated_by' => $request->user()->id]);

        return response()->json(['page' => $this->pageJson($page->load('marks'))]);
    }

    public function pageImage(AiDocGuide $guide, AiDocGuidePage $page)
    {
        abort_unless($page->ai_doc_guide_id === $guide->id && Storage::disk(AiDocGuide::DISK)->exists($page->path), 404);

        return Storage::disk(AiDocGuide::DISK)->response($page->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function deletePage(Request $request, AiDocGuide $guide, AiDocGuidePage $page): JsonResponse
    {
        abort_unless($page->ai_doc_guide_id === $guide->id, 404);
        Storage::disk(AiDocGuide::DISK)->delete($page->path);
        $page->delete();
        $guide->update(['updated_by' => $request->user()->id]);

        return response()->json(['ok' => true]);
    }

    /** บันทึกกรอบไฮไลต์ทั้งหน้า (แทนชุดเดิม) + ด้านของหน้า */
    public function saveMarks(Request $request, AiDocGuide $guide, AiDocGuidePage $page): JsonResponse
    {
        abort_unless($page->ai_doc_guide_id === $guide->id, 404);
        $fields = array_keys(AiDocGuide::fields());
        $data = $request->validate([
            'side' => 'nullable|in:front,back,page',
            'marks' => 'array|max:80',
            'marks.*.field' => ['nullable', 'string', \Illuminate\Validation\Rule::in($fields)],
            'marks.*.label' => 'nullable|string|max:1000',
            'marks.*.x' => 'required|numeric|min:0|max:1',
            'marks.*.y' => 'required|numeric|min:0|max:1',
            'marks.*.w' => 'required|numeric|min:0.002|max:1',
            'marks.*.h' => 'required|numeric|min:0.002|max:1',
        ]);
        DB::transaction(function () use ($page, $data) {
            $page->update(['side' => $data['side'] ?? null]);
            $page->marks()->delete();
            foreach (array_values($data['marks'] ?? []) as $i => $m) {
                $page->marks()->create([
                    'field' => $m['field'] ?? null, 'label' => isset($m['label']) ? trim($m['label']) : null,
                    'x' => min(1, max(0, (float) $m['x'])), 'y' => min(1, max(0, (float) $m['y'])),
                    'w' => min(1, (float) $m['w']), 'h' => min(1, (float) $m['h']), 'sort' => $i,
                ]);
            }
        });
        $guide->update(['updated_by' => $request->user()->id]);
        ActivityLogHelper::logAction('update', 'สมุดคู่มือเอกสาร AI: บันทึกกรอบไฮไลต์ "'.$guide->name.'" หน้า '.$page->id.' ('.count($data['marks'] ?? []).' กรอบ)', AiDocGuide::class, $guide->id);

        return response()->json(['page' => $this->pageJson($page->fresh('marks'))]);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:255',
            'category' => ['required', \Illuminate\Validation\Rule::in(array_keys(AiDocGuide::categories()))],
            'work_permit_type_id' => 'nullable|exists:work_permit_types,id',
            'valid_from' => 'nullable|date',
            'valid_until' => 'nullable|date|after_or_equal:valid_from',
            'transition_note' => 'nullable|string|max:5000',
            'notes' => 'nullable|string|max:10000',
            'active' => 'nullable|boolean',
        ]);
        $d['active'] = $request->boolean('active', true);

        return $d;
    }

    private function pageJson(AiDocGuidePage $p): array
    {
        return [
            'id' => $p->id, 'source_name' => $p->source_name, 'page_no' => $p->page_no, 'side' => $p->side,
            'width' => $p->width, 'height' => $p->height,
            'url' => route('ai-guides.page.image', [$p->ai_doc_guide_id, $p->id]),
            'marks' => $p->marks->map(fn (AiDocGuideMark $m) => ['field' => $m->field, 'label' => $m->label, 'x' => $m->x, 'y' => $m->y, 'w' => $m->w, 'h' => $m->h])->values(),
        ];
    }
}
