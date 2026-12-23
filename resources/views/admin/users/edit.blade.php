@extends('layouts.app')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        {{ __('Edit User') }}: {{ $user->name }}
    </h2>
@endsection

@section('title', 'Edit User')

@section('content')
<div class="ccontainer-fluid content-section">
    <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6 bg-white border-b border-gray-200" x-data="{
                    selectedRole: '{{ old('role_name', $user->roles->first()->name ?? 'staff') }}',
                    showPassword: false,
                    showConfirmPassword: false,
                    rolePermissions: @js($rolePermissionsMap),
                    directPermissions: @js($userPermissions),
                    revokedPermissions: @js($revokedPermissions),
                    checkedState: {},
                    computeChecked(role) {
                        const roleBase = this.rolePermissions[role] || [];
                        const result = {};
                        @foreach ($allPermissions as $permission)
                        result['{{ $permission->name }}'] = (roleBase.includes('{{ $permission->name }}') || this.directPermissions.includes('{{ $permission->name }}')) && !this.revokedPermissions.includes('{{ $permission->name }}');
                        @endforeach
                        return result;
                    },
                    isRevokedFromRole(name) {
                        return (this.rolePermissions[this.selectedRole] || []).includes(name) && !this.checkedState[name];
                    },
                    isExtraGrant(name) {
                        return !(this.rolePermissions[this.selectedRole] || []).includes(name) && this.checkedState[name];
                    }
                }"
                x-init="checkedState = computeChecked(selectedRole); $watch('selectedRole', role => checkedState = computeChecked(role))">

                @if ($errors->any())
                    <div class="mb-4">
                        <div class="font-medium text-red-600">{{ __('Whoops! Something went wrong.') }}</div>

                        <ul class="mt-3 list-disc list-inside text-sm text-red-600">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.users.update', $user->id) }}">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="name" class="block font-medium text-sm text-gray-700">{{ __('Name') }}</label>
                        <input id="name" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" type="text" name="name" value="{{ old('name', $user->name) }}" required autofocus />
                    </div>

                    <div class="mt-4">
                        <label for="email" class="block font-medium text-sm text-gray-700">{{ __('Email') }}</label>
                        <input id="email" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" type="email" name="email" value="{{ old('email', $user->email) }}" required />
                    </div>

                    <div class="mt-4">
                        <label for="password" class="block font-medium text-sm text-gray-700">{{ __('New Password (Leave blank to keep current)') }}</label>
                        <div class="relative">
                             <input :type="showPassword ? 'text' : 'password'" id="password" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" name="password" autocomplete="new-password" />
                        </div>
                    </div>

                    <div class="mt-4">
                        <label for="password_confirmation" class="block font-medium text-sm text-gray-700">{{ __('Confirm New Password') }}</label>
                        <div class="relative">
                            <input :type="showConfirmPassword ? 'text' : 'password'" id="password_confirmation" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" name="password_confirmation" />
                            <button type="button" @click="showPassword = !showPassword; showConfirmPassword = !showConfirmPassword;" class="absolute inset-y-0 right-0 pr-3 flex items-center text-sm leading-5">
                                <span x-text="showPassword ? 'Hide' : 'Show'"></span>
                            </button>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label for="role_name" class="block font-medium text-sm text-gray-700">{{ __('Role') }}</label>
                        <select id="role_name" name="role_name" x-model="selectedRole" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            @foreach ($roles as $role)
                                <option value="{{ $role->name }}" {{ $user->roles->contains($role) ? 'selected' : '' }}>
                                    {{ ucfirst(__($role->name)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mt-4" x-cloak x-show="selectedRole === 'employer'" style="display: none;" x-transition>
                        <label for="employer_id" class="block font-medium text-sm text-gray-700">{{ __('Link to Employer (Required)') }}</label>
                        <select id="employer_id" name="employer_id" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <option value="">-- {{ __('Select Employer') }} --</option>
                            @foreach ($employers as $employer)
                                <option value="{{ $employer->id }}" {{ old('employer_id', $user->employer->id ?? null) == $employer->id ? 'selected' : '' }}>
                                    {{ $employer->employerNameTh }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mt-4" x-cloak x-show="selectedRole === 'labor-team'" style="display: none;" x-transition>
                        <label for="labor_team_id" class="block font-medium text-sm text-gray-700">{{ __('Pro Walker Labour — Team (Required)') }}</label>
                        <select id="labor_team_id" name="labor_team_id" :disabled="selectedRole !== 'labor-team'" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <option value="">-- {{ __('Select Team') }} --</option>
                            @foreach ($laborTeams as $team)
                                <option value="{{ $team->id }}" {{ old('labor_team_id', $user->labor_team_id) == $team->id ? 'selected' : '' }}>
                                    {{ $team->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if(auth()->user()->hasRole('super-admin'))
                    <div class="mt-4" x-cloak x-show="selectedRole === 'admin'" style="display: none;" x-transition>
                        <label for="labor_access_level" class="block font-medium text-sm text-gray-700">{{ __('Pro Walker Labour access') }}</label>
                        <select id="labor_access_level" name="labor_access_level" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            @php($currentLevel = old('labor_access_level', $user->labor_access_level))
                            <option value="none" {{ $currentLevel === 'none' ? 'selected' : '' }}>{{ __('No access') }} (ไม่ให้เข้า)</option>
                            <option value="view" {{ $currentLevel === 'view' ? 'selected' : '' }}>{{ __('View only') }} (ดูอย่างเดียว)</option>
                            <option value="edit" {{ $currentLevel === 'edit' ? 'selected' : '' }}>{{ __('View + Edit') }} (ดูและแก้ไขได้)</option>
                        </select>
                    </div>

                    <div class="mt-4" x-cloak x-show="selectedRole === 'admin'" style="display: none;" x-transition>
                        <label for="labor_position" class="block font-medium text-sm text-gray-700">{{ __('Pro Walker Labour — Position') }} ({{ __('optional') }})</label>
                        <select id="labor_position" name="labor_position" :disabled="selectedRole !== 'admin'" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            @php($currentPosition = old('labor_position', $user->labor_position))
                            <option value="" {{ !$currentPosition ? 'selected' : '' }}>{{ __('No position') }} ({{ __('sees all teams, as today') }})</option>
                            <option value="labor-team" {{ $currentPosition === 'labor-team' ? 'selected' : '' }}>{{ __('Team Lead') }} (หัวหน้าทีม)</option>
                            <option value="labor-member" {{ $currentPosition === 'labor-member' ? 'selected' : '' }}>{{ __('Team Member') }} (ลูกทีม)</option>
                            <option value="labor-shareholder" {{ $currentPosition === 'labor-shareholder' ? 'selected' : '' }}>{{ __('Shareholder') }} (ผู้ถือหุ้น)</option>
                            <option value="labor-accounting" {{ $currentPosition === 'labor-accounting' ? 'selected' : '' }}>{{ __('Accounting') }} (แผนกบัญชี)</option>
                        </select>
                        <p class="text-xs text-gray-500 mt-1">{{ __('Gives this admin account the same data-scope restrictions a native holder of this position would have. Leave as "No position" to keep this account seeing everything, scoped only by the access level above.') }}</p>
                    </div>

                    <div class="mt-4" x-cloak x-show="selectedRole === 'admin'" style="display: none;" x-transition>
                        <label for="labor_team_id_admin" class="block font-medium text-sm text-gray-700">{{ __('Pro Walker Labour — Team') }} ({{ __('optional') }})</label>
                        <select id="labor_team_id_admin" name="labor_team_id" :disabled="selectedRole !== 'admin'" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <option value="">-- {{ __('Select Team') }} --</option>
                            @foreach ($laborTeams as $team)
                                <option value="{{ $team->id }}" {{ old('labor_team_id', $user->labor_team_id) == $team->id ? 'selected' : '' }}>{{ $team->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 mt-1">{{ __('Required before this user can download Pro Worker company documents or issue a contract, even with Labor access granted above.') }}</p>
                    </div>
                    <div class="mt-4">
                        <label for="staff_code" class="block font-medium text-sm text-gray-700">{{ __('Staff Code') }} ({{ __('optional') }})</label>
                        <input type="text" id="staff_code" name="staff_code" value="{{ old('staff_code', $user->staff_code) }}" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                    </div>
                    {{-- link to a record in "ข้อมูลพนักงาน" — its saved signature is used for this
                         user on documents (expense claims: requester / approver / payer) (2026-11-28) --}}
                    @php($signDelegates = \App\Models\Delegate::orderBy('delegateNameTh')->get(['id', 'delegateNameTh', 'delegateNameEn', 'signature_path']))
                    <div class="mt-4">
                        <label for="delegate_id" class="block font-medium text-sm text-gray-700">{{ __('Linked staff record (signature)') }} ({{ __('optional') }})</label>
                        <select id="delegate_id" name="delegate_id" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <option value="">— {{ __('Not linked: the account name is printed instead of a signature') }} —</option>
                            @foreach($signDelegates as $d)
                                <option value="{{ $d->id }}" @selected((int) old('delegate_id', $user->delegate_id) === $d->id)>{{ $d->delegateNameTh ?: $d->delegateNameEn }}{{ $d->signature_path ? '' : ' (' . __('no signature saved') . ')' }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 mt-1">{{ __('Its signature is printed where this user signs: requester, approver or payer of an expense claim.') }}</p>
                    </div>
                    @endif

                    <div class="mt-6" x-cloak x-show="selectedRole !== 'super-admin'" x-transition>
                        <h3 class="text-lg font-medium">{{ __('Delegate Permissions') }}</h3>
                        <p class="text-xs text-gray-500 mt-1" x-cloak x-show="selectedRole !== 'admin'">{{ __('Ticked = this ID currently has access. Untick to revoke below the role\'s default, or tick extra ones to grant beyond it.') }}</p>
                        <p class="text-xs text-gray-500 mt-1" x-cloak x-show="selectedRole === 'admin'" style="display: none;">{{ __('Admin has full access to everything else already — the items below are the only ones that must be granted individually.') }}</p>
                        <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                            {{--
                                Admin bypasses every permission check automatically (see the
                                Gate::before in AppServiceProvider) EXCEPT the ones explicitly
                                carved out of that bypass — currently just 'move-attachments',
                                which Super Admin must delegate to a specific Admin the same way
                                as Staff. Ticking any OTHER checkbox for an Admin would have zero
                                effect (Gate::before already short-circuits before Spatie's own
                                check ever runs), so only permissions listed in the in_array()
                                below are shown when Admin is selected — keep this list in sync
                                with AppServiceProvider's Gate::before.
                            --}}
                            @foreach ($allPermissions as $permission)
                                <div x-cloak x-show="selectedRole !== 'admin' || {{ in_array($permission->name, ['move-attachments', 'view-attachment-archive', 'approve-expense-claims', 'manage-expense-claims', 'waive-charges', 'manage-registration-cancelled', 'use-ai-assistant', 'receive-expense-claim-updates'], true) ? 'true' : 'false' }}">
                                    <label for="perm-{{ $permission->id }}" class="inline-flex items-center">
                                        <input id="perm-{{ $permission->id }}" type="checkbox" name="permissions[]" value="{{ $permission->name }}"
                                            {{ in_array($permission->name, $initialCheckedPermissions, true) ? 'checked' : '' }}
                                            x-model="checkedState['{{ $permission->name }}']"
                                            class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"
                                            >
                                        <span class="ml-2 text-sm text-gray-600">
                                            {{ \App\Helpers\PermissionHelper::getLabel($permission->name) }}
                                            <span class="text-red-600" x-show="selectedRole !== 'admin' && isRevokedFromRole('{{ $permission->name }}')">({{ __('revoked') }})</span>
                                            <span class="text-blue-600" x-show="selectedRole === 'admin' ? checkedState['{{ $permission->name }}'] : isExtraGrant('{{ $permission->name }}')">({{ __('granted') }})</span>
                                        </span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-6 text-sm text-gray-500" x-cloak x-show="selectedRole === 'super-admin'" x-transition style="display: none;">
                        {{ __('Super Admin always has full access — individual permissions cannot be restricted for this role.') }}
                        {{-- the one exception (2026-11-30): approving expense claims — on by default, can be taken away --}}
                        @if(auth()->user()->hasRole('super-admin'))
                        <div class="mt-3 p-3 border rounded bg-gray-50 text-gray-700">
                            <label for="sa_approve_expense_claims" class="inline-flex items-center">
                                <input type="hidden" name="sa_approve_expense_claims" value="0">
                                <input id="sa_approve_expense_claims" type="checkbox" name="sa_approve_expense_claims" value="1"
                                    {{ old('sa_approve_expense_claims', $user->hasRevoked('approve-expense-claims') ? '0' : '1') == '1' ? 'checked' : '' }}
                                    class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <span class="ml-2 text-sm font-medium">{{ \App\Helpers\PermissionHelper::getLabel('approve-expense-claims') }}</span>
                            </label>
                            <p class="text-xs text-gray-500 mt-1">{{ __('Every Super Admin can approve expense claims unless this is unticked for them. Untick to take it away from this ID; tick again to give it back.') }}</p>
                        </div>
                        @endif
                    </div>


                    <div class="flex items-center justify-end mt-4">
                         <a href="{{ route('admin.users.index') }}" class="underline text-sm text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</a>
                        <button type="submit" class="ml-4 inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring ring-gray-300 disabled:opacity-25 transition ease-in-out duration-150">
                            {{ __('Update User') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
