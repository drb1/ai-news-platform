@extends('platform.layout')
@section('title','AI Services')
@section('content')
<h1>Global AI services</h1><p class="muted">Managed and remote publishers can use central provider credentials without receiving the keys. Access is opt-in, licence-controlled and subject to reserved daily and monthly usage units. Units are not currency or provider invoices.</p>
<section class="panel"><form method="post" action="{{ route('platform.globalAi.save') }}" autocomplete="off">@csrf
<label>Gateway<select name="enabled"><option value="0">Disabled</option><option value="1" @selected($settings['enabled'])>Enabled</option></select></label>
<label>OpenAI key ({{ $configured['openai']?'configured':'missing' }})<input type="password" name="openai_key" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="clear_openai" value="1"> Clear key</label>
<label>Text model<input name="openai_model" value="{{ $settings['openai_model'] }}" required></label><label>Image model<input name="image_model" value="{{ $settings['image_model'] }}" required></label>
<label>Azure Speech key ({{ $configured['speech']?'configured':'missing' }})<input type="password" name="speech_key" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="clear_speech" value="1"> Clear key</label>
<label>Azure region<input name="speech_region" value="{{ $settings['speech_region'] }}" required></label>
@foreach(['speech_voice'=>'ne','speech_voice_en'=>'en'] as $field=>$language)<label>{{ $language==='ne'?'Nepali':'English' }} voice<select name="{{ $field }}">@foreach(\App\Editorial\Narration::VOICES[$language] as $id=>$label)<option value="{{ $id }}" @selected($settings[$field]===$id)>{{ $label }}</option>@endforeach
</select></label>@endforeach

<label>Maximum output tokens<input type="number" name="max_output_tokens" min="1000" max="12000" value="{{ $settings['max_output_tokens'] }}" required></label><button>Save global settings</button></form></section>
<section class="panel"><h2>Publisher allowances</h2><p>Text, moderation and embeddings: 1 unit; translation: 3; narration: 5; thumbnail: 10. Failed or uncertain provider attempts consume reserved units. Zero blocks requests.</p>
@foreach($organisations as $org)@if($org->licence)
<form method="post" action="{{ route('platform.globalAi.policy',$org) }}">@csrf
<h3>{{ $org->name }}</h3><p>Current mode: {{ $org->licence->ai_mode }} · This month: {{ $usage[$org->id]->units??0 }} units, {{ $usage[$org->id]->attempts??0 }} attempts</p>
<label>Mode<select name="mode"><option value="disabled" @selected($org->licence->ai_mode==='disabled')>Disabled</option>@if($org->licence->kind==='complimentary')<option value="platform" @selected($org->licence->ai_mode==='platform')>Legacy complimentary shared access</option>@endif
<option value="gateway" @selected($org->licence->ai_mode==='gateway')>Global AI gateway</option><option value="byok" @selected($org->licence->ai_mode==='byok')>Own API keys</option></select></label>
<label>Daily units<input type="number" name="daily_units" min="0" max="100000" required value="{{ $policies[$org->id]->daily_units??0 }}"></label><label>Monthly units<input type="number" name="monthly_units" min="0" max="1000000" required value="{{ $policies[$org->id]->monthly_units??0 }}"></label><button>Save publisher policy</button></form>
@endif @endforeach {{ $organisations->links() }}</section>
@endsection
