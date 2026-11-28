<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Who signs an expense claim, and how it was approved (2026-11-28).
 *
 *  - users.delegate_id: a Super Admin links a user account to a record in
 *    "ข้อมูลพนักงาน" (delegates) — its saved signature is printed for that
 *    user (requester / approver / payer); without it the account name is.
 *  - expense_claims approval: 'direct' = an authorised approver pressed
 *    Approve; 'paper' = finance recorded an approval signed on paper by an
 *    authorised person — with that person's name, the date signed and the
 *    scanned signed document (required), and who recorded it.
 *  - Approving and handling claims are opt-in per user, also for Admin
 *    (AppServiceProvider's Gate::before): taken off the admin role here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'delegate_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('delegate_id')->nullable()->index();
            });
        }
        Schema::table('expense_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('expense_claims', 'approval_method')) {
                $table->string('approval_method', 10)->nullable()->after('approved_at');      // direct | paper
                $table->string('approval_signer_name')->nullable()->after('approval_method');  // paper: who signed
                $table->date('approval_signed_at')->nullable()->after('approval_signer_name');
                $table->string('approval_doc_path')->nullable()->after('approval_signed_at');  // paper: the scanned signed document
                $table->foreignId('approval_recorded_by')->nullable()->after('approval_doc_path')->constrained('users')->nullOnDelete();
            }
        });

        if ($admin = Role::where('name', 'admin')->where('guard_name', 'web')->first()) {
            foreach (['approve-expense-claims', 'manage-expense-claims'] as $p) {
                try {
                    if ($admin->hasPermissionTo($p)) {
                        $admin->revokePermissionTo($p);
                    }
                } catch (\Throwable $e) {
                    // permission not created (yet) — nothing to take off
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            if (Schema::hasColumn('expense_claims', 'approval_method')) {
                $table->dropConstrainedForeignId('approval_recorded_by');
                $table->dropColumn(['approval_method', 'approval_signer_name', 'approval_signed_at', 'approval_doc_path']);
            }
        });
        if (Schema::hasColumn('users', 'delegate_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['delegate_id']);
                $table->dropColumn('delegate_id');
            });
        }
    }
};
