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

<label>Maximum output tokens<input type="number" name="max_output_tokens" min="1000" max="12000" value="{{ $settings['max_output_tokens'] }}" required></label><h3>Gateway operation prices (GBP pence)</h3><p>Operator-defined fixed customer prices per attempted operation, not provider cost or invoice. A positive price is required for a budgeted or prepaid publisher.</p>
@foreach(\App\Services\GlobalAi::KINDS as $kind)
<label>{{ $kind }}<input type="number" name="operation_prices_minor[{{ $kind }}]" min="0" max="100000" value="{{ $settings['operation_prices_minor'][$kind]??0 }}"></label>
@endforeach
<button>Save global settings</button></form></section>
<section class="panel"><h2>Publisher allowances</h2><p>Text, moderation and embeddings: 1 unit; translation: 3; narration: 5; thumbnail: 10. Failed or uncertain provider attempts consume reserved units. Zero blocks requests.</p>
@foreach($organisations as $org)@if($org->licence)
<form method="post" action="{{ route('platform.globalAi.policy',$org) }}">@csrf
<h3>{{ $org->name }}</h3><p>Current mode: {{ $org->licence->ai_mode }} · Today: {{ $dailyGateway[$org->id]??0 }} / {{ $policies[$org->id]->daily_units??0 }} units · This month: {{ $usage[$org->id]->units??0 }} units, {{ $usage[$org->id]->attempts??0 }} attempts</p>
<label>Mode<select name="mode"><option value="disabled" @selected($org->licence->ai_mode==='disabled')>Disabled</option>@if($org->licence->kind==='complimentary')<option value="platform" @selected($org->licence->ai_mode==='platform')>Legacy complimentary shared access</option>@endif
<option value="gateway" @selected($org->licence->ai_mode==='gateway')>Global AI gateway</option><option value="byok" @selected($org->licence->ai_mode==='byok')>Own API keys</option></select></label>
<label>Daily units<input type="number" name="daily_units" min="0" max="100000" required value="{{ $policies[$org->id]->daily_units??0 }}"></label><label>Monthly units<input type="number" name="monthly_units" min="0" max="1000000" required value="{{ $policies[$org->id]->monthly_units??0 }}"></label><label>Monthly gateway charge cap (GBP pence; blank = no monetary cap)<input type="number" name="monthly_budget_minor" min="0" max="100000000" value="{{ $policies[$org->id]->monthly_budget_minor??'' }}"></label><label><input type="checkbox" name="prepaid_required" value="1" @checked($policies[$org->id]->prepaid_required??false)> Require prepaid funds</label><p>This month: £{{ number_format(($usage[$org->id]->reserved_minor??0)/100,2) }} reserved · Wallet: £{{ number_format(($wallets[$org->id]??0)/100,2) }}</p><button>Save publisher policy</button></form>
@foreach($org->websites as $site)
@if(!$site->remote_server_id)
@php $limits=\App\Editorial\AiLimits::forSite($site); $used=$editorialUsage[$site->id]??null; @endphp
<form method="post" action="{{ route('platform.globalAi.editorialLimits',$site) }}">
@csrf
<h4>{{ $site->name }} · {{ $site->domain }}</h4>
<p class="muted">Editorial limits apply to this website only. Values take effect without redeployment. Zero disables new requests of the relevant type. Daily tokens are a recorded-usage threshold, not a guaranteed provider spending cap.</p>
<label>Daily editorial attempts ({{ $used->attempts??0 }} used)<input type="number" name="daily_attempts" min="0" max="100000" required value="{{ $limits['daily_attempts'] }}"></label>
<label>Daily editorial tokens ({{ $used->tokens??0 }} recorded)<input type="number" name="daily_tokens" min="0" max="1000000000" required value="{{ $limits['daily_tokens'] }}"></label>
<label>Daily translations ({{ $used->translations??0 }} used)<input type="number" name="translation_daily_limit" min="0" max="100000" required value="{{ $limits['translation_daily_limit'] }}"></label>
<label>Daily AI thumbnails ({{ $used->thumbnails??0 }} used)<input type="number" name="daily_thumbnails" min="0" max="10000" required value="{{ $limits['daily_thumbnails'] }}"></label>
@php $historical=\App\Editorial\HistoricalBatchLimits::forSite($site); $archiveUsed=$historicalUsage[$site->id]??null; @endphp
<h4>Historical translation batches — newest published first</h4>
<p class="muted">Enabling submits paid OpenAI batches in production. Pausing stops new submissions; pending results can still be collected. Separate archive capacity; shared monthly monetary and prepaid controls.</p>
<label>Historical processing<select name="historical_enabled"><option value="0">Paused</option><option value="1" @selected($historical['enabled'])>Enabled</option></select></label>
<label>Articles per submitted batch<input type="number" name="historical_batch_size" min="1" max="100" required value="{{ $historical['batch_size'] }}"></label>
@if(!empty($site->editorial_ai_limits['historical_pause_reason']))<p class="muted">Last automatic suspension: {{ $site->editorial_ai_limits['historical_pause_reason'] }}</p>@endif
<label>Daily historical translations ({{ $archiveUsed->attempts??0 }} reserved)<input type="number" name="historical_daily_translations" min="0" max="10000" required value="{{ $historical['daily_translations'] }}"></label>
<label>Daily historical token reservations ({{ $archiveUsed->tokens??0 }} used/reserved)<input type="number" name="historical_daily_tokens" min="0" max="1000000000" required value="{{ $historical['daily_tokens'] }}"></label>
<p>Historical progress: @foreach($historicalStates[$site->id]??[] as $state) {{ $state->status }}: {{ $state->total }} · @endforeach</p>
<button>Save editorial limits</button>
</form>
@else
<p class="muted">{{ $site->name }}: remote installation. Central gateway allowances apply; local editorial limits remain managed on that installation.</p>
@endif
@endforeach
<form method="post" action="{{ route('platform.globalAi.credit',$org) }}">@csrf<h4>Manual credit grant</h4><label>GBP pence<input type="number" name="amount_minor" min="1" max="100000000" required></label><label>Unique payment or promotional reference<input name="reference" required maxlength="100"></label><label>Reason<input name="reason" required maxlength="200"></label><label><input type="checkbox" name="confirm" value="1" required> Confirm authorised credit grant; no payment is collected here</label><button>Grant prepaid credit</button></form>
@endif @endforeach {{ $organisations->links() }}</section>
@endsection
