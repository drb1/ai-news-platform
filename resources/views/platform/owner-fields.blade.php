<fieldset class="owner-fields"><legend>Publisher owner account{{ $optional?' (optional)':'' }}</legend>
<div class="fields"><label>Owner name<input name="owner_name" value="{{ old('owner_name',$enquiry->contact??'') }}" autocomplete="off" @unless($optional) required @endunless></label>
<label>Owner email<input type="email" name="owner_email" value="{{ old('owner_email',$enquiry->email??'') }}" autocomplete="off" @unless($optional) required @endunless></label>
<label>Password setup method<select name="password_setup" data-password-method><option value="email" @selected(old('password_setup','email')==='email')>Send password setup email</option><option value="manual" @selected(old('password_setup')==='manual')>Set temporary password manually</option></select></label></div>
<div class="fields" data-manual-password @if(old('password_setup')!=='manual') hidden @endif>
<label>Temporary password<input type="password" name="password" minlength="16" maxlength="72" autocomplete="new-password" @if(old('password_setup')!=='manual') disabled @endif></label>
<label>Confirm temporary password<input type="password" name="password_confirmation" minlength="16" maxlength="72" autocomplete="new-password" @if(old('password_setup')!=='manual') disabled @endif></label></div>
<p class="muted">Manual setup requires the owner to change their temporary password on first login. Email setup requires an active website and configured SMTP.</p>
</fieldset>