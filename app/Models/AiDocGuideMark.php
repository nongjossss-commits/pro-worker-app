<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** กรอบไฮไลต์บนหน้าตัวอย่าง: ตรงนี้คือช่องอะไร + คำอธิบายจากคน · ตำแหน่งเป็นสัดส่วนของหน้า (0–1) */
class AiDocGuideMark extends Model
{
    protected $fillable = ['ai_doc_guide_page_id', 'field', 'label', 'x', 'y', 'w', 'h', 'sort'];

    protected $casts = ['x' => 'float', 'y' => 'float', 'w' => 'float', 'h' => 'float'];

    public function page()
    {
        return $this->belongsTo(AiDocGuidePage::class, 'ai_doc_guide_page_id');
    }
}
