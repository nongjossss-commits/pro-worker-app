<?php

namespace App\Services\Expenses;

use App\Helpers\ActivityLogHelper;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\ExpenseClaimProof;
use App\Services\AiAssistant\DocDraft;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Receipts collected by themselves (2026-12-23 owner).
 *
 * On an approved claim (until "Record payment"), whoever attaches files to an
 * employee of the claim FROM THE CLAIM PAGE ("Edit employee / attach documents")
 * gets each new file also as a receipt of the claim — copied, so the claim keeps
 * its evidence whatever happens to the employee's file later. In upload order:
 * person 1's files, then person 2's after them …
 *
 * Same period, same page: a slot emptied or replaced → the copy made from it goes
 * too (attached by mistake). Anywhere else (Workflow, Employees …) or after
 * payment: nothing is linked.
 *
 * Called by EmployeeController::update() after the employee is saved, with the
 * attachment paths from before the save; the request carries expense_claim_id
 * (set by the claim page — edit-employee-modal sends window.__employeeEditExtra).
 */
class ClaimReceiptCollector
{
    /** every attachment slot of the employee form except the photo */
    public const FIELDS = [
        'employee_doc_1', 'employee_doc_2', 'employee_doc_3', 'employee_doc_4', 'employee_doc_5', 'employee_doc_6',
        'employee_doc_7', 'employee_doc_8', 'employee_doc_9', 'employee_doc_10', 'employee_doc_11', 'employee_doc_12',
        'employee_doc_13', 'employee_doc_14', 'employee_doc_15', 'employee_doc_16', 'employee_doc_17', 'employee_doc_18',
        'insurance_document_path', 'insurance_document_path_private', 'medical_certificate_path',
    ];

    /** the employee's files on the disk the employee form stores them on */
    private const SOURCE_DISK = 'public';

    public static function snapshot(Employee $e): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => $e->getRawOriginal($f)])->all();
    }

    /** @return array{added:int, removed:int, claim_no:string}|null — null = not linked (nothing done) */
    public static function afterEmployeeSave(Request $request, Employee $employee, array $before): ?array
    {
        $claimId = (int) $request->input('expense_claim_id');
        if ($claimId <= 0) {
            return null;
        }
        $claim = ExpenseClaim::find($claimId);
        // only while the claim is approved and not paid yet, only for who manages claims
        if (! $claim || $claim->status !== 'approved' || ! auth()->user()?->can('manage-expense-claims')) {
            return null;
        }
        $expense = $claim->expenses()->where('employee_id', $employee->id)->orderBy('id')->first();
        if (! $expense) {
            return null;   // not a person of this claim
        }
        $employee->refresh();
        $added = 0;
        $removed = 0;
        foreach (self::FIELDS as $field) {
            $old = $before[$field] ?? null;
            $new = $employee->getRawOriginal($field);
            if ((string) $old === (string) $new) {
                continue;
            }
            // the slot was emptied or got another file: what was copied from it on this claim was a mistake
            $removed += self::dropCopies($claim, $employee->id, $field);
            if ($new && self::copy($claim, $expense->payment_channel_id, $employee, $field, $new)) {
                $added++;
            }
        }
        if ($added || $removed) {
            $name = self::personName($employee);
            ActivityLogHelper::logAction('proof', "ใบเสร็จจากไฟล์แนบของ {$name} ในใบเบิก {$claim->claim_no}: เพิ่ม {$added} ลบ {$removed}", ExpenseClaim::class, $claim->id,
                ['employee_id' => $employee->id, 'added' => $added, 'removed' => $removed]);
        }

        return ['added' => $added, 'removed' => $removed, 'claim_no' => $claim->claim_no];
    }

    private static function copy(ExpenseClaim $claim, ?int $channelId, Employee $employee, string $field, string $path): bool
    {
        $src = Storage::disk(self::SOURCE_DISK);
        if (! $src->exists($path)) {
            return false;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'bin');
        $dest = 'expense_claims/'.$claim->id.'/proofs/'.Str::random(24).'.'.$ext;
        try {
            $stream = $src->readStream($path);
            Storage::disk('local')->writeStream($dest, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } catch (\Throwable $e) {
            Log::warning('ClaimReceiptCollector: copy failed '.$path.': '.$e->getMessage());

            return false;
        }
        $claim->proofs()->create([
            // the claim's combined receipts — one place, person after person (2026-12-23)
            'payment_channel_id' => null,
            'combined' => true,
            'employee_id' => $employee->id,
            'source_field' => $field,
            'kind' => 'receipt',
            'path' => $dest,
            'original_name' => self::personName($employee).' — '.self::slotLabel($field).'.'.$ext,
            'mime' => $src->mimeType($path) ?: null,
            'size' => $src->size($path),
            'created_by' => auth()->id(),
        ]);

        return true;
    }

    private static function dropCopies(ExpenseClaim $claim, int $employeeId, string $field): int
    {
        $n = 0;
        foreach (ExpenseClaimProof::where('expense_claim_id', $claim->id)->where('employee_id', $employeeId)->where('source_field', $field)->get() as $p) {
            Storage::disk('local')->delete($p->path);
            $p->delete();
            $n++;
        }

        return $n;
    }

    public static function slotLabel(string $field): string
    {
        $labels = DocDraft::slots() + [
            'insurance_document_path' => __('Insurance document'),
            'insurance_document_path_private' => __('Private insurance document'),
            'medical_certificate_path' => __('Medical certificate'),
        ];

        return $labels[$field] ?? $field;
    }

    private static function personName(Employee $e): string
    {
        return $e->getRawOriginal('employeeNameEn') ?: ($e->employeeNameTh ?: ('#'.$e->id));
    }
}
