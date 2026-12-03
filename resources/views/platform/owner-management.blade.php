<section class="owner-card">
<h3>Manage owner account · {{ $site->domain }}</h3>
@forelse($site->members->where('pivot.role','owner') as $owner)
<p><strong>{{ $owner->name }}</strong> · {{ $owner->email }}</p>
<p class="owner-status"><strong>Status:</strong> {{ $owner->suspended_at?'Suspended':($owner->password_setup_pending?'Email setup pending':($owner->must_change_password?'Password change required':'Active')) }} · <strong>Last login:</strong> {{ $owner->last_login_at ? $owner->last_login_at->format('d M Y H:i').' UTC' : 'Not recorded' }}</p>
<details><summary>Edit owner name and email</summary><form method="post" action="{{ route('platform.owners.profile',[$organisation,$site->id,$owner->id],false) }}">@csrf<div class="fields"><label>Owner name<input name="owner_name" required maxlength="255" value="{{ $owner->name }}"></label><label>Owner login email<input type="email" name="owner_email" required maxlength="254" value="{{ $owner->email }}"></label></div><p class="muted">Changing the login email revokes old sessions and passwords, and sends a password setup link to the new address. Applies to this owner's identity within the publisher.</p><button>Save owner information</button></form></details>
<details><summary>Set temporary password</summary><form method="post" action="{{ route('platform.owners.manage',[$organisation,$site->id,$owner->id],false) }}">@csrf
<input type="hidden" name="action" value="password"><div class="fields"><label>Temporary password<input name="password" type="password" minlength="16" maxlength="72" autocomplete="new-password" required></label><label>Confirm password<input name="password_confirmation" type="password" minlength="16" maxlength="72" autocomplete="new-password" required></label></div>
<button>Reset password</button><p class="muted">Existing sessions and reset links will be revoked. The owner must choose a new password on login.</p></form></details>
<div class="owner-controls">
@foreach(['email'=>'Send setup email','revoke'=>'Revoke sessions',($owner->suspended_at?'restore':'suspend')=>($owner->suspended_at?'Restore access':'Suspend access')] as $action=>$label)
<form method="post" action="{{ route('platform.owners.manage',[$organisation,$site->id,$owner->id],false) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="secondary" @disabled($action==='email'&&(!$site->active||$owner->suspended_at))>{{ $label }}</button></form>
@endforeach
</div><p class="muted">Account security actions apply to this owner identity across its website memberships, not to the public website or its articles.</p>
@empty
<p>No owner assigned.</p>
<form method="post" action="{{ route('platform.owners.create',[$organisation,$site->id],false) }}">@csrf @include('platform.owner-fields',['optional'=>false])<button>Create owner</button></form>
@endforelse
</section>