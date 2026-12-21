<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** หน้าตัวอย่างของแบบเอกสารในสมุดคู่มือ AI (รูป 1 หน้า — PDF แปลงเป็นรูปทีละหน้าในเบราว์เซอร์) */
class AiDocGuidePage extends Model
{
    protected $fillable = ['ai_doc_guide_id', 'path', 'source_name', 'page_no', 'side', 'width', 'height', 'sort'];

    public function guide()
    {
        return $this->belongsTo(AiDocGuide::class, 'ai_doc_guide_id');
    }

    public function marks()
    {
        return $this->hasMany(AiDocGuideMark::class)->orderBy('sort')->orderBy('id');
    }
}
