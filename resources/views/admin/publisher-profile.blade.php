@extends('admin.layout')
@section('title','Publisher profile')
@section('content')
<h1>Publisher profile</h1>
@php($p=$site->publisher_profile??[])
<form method="post" action="{{ route('publisher.profile.save') }}" class="form-grid card">
@csrf
@foreach(['about'=>'About us','team'=>'Editorial team (public names and roles only, one per line)','contact'=>'Contact information'] as $key=>$label)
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