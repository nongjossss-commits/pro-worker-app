<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\AiKnowledge;
use App\Models\AiQuestion;
use App\Services\AiAssistant\AiObserver;
use Illuminate\Http\Request;

/**
 * หน้า "AI อยากถาม" (Jarvis ระยะ 3–4, 2026-12-10)
 * คำถามที่ AI สงสัยจากการสังเกตการใช้งาน · สมุดความรู้ที่ทีมยืนยัน · สรุปรายสัปดาห์
 */
class AiLearningController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['open', 'done', 'knowledge', 'week', 'accuracy', 'changes', 'morning'], true) ? $request->query('tab') : 'open';

        return view('ai-learning.index', [
            'tab' => $tab,
            'open' => AiQuestion::where('status', 'open')->orderByDesc('seen_count')->latest('id')->get(),
            'done' => $tab === 'done' ? AiQuestion::with('answerer:id,name')->where('status', '!=', 'open')->latest('updated_at')->limit(100)->get() : collect(),
            'knowledge' => $tab === 'knowledge' ? AiKnowledge::with('creator:id,name')->latest('id')->get() : collect(),
            'week' => $tab === 'week' ? AiObserver::weekly() : null,
            'morning' => \App\Services\AiAssistant\AiMorningReport::latest(),
            'accuracy' => $tab === 'accuracy' ? \App\Services\AiAssistant\AiAccuracy::report() : null,
            'changes' => $tab === 'changes' ? \App\Services\AiAssistant\AiAccuracy::changes() : collect(),
            'counts' => ['open' => AiQuestion::where('status', 'open')->count(), 'knowledge' => AiKnowledge::where('active', true)->count()],
        ]);
    }

    /** ให้ AI ทบทวนประวัติการใช้งานตอนนี้ (ปกติทำเองทุกคืน) */
    public function run()
    {
        $r = AiObserver::run();
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: ทบทวนการใช้งาน (ตั้งคำถามใหม่ '.$r['questions'].' ข้อ)', null, null, $r);

        return back()->with('success', __('The AI reviewed :n history entries and asked :q new questions.', ['n' => $r['logs'], 'q' => $r['questions']]));
    }

    /** ตรวจรายงานตอนเช้าตอนนี้เลย (ปกติทำเองทุกเช้า 06:20) */
    public function morning()
    {
        $r = \App\Services\AiAssistant\AiMorningReport::build(auth()->user());
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: ตรวจรายงานตอนเช้า ('.count($r['items']).' เรื่อง)', null, null, ['items' => count($r['items'])]);

        return redirect()->route('ai-learning.index', ['tab' => 'morning'])->with('success', __('The AI checked again: :n things to look at.', ['n' => count($r['items'])]));
    }

    public function answer(Request $request, AiQuestion $question)
    {
        $data = $request->validate(['answer' => 'required|string|max:5000', 'remember' => 'nullable|boolean']);
        $question->update(['status' => 'answered', 'answer' => trim($data['answer']), 'answered_by' => auth()->id(), 'answered_at' => now()]);
        if ($request->boolean('remember')) {
            AiKnowledge::create(['topic' => $question->title, 'rule' => trim($data['answer']), 'source' => 'answer', 'ai_question_id' => $question->id, 'created_by' => auth()->id()]);
        }
        ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: ตอบคำถามของ AI — '.$question->title, null, null, ['ai_question_id' => $question->id, 'remember' => $request->boolean('remember')]);

        return back()->with('success', $request->boolean('remember') ? __('Answer saved and added to the AI knowledge book.') : __('Answer saved.'));
    }

    public function dismiss(AiQuestion $question)
    {
        $question->update(['status' => 'dismissed', 'answered_by' => auth()->id(), 'answered_at' => now()]);

        return back()->with('success', __('The AI will not ask about this again.'));
    }

    public function reopen(AiQuestion $question)
    {
        $question->update(['status' => 'open']);

        return back();
    }

    public function storeKnowledge(Request $request)
    {
        $data = $request->validate(['topic' => 'nullable|string|max:120', 'rule' => 'required|string|max:5000']);
        AiKnowledge::create($data + ['source' => 'team', 'created_by' => auth()->id()]);
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: เพิ่มความรู้ — '.mb_substr($data['rule'], 0, 120), null, null, []);

        return back()->with('success', __('Added to the AI knowledge book.'));
    }

    public function toggleKnowledge(AiKnowledge $knowledge)
    {
        $knowledge->update(['active' => ! $knowledge->active]);
        ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: '.($knowledge->active ? 'เปิดใช้' : 'ปิดใช้').'ความรู้ #'.$knowledge->id, null, null, []);

        return back();
    }

    public function destroyKnowledge(AiKnowledge $knowledge)
    {
        ActivityLogHelper::logAction('delete', 'ผู้ช่วย AI: ลบความรู้ — '.mb_substr($knowledge->rule, 0, 120), null, null, ['ai_knowledge_id' => $knowledge->id]);
        $knowledge->delete();

        return back()->with('success', __('Deleted.'));
    }
}
