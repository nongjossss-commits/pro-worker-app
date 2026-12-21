<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * สมุดคู่มือเอกสารของ AI — แบบเอกสาร 1 แบบ ที่คนสอน (2026-12-21)
 * เช่น "ใบอนุญาตทำงาน มติ 24 ก.ย. 67 (หน้า)" · ช่วงที่ใช้ได้ (valid_from–valid_until) บอก AI ว่าแบบไหนเป็นมติเก่าแล้ว
 */
class AiDocGuide extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'category', 'work_permit_type_id', 'valid_from', 'valid_until', 'transition_note', 'notes', 'active', 'created_by', 'updated_by'];

    protected $casts = ['valid_from' => 'date', 'valid_until' => 'date', 'active' => 'boolean'];

    public const DISK = 'local';

    /** หมวดเอกสาร → ป้าย */
    public static function categories(): array
    {
        return [
            'passport' => __('Passport'),
            'visa' => __('Visa'),
            'work_permit' => __('Work permit'),
            'pink_card' => __('Pink card'),
            'receipt' => __('Receipt / payment slip'),
            'resolution' => __('Cabinet resolution document'),
            'other' => __('Other'),
        ];
    }

    /**
     * ช่องข้อมูลลูกจ้างที่กรอบไฮไลต์ชี้ได้ → ป้าย (ช่องหลักที่ AI กรอกในการ์ดร่าง + ช่องเพิ่มเติม)
     */
    public static function fields(): array
    {
        $main = [
            'employeeNameEn' => __('Full Name (EN)'),
            'employeeTitleEn' => __('Title'),
            'employeeGender' => __('Gender'),
            'employeeDob' => __('Date of birth'),
            'employeeNationality' => __('Nationality'),
            'employeePassport' => __('Passport No.'),
            'passportType' => __('Passport type'),
            'passportExpiryDate' => __('Passport expiry date'),
            'visaExpiryDate' => __('Visa expiry date'),
            'employeeWorkPermit' => __('Work permit No.'),
            'workPermitExpiryDate' => __('Work permit expiry date'),
            'employee_id_number' => __('13-digit ID number'),
            'pinkCardNo' => __('Pink card No.'),
        ];
        foreach (\App\Services\AiAssistant\DocDraft::EXTRA as $k => [$label]) {
            $main[$k] ??= __($label);
        }
        $main['employer'] = __('Employer name on the document');
        $main['receipt_no'] = __('Receipt No.');
        $main['request_no'] = __('Request No.');
        $main['issue_date'] = __('Document date');
        $main['other'] = __('Other (explain in the note)');

        return $main;
    }

    /** สถานะตามวันนี้: upcoming / current / expired */
    public function period(): string
    {
        $today = now()->startOfDay();
        if ($this->valid_from && $this->valid_from->gt($today)) {
            return 'upcoming';
        }

        return $this->valid_until && $this->valid_until->lt($today) ? 'expired' : 'current';
    }

    public function pages()
    {
        return $this->hasMany(AiDocGuidePage::class)->orderBy('sort')->orderBy('id');
    }

    public function marks()
    {
        return $this->hasManyThrough(AiDocGuideMark::class, AiDocGuidePage::class);
    }

    public function workPermitType()
    {
        return $this->belongsTo(WorkPermitType::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function dir(): string
    {
        return 'ai-doc-guides/'.$this->id;
    }
}
