@extends('layouts.admin')

@section('content')
<div class="staff-admin-page" x-data="{ drawer: null, reset: null }" x-effect="document.body.classList.toggle('admin-drawer-open', drawer !== null || reset !== null)" @keydown.escape.window="drawer = null; reset = null">
    <div class="admin-page-heading staff-page-heading">
        <div><p class="admin-eyebrow">System</p><h1>Admin &amp; Staff</h1><p>Manage administrator access without exposing sensitive fields in the staff list.</p></div>
        <button type="button" class="admin-primary-button" @click="drawer = 'create'"><i data-lucide="user-plus"></i> Add staff</button>
    </div>
    <article class="admin-card staff-table-card">
        <form method="GET" class="staff-toolbar">
            <label class="staff-search"><i data-lucide="search"></i><input type="search" name="q" value="{{ $search }}" placeholder="Search name or email" aria-label="Search staff"></label>
            <select name="role" class="admin-select" aria-label="Filter by role"><option value="">All roles</option>@foreach($roles as $availableRole)<option value="{{ $availableRole }}" @selected($role === $availableRole)>{{ str_replace('_', ' ', ucfirst($availableRole)) }}</option>@endforeach</select>
            <select name="status" class="admin-select" aria-label="Filter by status"><option value="">All statuses</option><option value="active" @selected($status === 'active')>Active</option><option value="suspended" @selected($status === 'suspended')>Suspended</option></select>
            <button type="submit" class="admin-secondary-button"><i data-lucide="filter"></i> Filter</button>
            @if($search || $role || $status)<a class="staff-clear-filter" href="{{ route('admin.staff') }}">Clear</a>@endif
        </form>
        <div class="admin-table-wrap staff-table-wrap"><table class="admin-table staff-table"><thead><tr><th>Staff member</th><th>Role</th><th>Status</th><th>Last updated</th><th class="text-right">Actions</th></tr></thead><tbody>
        @forelse($staff as $member)
            <tr>
                <td><div class="admin-user-cell staff-user-cell"><span class="admin-avatar">{{ strtoupper(substr($member->name, 0, 1)) }}</span><span class="min-w-0"><strong class="truncate block" title="{{ $member->name }}">{{ $member->name }}</strong><small class="truncate block" title="{{ $member->email }}">{{ $member->email }}</small></span></div></td>
                <td><span class="staff-role-badge">{{ str_replace('_', ' ', ucfirst($member->admin_role)) }}</span></td>
                <td><span class="admin-status status-{{ $member->status }}">{{ ucfirst($member->status) }}</span></td>
                <td class="staff-last-active">{{ $member->updated_at?->diffForHumans() ?: '—' }}</td>
                <td><div class="staff-actions" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" class="admin-table-action" aria-label="Actions for {{ $member->name }}" @click="open = !open" :aria-expanded="open"><i data-lucide="more-horizontal"></i></button>
                    <div class="staff-actions-menu" x-cloak x-show="open" x-transition>
                        <button type="button" @click="$root.drawer = 'edit-{{ $member->id }}'; open = false"><i data-lucide="pencil"></i> Edit staff</button>
                        <button type="button" @click="$root.drawer = 'edit-{{ $member->id }}'; open = false"><i data-lucide="shield"></i> Change role</button>
                        <button type="button" @click="$root.reset = 'reset-{{ $member->id }}'; open = false"><i data-lucide="key-round"></i> Reset password</button>
                        <form method="POST" action="{{ route('admin.staff.update', $member) }}" onsubmit="return confirm('{{ $member->status === 'active' ? 'Suspend' : 'Activate' }} this staff account?')">@csrf @method('PATCH')<input type="hidden" name="name" value="{{ $member->name }}"><input type="hidden" name="email" value="{{ $member->email }}"><input type="hidden" name="admin_role" value="{{ $member->admin_role }}"><input type="hidden" name="status" value="{{ $member->status === 'active' ? 'suspended' : 'active' }}"><button type="submit"><i data-lucide="{{ $member->status === 'active' ? 'pause' : 'play' }}"></i> {{ $member->status === 'active' ? 'Suspend' : 'Activate' }}</button></form>
                        <form method="POST" action="{{ route('admin.staff.destroy', $member) }}" onsubmit="return confirm('Delete this staff account permanently?')">@csrf @method('DELETE')<button type="submit" class="is-danger"><i data-lucide="trash-2"></i> Delete staff</button></form>
                    </div>
                </div></td>
            </tr>
        @empty<tr><td colspan="5"><div class="admin-empty-state"><i data-lucide="users"></i><p>No staff accounts match these filters.</p></div></td></tr>@endforelse
        </tbody></table></div>
        <div class="staff-table-footer"><span>{{ $staff->total() }} staff {{ $staff->total() === 1 ? 'member' : 'members' }}</span>{{ $staff->links() }}</div>
    </article>

    <div class="admin-drawer" x-cloak x-show="drawer === 'create'" x-transition.opacity><div class="admin-drawer-backdrop" @click="drawer = null"></div><aside class="admin-drawer-panel staff-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="create-staff-title">
        <form method="POST" action="{{ route('admin.staff.store') }}" class="staff-drawer-form" x-data="{ active: true, showPassword: false, showConfirmation: false }">@csrf
            <header class="staff-drawer-header"><div><p class="admin-eyebrow">New account</p><h2 id="create-staff-title">Add staff member</h2></div><button type="button" class="admin-table-action" @click="drawer = null" aria-label="Close"><i data-lucide="x"></i></button></header>
            <div class="staff-drawer-body"><section class="staff-form-section"><h3>Account details</h3><label class="admin-field"><span>Full name</span><input name="name" required value="{{ old('name') }}"></label><label class="admin-field"><span>Email address</span><input type="email" name="email" required value="{{ old('email') }}"></label></section><section class="staff-form-section"><h3>Access</h3><label class="admin-field"><span>Role</span><select name="admin_role" class="admin-select">@foreach($roles as $availableRole)<option value="{{ $availableRole }}">{{ str_replace('_', ' ', ucfirst($availableRole)) }}</option>@endforeach</select></label><input type="hidden" name="status" :value="active ? 'active' : 'suspended'"><label class="staff-toggle-row"><span><strong>Account status</strong><small>Allow this administrator to sign in.</small></span><button type="button" class="admin-toggle staff-toggle" :class="active ? 'is-on' : ''" @click="active = !active" role="switch" :aria-checked="active"><i></i><b x-text="active ? 'Active' : 'Suspended'"></b></button></label></section><section class="staff-form-section"><h3>Password</h3><label class="admin-field"><span>Password</span><div class="staff-password-field"><input :type="showPassword ? 'text' : 'password'" name="password" required><button type="button" @click="showPassword = !showPassword" :aria-label="showPassword ? 'Hide password' : 'Show password'"><i :data-lucide="showPassword ? 'eye-off' : 'eye'"></i></button></div></label><label class="admin-field"><span>Confirm password</span><div class="staff-password-field"><input :type="showConfirmation ? 'text' : 'password'" name="password_confirmation" required><button type="button" @click="showConfirmation = !showConfirmation" :aria-label="showConfirmation ? 'Hide confirmation' : 'Show confirmation'"><i :data-lucide="showConfirmation ? 'eye-off' : 'eye'"></i></button></div></label></section></div>
            <footer class="staff-drawer-footer"><button type="button" class="admin-secondary-button" @click="drawer = null">Cancel</button><button type="submit" class="admin-primary-button"><i data-lucide="save"></i> Save staff</button></footer>
        </form>
    </aside></div>

    @foreach($staff as $member)
        <div class="admin-drawer" x-cloak x-show="drawer === 'edit-{{ $member->id }}'" x-transition.opacity><div class="admin-drawer-backdrop" @click="drawer = null"></div><aside class="admin-drawer-panel staff-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="edit-staff-{{ $member->id }}">
            <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="staff-drawer-form" x-data="{ active: @js($member->status === 'active') }">@csrf @method('PATCH')
                <header class="staff-drawer-header"><div><p class="admin-eyebrow">Administrator</p><h2 id="edit-staff-{{ $member->id }}">Edit staff member</h2></div><button type="button" class="admin-table-action" @click="drawer = null" aria-label="Close"><i data-lucide="x"></i></button></header>
                <div class="staff-drawer-body"><section class="staff-form-section"><h3>Account details</h3><label class="admin-field"><span>Full name</span><input name="name" required value="{{ $member->name }}"></label><label class="admin-field"><span>Email address</span><input type="email" name="email" required value="{{ $member->email }}"></label></section><section class="staff-form-section"><h3>Access</h3><label class="admin-field"><span>Role</span><select name="admin_role" class="admin-select">@foreach($roles as $availableRole)<option value="{{ $availableRole }}" @selected($member->admin_role === $availableRole)>{{ str_replace('_', ' ', ucfirst($availableRole)) }}</option>@endforeach</select></label><input type="hidden" name="status" :value="active ? 'active' : 'suspended'"><label class="staff-toggle-row"><span><strong>Account status</strong><small>Changes are enforced immediately.</small></span><button type="button" class="admin-toggle staff-toggle" :class="active ? 'is-on' : ''" @click="active = !active" role="switch" :aria-checked="active"><i></i><b x-text="active ? 'Active' : 'Suspended'"></b></button></label></section></div>
                <footer class="staff-drawer-footer"><button type="button" class="admin-secondary-button" @click="drawer = null">Cancel</button><button type="submit" class="admin-primary-button"><i data-lucide="save"></i> Save changes</button></footer>
            </form>
        </aside></div>
        <div class="admin-modal" x-cloak x-show="reset === 'reset-{{ $member->id }}'" x-transition.opacity><div class="admin-modal-backdrop" @click="reset = null"></div><section class="admin-modal-panel staff-reset-modal" role="dialog" aria-modal="true" aria-labelledby="reset-title-{{ $member->id }}" x-data="{ show: false, confirmShow: false }">
            <div class="admin-card-heading"><div><p class="admin-eyebrow">Security</p><h2 id="reset-title-{{ $member->id }}">Reset password</h2><p>Set a new password for {{ $member->name }}.</p></div><button type="button" class="admin-table-action" @click="reset = null" aria-label="Close"><i data-lucide="x"></i></button></div>
            <form method="POST" action="{{ route('admin.staff.password', $member) }}" class="staff-reset-form">@csrf @method('PATCH')<label class="admin-field"><span>New password</span><div class="staff-password-field"><input :type="show ? 'text' : 'password'" name="password" minlength="8" required><button type="button" @click="show = !show" aria-label="Toggle password visibility"><i :data-lucide="show ? 'eye-off' : 'eye'"></i></button></div></label><label class="admin-field"><span>Confirm password</span><div class="staff-password-field"><input :type="confirmShow ? 'text' : 'password'" name="password_confirmation" minlength="8" required><button type="button" @click="confirmShow = !confirmShow" aria-label="Toggle confirmation visibility"><i :data-lucide="confirmShow ? 'eye-off' : 'eye'"></i></button></div></label><div class="staff-reset-actions"><button type="button" class="admin-secondary-button" @click="reset = null">Cancel</button><button type="submit" class="admin-primary-button"><i data-lucide="key-round"></i> Reset password</button></div></form>
        </section></div>
    @endforeach
</div>
@endsection
