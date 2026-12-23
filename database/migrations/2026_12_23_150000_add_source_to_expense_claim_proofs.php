<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 2026-12-23 (เจ้าของ): ไฟล์ที่แนบเข้าข้อมูลลูกจ้างจากหน้าใบเบิก (ระหว่างอนุมัติแล้ว–ก่อนบันทึกการจ่าย)
 * ถูกคัดลอกเป็น "ใบเสร็จ" ของใบเบิกเอง — จำว่ามาจากลูกจ้างคนไหน ช่องไหน เพื่อให้เอาออก/เปลี่ยนตามกันได้
 * (ไม่มี FK: ลูกจ้างถูกลบแบบ soft delete ได้ หลักฐานของใบเบิกต้องอยู่ครบ)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claim_proofs', function (Blueprint $t) {
            $t->unsignedBigInteger('employee_id')->nullable()->after('payment_channel_id');
            $t->string('source_field', 60)->nullable()->after('employee_id');
            $t->index(['expense_claim_id', 'employee_id', 'source_field'], 'ecp_claim_emp_field');
        });
    }

    public function down(): void
    {
        Schema::table('expense_claim_proofs', function (Blueprint $t) {
            $t->dropIndex('ecp_claim_emp_field');
            $t->dropColumn(['employee_id', 'source_field']);
        });
    }
};
