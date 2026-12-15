@extends('news.workspace')
@section('workspace')
<header><div><small>Super Admin</small><h1>User Management</h1></div><a class="action" href="/admin/users#account">+ Add user</a></header>
@if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
<form class="filters" method="get" action="/admin/users">
    <input name="q" aria-label="Search users" placeholder="Search name or email" value="{{ request('q') }}">
    <select name="role" aria-label="Role"><option value="">All roles</option>
        @foreach(['admin'=>'Admin','super_admin'=>'Super Admin'] as $value=>$label)
            <option value="{{ $value }}" @selected(request('role')===$value)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="status" aria-label="Account status"><option value="">All statuses</option>
        @foreach(['active','inactive'] as $state)<option @selected(request('status')===$state)>{{ $state }}</option>@endforeach
    </select>
    <button>Filter</button><a href="/admin/users">Clear</a>
</form>
<div class="scroll"><table><thead><tr><th>Account</th><th>Role</th><th>Status</th><th>Access</th></tr></thead><tbody>
@forelse($users as $member)
<tr><td><strong>{{ $member->name }}</strong><br>{{ $member->email }}</td>
<td>{{ $member->access->role==='admin' ? 'Admin' : 'Super Admin' }}</td>
<td>{{ $member->access->active ? 'Active' : 'Inactive' }}</td>
<td>@if($member->id===auth()->id())<a href="/admin#admin-profile">My profile</a>@else<a href="/admin/users?edit={{ $member->id }}#account">Edit access</a>@endif</td></tr>
@empty<tr><td colspan="4">No accounts match your filters.</td></tr>@endforelse
</tbody></table></div>
@if($users->previousPageUrl())<a href="{{ $users->previousPageUrl() }}">Previous</a>@endif
@if($users->nextPageUrl())<a href="{{ $users->nextPageUrl() }}">Next</a>@endif
<form id="account" method="post" action="/admin/users{{ $editing ? '/'.$editing->id : '' }}">
@csrf
<h2>{{ $editing ? 'Edit '.$editing->name : 'Add a user' }}</h2>
<div class="fields">
<label>Name<input required name="name" maxlength="100" value="{{ old('name',$editing?->name) }}"></label>
<label>Email<input required name="email" type="email" value="{{ old('email',$editing?->email) }}"></label>
<label>Role<select name="role" id="role"><option value="admin">Admin</option><option value="super_admin" @selected($editing?->access->role==='super_admin')>Super Admin</option></select></label>
<label>Status<select name="active"><option value="1">Active</option><option value="0" @selected($editing && !$editing->access->active)>Inactive</option></select></label>
<label>{{ $editing ? 'Reset password (optional)' : 'Password' }}<input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" @required(!$editing)></label>
<label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password"></label>
</div>
<p>Use at least 12 characters. Saving a change signs this user out.</p>
<div id="grants">
<h3>Admin permissions</h3>
<p>Reading is limited to selected articles and categories. Creating drafts requires a category. Editing live stories also requires publishing permission.</p>
<div class="filters">@foreach($actions as $action)<label><input type="checkbox" name="permissions[]" value="{{ $action }}" @checked(in_array($action,$editing?->access->permissions ?? []))> {{ ucfirst($action) }}</label>@endforeach</div>
<div class="fields">
@foreach(['category'=>['categories',$categories],'article'=>['articles',$articles]] as $kind=>[$field,$items])
@php($ids = $editing ? $editing->access->assignments($kind)->pluck('item_id')->all() : [])
<fieldset><legend>{{ ucfirst($field) }}</legend><div class="choices">
@forelse($items as $item)<label><input type="checkbox" name="{{ $field }}[]" value="{{ $item->id }}" @checked(in_array($item->id,$ids))> {{ $item->title ?? $item->name }} · #{{ $item->id }}</label>
@empty<p>None available yet.</p>@endforelse
</div></fieldset>
@endforeach
</div></div>
<p id="full" hidden>Super Admin grants unrestricted access to every article, account and setting.</p>
<input type="hidden" name="complete" value="1">
<button>Save account</button> <a href="/admin/users">Cancel</a>
</form>
<script>
const role = document.querySelector('#role');
function updateRole() {
    document.querySelector('#grants').hidden = role.value !== 'admin';
    document.querySelector('#full').hidden = role.value === 'admin';
}
role.onchange = updateRole;
updateRole();
</script>
@endsection
