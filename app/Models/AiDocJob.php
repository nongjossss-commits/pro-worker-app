<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** งานอ่านเอกสารหนึ่งชุด (ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร) ดู AiDocController / AiHubDocController */
class AiDocJob extends Model
{
    protected $fillable = ['user_id', 'employer_id', 'status', 'purpose', 'inputs', 'options', 'result', 'created_employees', 'approvals', 'error', 'claimed_at', 'finished_at', 'closed_at', 'closed_by'];

    protected $casts = [
        'inputs' => 'array', 'options' => 'array', 'result' => 'array', 'created_employees' => 'array', 'approvals' => 'array', 'closed_at' => 'datetime',
        'claimed_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    /** อ่านเอกสารนานกว่าตอบคำถาม (ประมาณ 5 วินาที/หน้า) */
    public const WORK_TIMEOUT_MINUTES = 30;

    public const DISK = 'local';

    public function dir(string $sub = ''): string
    {
        return 'ai-doc-jobs/'.$this->id.($sub !== '' ? '/'.$sub : '');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function employer()
    {
        return $this->belongsTo(Employer::class);
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** ฮับ: งานนี้ยังรอคนตรวจ/อนุมัติไหม (อ่านเสร็จแล้ว ยังสร้างไม่ครบ และยังไม่ปิดชุด) */
    public function isPending(): bool
    {
        return $this->status === 'done' && ! $this->closed_at && count($this->created_employees ?? []) < count($this->inputs ?? []);
    }
}
