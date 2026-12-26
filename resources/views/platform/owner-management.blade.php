<section class="owner-card">
<h3>Manage owner account · {{ $site->domain }}</h3>
@forelse($site->members->where('pivot.role','owner') as $owner)
<p><strong>{{ $owner->name }}</strong> · {{ $owner->email }}</p>
@unless(config('remote.mode') || $site->remote_server_id)
@if($linkedCustomer && strtolower($linkedCustomer->email)===strtolower($owner->email))
<p class="muted">Linked customer owner · Customer dashboard sign-in available after account verification.</p>
@if(!$linkedCustomer->setup_hash && $linkedCustomer->active && !\App\Commercial\CustomerSecurity::verified($linkedCustomer))
<form method="post" action="{{ route('platform.owners.customer.link',[$organisation,$site->id,$owner->id],false) }}">@csrf<input type="hidden" name="confirmed" value="1"><button class="secondary">Resend customer verification email</button></form>
@endif
@elseif(!$linkedCustomer && !$owner->suspended_at)
<form method="post" action="{{ route('platform.owners.customer.link',[$organisation,$site->id,$owner->id],false) }}">@csrf
<label class="check"><input type="checkbox" name="confirmed" value="1" required> Confirm this existing owner is the commercial customer</label>
<button>Link customer account</button></form>
@else
<p class="muted">Editorial owner only. The commercial customer email differs or this owner is suspended; review ownership before granting commercial access.</p>
@endif
@endunless
<p class="owner-status"><strong>Status:</strong> {{ $owner->suspended_at?'Suspended':($owner->password_setup_pending?'Email setup pending':($owner->must_change_password?'Password change required':'Active')) }} · <strong>Last login:</strong> {{ $owner->last_login_at ? $owner->last_login_at->format('d M Y H:i').' UTC' : 'Not recorded' }}</p>
@php
 $editingOwnerProfile=session('owner_profile_edit')===($site->id.':'.$owner->id);
 $ownerNameInput=$editingOwnerProfile && is_string(old('owner_name')) ? old('owner_name') : $owner->name;
 $ownerEmailInput=$editingOwnerProfile && is_string(old('owner_email')) ? old('owner_email') : $owner->email;
@endphp
<details id="owner-profile-{{ $site->id }}-{{ $owner->id }}" @if($editingOwnerProfile) open @endif><summary>Edit owner name and email</summary><form method="post" action="{{ route('platform.owners.profile',[$organisation,$site->id,$owner->id],false) }}">@csrf<div class="fields"><label>Owner name<input name="owner_name" required maxlength="255" value="{{ $ownerNameInput }}"></label><label>Owner login email<input type="email" name="owner_email" required maxlength="254" value="{{ $ownerEmailInput }}"></label></div><p class="muted">Changing an editorial-only login email revokes old sessions and passwords. For the linked customer owner, use Verified owner email change below to change the same person's login address. A different owner requires an ownership transfer.</p><button type="submit">Save owner information</button></form></details>
@if(!config('remote.mode') && !$site->remote_server_id && $linkedCustomer && $linkedCustomer->active && !$linkedCustomer->setup_hash && !$owner->suspended_at && $owner->role==='editor' && strtolower($linkedCustomer->email)===strtolower($owner->email))
@php
 $changingOwnerEmail=session('owner_email_change_form')===($site->id.':'.$owner->id);
 $requestedEmail=$changingOwnerEmail && is_string(old('new_owner_email')) ? old('new_owner_email') : '';
 $emailChangeReason=$changingOwnerEmail && is_string(old('reason')) ? old('reason') : '';
@endphp
<details @if($changingOwnerEmail) open @endif>
 <summary>Verified owner email change</summary>
 <p class="muted">Change the same person's customer and newsroom login email. The existing publisher, customer account, billing, passwords and authenticator are retained. The new mailbox must be verified first; all previous login sessions and reset links will then be revoked.</p>
 <form method="post" action="{{ route('platform.owners.email.change',[$organisation,$site->id,$owner->id],false) }}">
  @csrf
  <div class="fields">
   <label>New owner email<input type="email" name="new_owner_email" required maxlength="254" autocomplete="off" value="{{ $requestedEmail }}"></label>
   <label>Your administrator password<input type="password" name="password" required maxlength="1024" autocomplete="current-password"></label>
  </div>
  <label>Reason for change (verified identity and consent)<input name="reason" required maxlength="500" value="{{ $emailChangeReason }}"></label>
  <label class="check"><input type="checkbox" name="confirmed" value="1" required> I independently verified the existing owner's identity and consent. This changes the same person's email, not publisher ownership.</label>
  <label>Verification code sent to the new email<input name="email_change_code" maxlength="64" autocomplete="one-time-code" spellcheck="false"><small>Leave blank to request a code. Enter the code within 15 minutes to confirm.</small></label>
  <button type="submit" name="action" value="request" class="secondary">Send verification code</button>
  <button type="submit" name="action" value="confirm">Verify and change email</button>
 </form>
</details>
@endif
<details><summary>Direct newsroom password (optional)</summary><form method="post" action="{{ route('platform.owners.manage',[$organisation,$site->id,$owner->id],false) }}">@csrf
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