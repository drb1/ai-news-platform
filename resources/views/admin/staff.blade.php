@extends('admin.layout')
@section('title','Staff & roles')
@section('content')
<h1>Staff &amp; roles</h1>
<p class="muted">Manage your editorial team and choose what each role can access. Commercial accounts, billing and owner privileges cannot be delegated here.</p>
<section class="card cms-panel">
<h2>Roles &amp; permissions</h2>
<p><strong>Owner</strong> — protected publisher administrator. <strong>Editor</strong> — existing editorial permissions. <strong>Contributor</strong> — own drafts and review submissions. Built-in roles cannot be deleted or modified.</p>
@foreach($roles as $role)
<details class="cms-panel">
<summary>{{ $role->name }} ({{ $members->where('pivot.role',$role->role_key)->count() }} members)</summary>
<form method="post" action="{{ route('editorial.staff.roles.update',$role->role_key) }}" class="form-grid">
@csrf
<label>Role name<input name="name" maxlength="100" required value="{{ $role->name }}"></label>
<div class="cms-fields">
@foreach(\App\Editorial\EditorialRoles::PERMISSIONS as $key=>$description)
<label class="checkbox"><input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key,$role->permissions,true))> {{ $description }}</label>
@endforeach
</div>
<button class="button">Save permissions</button>
</form>
@if(!$members->where('pivot.role',$role->role_key)->count())
<form method="post" action="{{ route('editorial.staff.roles.delete',$role->role_key) }}" class="form-grid">
@csrf
@method('DELETE')
<label class="checkbox"><input type="checkbox" name="confirmed" value="1" required> Delete this unused role</label>
<button class="button secondary">Delete role</button>
</form>
@endif
</details>
@endforeach
<details @if($errors->has('permissions')||$errors->has('name')) open @endif>
<summary>Create custom role</summary>
<form method="post" action="{{ route('editorial.staff.roles.create') }}" class="form-grid">
@csrf
<label>Role name<input name="name" maxlength="100" required placeholder="e.g. Moderator or Senior Editor"></label>
<div class="cms-fields">
@foreach(\App\Editorial\EditorialRoles::PERMISSIONS as $key=>$description)
<label class="checkbox"><input type="checkbox" name="permissions[]" value="{{ $key }}"> {{ $description }}</label>
@endforeach
</div>
<button class="button">Create role</button>
</form>
</details>
</section>
<section class="card cms-panel">
<h2>Create staff account</h2>
<p class="muted">Create a new editorial account and assign a built-in or custom role. For an existing or previously removed account, use Add existing staff account below.</p>
<form method="post" action="{{ route('editorial.staff.create') }}" class="form-grid">
@csrf
<div class="cms-fields">
<label>Name<input name="name" required></label>
<label>Email<input type="email" name="email" required></label>
<label>Initial password (16+ characters)<input type="password" name="password" autocomplete="new-password" minlength="16" required></label>
<label>Role<select name="role"><option value="contributor">Contributor</option><option value="editor">Editor</option>
@foreach($roles as $role)
<option value="{{ $role->role_key }}">{{ $role->name }}</option>
@endforeach
</select></label>
</div><button class="button">Create staff account</button></form>
</section>
<section class="card cms-panel">
<h2>Add existing staff account</h2>
<p class="muted">Reuse a previously removed or existing editorial account by email. Their existing password and article history stay unchanged. Only grant access to an email you trust.</p>
<form method="post" action="{{ route('editorial.staff.existing') }}" class="form-grid">
@csrf
<label>Email<input type="email" name="email" required></label>
<label>Role<select name="role"><option value="contributor">Contributor</option><option value="editor">Editor</option>
@foreach($roles as $role)
<option value="{{ $role->role_key }}">{{ $role->name }}</option>
@endforeach
</select></label>
<label class="checkbox"><input type="checkbox" name="confirmed" value="1" required> Grant this existing account access to this newsroom</label>
<button class="button">Add existing staff account</button>
</form></section>
<section class="card">
<h2>Members</h2>
<div class="table-scroll"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Manage</th></tr></thead><tbody>
@foreach($members as $member)
<tr><td>{{ $member->name }}</td><td>{{ $member->email }}</td><td>{{ $roles->firstWhere('role_key',$member->pivot->role)?->name ?? ucfirst($member->pivot->role) }}</td><td>
@if($member->pivot->role!=='owner')
<form method="post" action="{{ route('editorial.staff.role',$member->id) }}" class="form-grid">
@csrf
<label>Access<select name="role">
<option value="editor" @selected($member->pivot->role==='editor')>Editor</option>
<option value="contributor" @selected($member->pivot->role==='contributor')>Contributor</option>
@foreach($roles as $role)
<option value="{{ $role->role_key }}" @selected($member->pivot->role===$role->role_key)>{{ $role->name }}</option>
@endforeach
<option value="suspended" @selected($member->pivot->role==='suspended')>Suspend access</option>
</select></label><button class="button secondary">{{ $member->pivot->role==='suspended'?'Restore / update access':'Apply' }}</button>
</form>
<form method="post" action="{{ route('editorial.staff.delete',$member->id) }}" class="form-grid">
@csrf
@method('DELETE')
<label class="checkbox"><input type="checkbox" name="confirmed" value="1" required> Remove from this newsroom</label>
<button class="button secondary">Delete member</button>
</form>
@else
Owner protected
@endif
</td></tr>
@endforeach
</tbody></table></div></section>
@endsection
