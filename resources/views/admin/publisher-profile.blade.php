@extends('admin.layout')
@section('title','Publisher profile')
@section('content')
<h1>Publisher profile</h1>
@php($p=$site->publisher_profile??[])
<form method="post" action="{{ route('publisher.profile.save') }}" class="form-grid card">
@csrf
<h2>Publisher information</h2><p class="muted">Website account details and public legal/contact information. The published header display name and logo are controlled separately in <a href="{{ route('design.index') }}">Website design</a>.</p><div class="cms-fields"><label>Website name<input name="publisher_name" maxlength="150" required value="{{ old('publisher_name',$site->name) }}"></label><label>Website tagline<input name="publisher_tagline" maxlength="255" value="{{ old('publisher_tagline',$site->tagline) }}"></label><label>Legal publisher name<input name="legal_name" maxlength="255" value="{{ old('legal_name',$p['legal_name']??'') }}"></label><label>Registration number (optional, public)<input name="registration_number" maxlength="100" value="{{ old('registration_number',$p['registration_number']??'') }}"></label><label>Public telephone<input name="contact_phone" maxlength="60" value="{{ old('contact_phone',$p['contact_phone']??'') }}"></label><label>Public business address<textarea name="contact_address" maxlength="1000" rows="3">{{ old('contact_address',$p['contact_address']??'') }}</textarea></label></div>
<label>Website display timezone<select name="timezone">@foreach(timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone',$p['timezone']??'UTC')===$zone)>{{ $zone }}</option>@endforeach</select></label><label>Nepali footer description<input name="footer_description_ne" maxlength="500" value="{{ old('footer_description_ne',$p['footer_description_ne']??'') }}"></label><label>English footer description<input name="footer_description_en" maxlength="500" value="{{ old('footer_description_en',$p['footer_description_en']??'') }}"></label><p class="muted">Publish your own accurate privacy policy and terms before enabling public OAuth. Include data handling and deletion contact instructions.</p>
@foreach(['privacy'=>'Privacy policy','terms'=>'Terms of use','about'=>'About us','team'=>'Editorial team (public names and roles only, one per line)','contact'=>'Contact information'] as $key=>$label)
<h2>{{ $label }}</h2>
<label>Nepali<textarea name="{{ $key }}_ne" rows="5">{{ old($key.'_ne',$p[$key.'_ne']??'') }}</textarea></label>
<label>English<textarea name="{{ $key }}_en" rows="5">{{ old($key.'_en',$p[$key.'_en']??'') }}</textarea></label>
@endforeach
<label>Public contact email<input type="email" name="contact_email" value="{{ old('contact_email',$p['contact_email']??'') }}"></label>
<h2>Automatic bilingual translation</h2>
<label class="checkbox"><input type="checkbox" name="auto_translation" value="1" @checked($site->auto_translation)> Generate translations for articles in review, scheduled or published status</label>
<label>Maximum automatic attempts per day<input type="number" name="translation_daily_limit" min="1" max="20" value="{{ $site->translation_daily_limit }}"></label>
<p class="muted">Disabled by default. Scheduled command processes eligible articles, uses configured AI credentials and may incur real costs. Outputs are never automatically approved.</p>
<button class="button">Save settings</button>
</form>
@endsection