<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * User Management for the mobile app — the list only (read only; adding /
 * editing users stays on the website). Same rules as Admin\UserController:
 * admin / super-admin with manage-users, and only a super-admin sees other
 * super-admin accounts. Grouped by the same role tabs as the website.
 */
class UserListController extends Controller
{
    public const ROLES = ['super-admin', 'admin', 'staff', 'caretaker', 'employer'];

    public function __construct()
    {
        $this->middleware(['role:admin|super-admin', 'permission:manage-users']);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['role' => ['nullable', 'in:'.implode(',', self::ROLES)]]);
        $isSuper = $request->user()->hasRole('super-admin');

        $base = User::query();
        if (! $isSuper) {
            $base->whereDoesntHave('roles', fn ($q) => $q->where('name', 'super-admin'));
        }
        if ($search = trim((string) $request->input('search'))) {
            $base->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
        }

        $counts = [];
        foreach (self::ROLES as $role) {
            if ($role === 'super-admin' && ! $isSuper) {
                continue;
            }
            $counts[$role] = (clone $base)->whereHas('roles', fn ($q) => $q->where('name', $role))->count();
        }

        $role = $request->input('role', 'admin');
        $users = (clone $base)->with('roles')->whereHas('roles', fn ($q) => $q->where('name', $role))
            ->latest()->paginate(min(max((int) $request->input('per_page', 30), 1), 50));

        return response()->json([
            'counts' => $counts,
            'data' => collect($users->items())->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'roles' => $u->roles->pluck('name')->values(),
                'active' => ($u->status ?? 'active') === 'active',
                'created_at' => $u->created_at?->toDateString(),
            ])->values(),
            'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'total' => $users->total()],
        ]);
    }
}
