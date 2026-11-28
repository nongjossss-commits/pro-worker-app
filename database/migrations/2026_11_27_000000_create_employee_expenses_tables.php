<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Work expenses per employee job card + expense claims (2026-11-27).
 *
 *  - employee_expenses: what staff record on a job card (Pre-Production,
 *    Workflow, Registration, Renewal) — "ค่าเปลี่ยนนายจ้าง 400, ค่าประกัน 590"
 *    (lines), proof-of-work images (files), and how the money is paid
 *    (payment_channel: a QR / bank account, own or shared by several people).
 *    Any number per card while the card is open. Not a claim yet.
 *  - expense_claims: accounting picks employees → their open expenses become
 *    ONE claim (pending → approved → paid; or cancelled while unpaid, which
 *    frees the expenses again). Paying posts an expense to the books.
 *    An expense on a claim is locked (expense_claim_id set).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_channels', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10)->default('qr');           // qr | bank | other
            $table->string('payee_name')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number', 60)->nullable();
            $table->text('note')->nullable();
            $table->json('files')->nullable();                    // [{path, name, mime, size}] — QR images etc.
            $table->boolean('is_shared')->default(false);         // one channel for several people
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_no', 30)->unique();
            $table->string('status', 20)->default('pending');     // pending | approved | paid | cancelled
            $table->decimal('total', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->json('snapshot')->nullable();                 // expense ids + totals at creation (kept after cancel)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->date('paid_at')->nullable();
            $table->foreignId('paid_bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('paid_slip_path')->nullable();
            $table->text('paid_note')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('employee_expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id')->index();   // no FK: the employee may go to the trash
            $table->unsignedBigInteger('employer_id')->nullable()->index();
            $table->string('menu', 20);                           // pre_production | workflow | registration | renewal
            $table->string('context_type', 20);                   // production_item | registration | renewal
            $table->unsignedBigInteger('context_id');             // production item id | resolution tab id
            $table->string('context_label')->nullable();
            $table->foreignId('payment_channel_id')->nullable()->constrained('payment_channels')->nullOnDelete();
            $table->foreignId('expense_claim_id')->nullable()->constrained('expense_claims')->nullOnDelete();
            $table->decimal('total', 14, 2)->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['context_type', 'context_id', 'employee_id'], 'ee_context_idx');
        });

        Schema::create('employee_expense_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_expense_id')->constrained('employee_expenses')->cascadeOnDelete();
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('employee_expense_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_expense_id')->constrained('employee_expenses')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Record expenses on cards · create / pay / cancel claims · approve claims.
        foreach (['create-employee-expenses', 'manage-expense-claims', 'approve-expense-claims'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if ($admin = Role::where('name', 'admin')->where('guard_name', 'web')->first()) {
            $admin->givePermissionTo(['create-employee-expenses', 'manage-expense-claims', 'approve-expense-claims']);
        }
        // whoever works the job cards can record expenses on them
        if ($staff = Role::where('name', 'staff')->where('guard_name', 'web')->first()) {
            $staff->givePermissionTo('create-employee-expenses');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_expense_files');
        Schema::dropIfExists('employee_expense_lines');
        Schema::dropIfExists('employee_expenses');
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('payment_channels');
        Permission::whereIn('name', ['create-employee-expenses', 'manage-expense-claims', 'approve-expense-claims'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
