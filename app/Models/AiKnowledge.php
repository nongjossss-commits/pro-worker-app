<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** สมุดความรู้ที่คนยืนยันแล้ว — AI ตอบคำถามอ่านทุกครั้ง */
class AiKnowledge extends Model
{
    protected $table = 'ai_knowledge';

    protected $fillable = ['topic', 'rule', 'source', 'ai_question_id', 'created_by', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function question()
    {
        return $this->belongsTo(AiQuestion::class, 'ai_question_id');
    }

    /** หัวข้อของ "ชื่อเรียกนายจ้าง" ที่ผู้ใช้สอนจากการเลือกในแชท (2026-12-17) */
    public const ALIAS_TOPIC = 'ชื่อเรียกนายจ้าง';

    /**
     * บรรทัดความรู้สำหรับใส่ในคำสั่งของ AI — ใช้ร่วมกันทุกคนทุกแชท
     * 2026-12-17: ความรู้มากขึ้นเรื่อยๆ จะส่งแค่ 40 ข้อล่าสุดไม่พอ → เลือกข้อที่ "เกี่ยวกับคำถามนี้" ก่อน แล้วเติมข้อใหม่ล่าสุด
     */
    public static function forPrompt(int $limit = 40, ?string $question = null): array
    {
        $rows = static::where('active', true)->where(fn ($w) => $w->whereNull('topic')->orWhere('topic', '!=', self::ALIAS_TOPIC))
            ->latest('id')->limit(2000)->get(['id', 'topic', 'rule']);
        if ($question !== null && trim($question) !== '' && $rows->count() > $limit) {
            $q = self::grams($question);
            $scored = $rows->map(fn ($k) => [$k, $q ? count(array_intersect_key($q, self::grams($k->topic.' '.$k->rule))) / max(4, count($q)) : 0]);
            $rel = $scored->filter(fn ($x) => $x[1] >= 0.15)->sortByDesc(fn ($x) => $x[1])->take((int) ceil($limit * 0.6))->map(fn ($x) => $x[0]);
            $rows = $rel->concat($rows)->unique('id')->take($limit);
        } else {
            $rows = $rows->take($limit);
        }

        return $rows->map(fn ($k) => ($k->topic ? $k->topic.': ' : '').\Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $k->rule), 300))->values()->all();
    }

    /** ชิ้นตัวอักษร 2 ตัวติดกัน (ใช้ได้ทั้งไทยที่ไม่เว้นวรรคและอังกฤษ) */
    private static function grams(?string $s): array
    {
        $s = preg_replace('/[\s\p{P}\p{S}]+/u', '', mb_strtolower((string) $s));
        $c = mb_str_split($s);
        $g = [];
        for ($i = 0; $i < count($c) - 1; $i++) {
            $g[$c[$i].$c[$i + 1]] = true;
        }

        return $g;
    }

    /** ชื่อเรียกนายจ้างที่สอนไว้ → [ชื่อที่พิมพ์ (ปกติแล้ว) => employer_id] */
    public static function aliases(): array
    {
        $out = [];
        foreach (static::where('active', true)->where('topic', self::ALIAS_TOPIC)->pluck('rule') as $rule) {
            if (preg_match('/^"(.+?)"\s*=.*\(#(\d+)\)\s*$/u', $rule, $m)) {
                $out[\App\Services\AiAssistant\NameMatch::norm($m[1])] = (int) $m[2];
            }
        }

        return $out;
    }
}
