@extends('admin.layout')
@section('title','Publisher profile')
@section('content')
<h1>Publisher profile</h1>
<link rel="stylesheet" href="/css/publisher-rich-editor.css?v={{ substr(hash_file('sha256',public_path('css/publisher-rich-editor.css')),0,16) }}">
<p class="muted">Use the rich-text editors to format each language separately. Changes are public after saving. If the editor cannot load, you can still edit the text fields below.</p>
@php($p=$site->publisher_profile??[])
<form method="post" action="{{ route('publisher.profile.save') }}" class="form-grid card">
@csrf
<h2>Publisher information</h2><p class="muted">Website account details and public legal/contact information. The published header display name and logo are controlled separately in <a href="{{ route('design.index') }}">Website design</a>.</p><div class="cms-fields"><label>Website name<input name="publisher_name" maxlength="150" required value="{{ old('publisher_name',$site->name) }}"></label><label>Website tagline<input name="publisher_tagline" maxlength="255" value="{{ old('publisher_tagline',$site->tagline) }}"></label><label>Legal publisher name<input name="legal_name" maxlength="255" value="{{ old('legal_name',$p['legal_name']??'') }}"></label><label>Registration number (optional, public)<input name="registration_number" maxlength="100" value="{{ old('registration_number',$p['registration_number']??'') }}"></label><label>Public telephone<input name="contact_phone" maxlength="60" value="{{ old('contact_phone',$p['contact_phone']??'') }}"></label><label>Public business address<textarea name="contact_address" maxlength="1000" rows="3">{{ old('contact_address',$p['contact_address']??'') }}</textarea></label></div>
<label>Website display timezone<select name="timezone">@foreach(timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone',$p['timezone']??'UTC')===$zone)>{{ $zone }}</option>@endforeach</select></label><h2>Footer description</h2>
@include('admin.publisher-rich-field',['field'=>'footer_description_ne','label'=>'Nepali footer description','language'=>'ne','limit'=>4000,'compact'=>true])
@include('admin.publisher-rich-field',['field'=>'footer_description_en','label'=>'English footer description','language'=>'en','limit'=>4000,'compact'=>true])<p class="muted">Publish your own accurate privacy policy and terms before enabling public OAuth. Include data handling and deletion contact instructions.</p>
@foreach(['privacy'=>'Privacy policy','terms'=>'Terms of use','about'=>'About us','team'=>'Editorial team (public names and roles only)','contact'=>'Contact information'] as $key=>$label)
<h2>{{ $label }}</h2>
@php($limit=match($key){'team'=>8000,'contact'=>4000,default=>12000})
@include('admin.publisher-rich-field',['field'=>$key.'_ne','label'=>$label.' — Nepali','language'=>'ne','limit'=>$limit,'compact'=>false])
@include('admin.publisher-rich-field',['field'=>$key.'_en','label'=>$label.' — English','language'=>'en','limit'=>$limit,'compact'=>false])
@endforeach
<label>Public contact email<input type="email" name="contact_email" value="{{ old('contact_email',$p['contact_email']??'') }}"></label>
<h2>Automatic bilingual translation</h2>
<label class="checkbox"><input type="checkbox" name="auto_translation" value="1" @checked($site->auto_translation)> Generate translations for articles in review, scheduled or published status</label>
<label>Maximum automatic attempts per day<input type="number" name="translation_daily_limit" min="1" max="20" value="{{ $site->translation_daily_limit }}"></label>
<p class="muted">Disabled by default. Scheduled command processes eligible articles, uses configured AI credentials and may incur real costs. Outputs are never automatically approved.</p>
<button class="button">Save settings</button>
</form>
@php($profileEditor=public_path('build/news-editor.js'))
@if(is_file($profileEditor))
<script src="/build/news-editor.js?v={{ substr(hash_file('sha256',$profileEditor),0,16) }}" defer></script>
@endif
@endsection