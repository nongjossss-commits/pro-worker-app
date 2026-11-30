<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * "ไม่คิดค่าใช้จ่าย" — waive the charge for some employees of a job (2026-11-30).
 *
 * A waiver closes those employees' billing in one finance tab without a bill and
 * without income: the company bears it (a fix / damage it is responsible for), or
 * it is charged on another bill somewhere else. Kept apart from the bills
 * (financial_transactions) on purpose — no 0-baht bill appears on invoices, in the
 * Finance hub's bill lists or in any report; nothing an accountant sees changes.
 *
 * Made → waits for another person's approval (status pending) → approved (the
 * employees count as closed) / rejected. An approved one can be cancelled later
 * (with a reason) and the employees are back to "not billed". Every step keeps
 * who and when, and is in the Activity Log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained('production_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('production_financial_group_id')->nullable()->index();
            // company = the company bears it · elsewhere = charged on another bill
            $table->string('kind', 20);
            $table->text('reason');
            $table->string('reference')->nullable(); // e.g. the other bill: #60-38
            $table->json('files')->nullable();        // [{path, name, size}] — private disk
            $table->string('status', 20)->default('pending')->index(); // pending | approved | rejected | cancelled
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_waiver_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_waiver_id')->constrained('finance_waivers')->cascadeOnDelete();
            $table->unsignedBigInteger('production_item_id')->index();
            $table->unsignedBigInteger('employee_id')->nullable()->index();
            $table->timestamps();
            $table->unique(['finance_waiver_id', 'production_item_id']);
        });

        // Super Admin has it (AppServiceProvider); anyone else only when granted by hand
        Permission::firstOrCreate(['name' => 'waive-charges', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_waiver_items');
        Schema::dropIfExists('finance_waivers');
        Permission::where('name', 'waive-charges')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
