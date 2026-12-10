<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\JobTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Job tickets ("ส่งคำขอ/ติดตามงาน" for employers, "กล่องงาน" for staff) in
 * the mobile app: list, read the conversation, reply with text.
 *
 * Who sees what is the website's rule:
 *  - can('manage-tickets'): admin/super-admin/staff see every ticket,
 *    other staff roles (caretaker) only employers assigned to them
 *    (Admin\TicketController::index/show);
 *  - everyone else: only tickets they submitted (TicketController).
 * Replying follows TicketReplyController::store (closed tickets can't be
 * answered; status + unread counters move the same way). Attachments are
 * shown but can only be added on the website for now.
 */
class TicketController extends Controller
{
    public const STATUSES = ['pending_staff', 'pending_employer', 'in_progress', 'resolved', 'rejected'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = JobTicket::query()->with(['employerUser.employer', 'assignedStaff'])->latest('updated_at');

        if ($user->can('manage-tickets')) {
            $query->whereNull('hidden_for_admin_at');
            if (! $user->hasRole(['super-admin', 'admin', 'staff'])) {
                $query->whereHas('employerUser.employer', fn ($q) => $q->where('assigned_staff_id', $user->id));
            }
        } else {
            $query->where('employer_user_id', $user->id);
        }

        if ($request->filled('status') && in_array($request->input('status'), self::STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }
        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhereHas('employerUser', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('employerUser.employer', fn ($e) => $e->where('employerNameTh', 'like', "%{$search}%")->orWhere('employerNameEn', 'like', "%{$search}%"));
            });
        }

        $page = $query->paginate(min(max((int) $request->input('per_page', 25), 1), 50));
        $isStaff = $user->can('manage-tickets');

        return response()->json([
            'data' => collect($page->items())->map(fn (JobTicket $t) => [
                'id' => $t->id,
                'subject' => $t->subject,
                'status' => $t->status,
                'unread' => (int) ($isStaff ? $t->admin_unread_count : $t->employer_unread_count),
                'employer' => $t->employerUser?->employer?->employerNameTh ?? $t->employerUser?->name,
                'assigned_to' => $t->assignedStaff?->name,
                'updated_at' => $t->updated_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, JobTicket $ticket): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $ticket);

        // Opening the ticket clears "unread" for this side, like the website.
        $column = $user->can('manage-tickets') ? 'admin_unread_count' : 'employer_unread_count';
        if ($ticket->{$column} > 0) {
            $ticket->update([$column => 0]);
        }

        $ticket->load(['messages' => fn ($q) => $q->orderBy('created_at'), 'messages.user', 'employerUser.employer', 'assignedStaff']);
        $employeeIds = $ticket->messages->where('message_type', 'attachment_employee')->pluck('body')->map(fn ($v) => (int) $v);
        $employees = Employee::withoutGlobalScopes()->whereIn('id', $employeeIds)->get()->keyBy('id');

        return response()->json([
            'ticket' => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'status' => $ticket->status,
                'closed' => in_array($ticket->status, ['resolved', 'rejected'], true),
                'employer' => $ticket->employerUser?->employer?->employerNameTh ?? $ticket->employerUser?->name,
                'assigned_to' => $ticket->assignedStaff?->name,
            ],
            'messages' => $ticket->messages->map(function ($m) use ($user, $employees) {
                $row = [
                    'id' => $m->id,
                    'type' => $m->message_type,
                    'mine' => $m->user_id === $user->id,
                    'user' => $m->user?->name,
                    'at' => $m->created_at?->toIso8601String(),
                    'text' => null,
                    'file' => null,
                    'employee' => null,
                ];
                if ($m->message_type === 'comment') {
                    $row['text'] = $m->body;
                } elseif ($m->message_type === 'attachment_file') {
                    $f = json_decode($m->body, true) ?: [];
                    $row['file'] = ['name' => $f['name'] ?? 'file', 'url' => isset($f['path']) ? asset('storage/'.$f['path']) : null];
                } elseif ($m->message_type === 'attachment_employee') {
                    $e = $employees->get((int) $m->body);
                    $row['employee'] = $e ? ['id' => $e->id, 'name' => $e->employeeNameEn ?: $e->employeeNameTh] : null;
                } elseif ($m->message_type === 'attachment_new_employee') {
                    $d = json_decode($m->body, true) ?: [];
                    $row['text'] = trim(($d['employeeNameTh'] ?? '').' '.($d['employeeNameEn'] ?? '')) ?: null;
                }

                return $row;
            })->values(),
        ]);
    }

    public function reply(Request $request, JobTicket $ticket): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $ticket);
        $data = $request->validate(['message' => ['required', 'string', 'max:10000']]);

        if (in_array($ticket->status, ['resolved', 'rejected'], true)) {
            return response()->json(['message' => 'ไม่สามารถตอบกลับได้ เนื่องจากตั๋วงานนี้ถูกปิดแล้ว'], 422);
        }

        $isStaff = $user->can('manage-tickets');

        DB::transaction(function () use ($ticket, $user, $data, $isStaff) {
            $ticket->messages()->create(['user_id' => $user->id, 'message_type' => 'comment', 'body' => $data['message']]);

            // Same status / unread handling as TicketReplyController::store.
            $update = ['status' => $isStaff ? 'pending_employer' : 'pending_staff'];
            $update[$isStaff ? 'employer_unread_count' : 'admin_unread_count'] = DB::raw(($isStaff ? 'employer_unread_count' : 'admin_unread_count').' + 1');
            if ($ticket->hidden_for_admin_at) {
                $update['hidden_for_admin_at'] = null;
            }
            if ($ticket->employerUser?->is_ticket_hidden) {
                $ticket->employerUser->update(['is_ticket_hidden' => false]);
            }
            $ticket->update($update);
        });

        return response()->json(['success' => true]);
    }

    private function authorizeView(User $user, JobTicket $ticket): void
    {
        if ($user->can('manage-tickets')) {
            if (! $user->hasRole(['super-admin', 'admin', 'staff'])) {
                $employer = $ticket->employerUser?->employer;
                abort_unless($employer && $employer->assigned_staff_id === $user->id, 403);
            }

            return;
        }
        abort_unless($ticket->employer_user_id === $user->id, 403);
    }
}
