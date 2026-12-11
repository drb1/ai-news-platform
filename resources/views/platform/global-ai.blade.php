@extends('platform.layout')
@section('title','AI Services')
@section('content')
<link rel="stylesheet" href="/css/ai-services.css?v=1">
<div class="ai-services">
<div class="ai-page-heading"><div><p class="muted">Platform / AI services</p><h1>AI services</h1><p class="muted">Manage provider connections, publisher usage, archive processing and prepaid balances.</p></div><span class="ai-state {{ $settings['enabled']?'is-on':'is-off' }}">{{ $settings['enabled']?'Gateway enabled':'Gateway disabled' }}</span></div>
<nav class="ai-jump" aria-label="AI services sections"><a href="#ai-publishers">Publishers</a><a href="#ai-providers">Providers &amp; pricing</a></nav>
<div class="ai-metrics"><div><span>Text provider</span><strong>{{ $configured['openai']?'Configured':'Missing key' }}</strong><small>{{ $settings['openai_model'] }}</small></div><div><span>Speech provider</span><strong>{{ $configured['speech']?'Configured':'Missing key' }}</strong><small>{{ $settings['speech_region'] }}</small></div><div><span>Organisations</span><strong>{{ number_format($organisations->total()) }}</strong><small>Showing {{ $organisations->count() }} on this page</small></div><div><span>Gateway usage this month</span><strong>{{ number_format($usage->sum('units')) }}</strong><small>Regular units · current page only</small></div></div>
<details class="panel ai-section" id="ai-providers"><summary><span>Provider settings &amp; operation prices</span><small>OpenAI, Azure, customer rate card</small></summary><form method="post" action="{{ route('platform.globalAi.save') }}" autocomplete="off">@csrf<h3>Text and image provider</h3><div class="ai-fields">
<label>Gateway<select name="enabled"><option value="0">Disabled</option><option value="1" @selected($settings['enabled'])>Enabled</option></select></label>
<label>OpenAI key ({{ $configured['openai']?'configured':'missing' }})<input type="password" name="openai_key" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="clear_openai" value="1"> Clear key</label>
<label>Text model<input name="openai_model" value="{{ $settings['openai_model'] }}" required></label><label>Image model<input name="image_model" value="{{ $settings['image_model'] }}" required></label>
</div><h3>Speech provider</h3><div class="ai-fields"><label>Azure Speech key ({{ $configured['speech']?'configured':'missing' }})<input type="password" name="speech_key" autocomplete="new-password"></label><label class="check"><input type="checkbox" name="clear_speech" value="1"> Clear key</label>
<label>Azure region<input name="speech_region" value="{{ $settings['speech_region'] }}" required></label>
@foreach(['speech_voice'=>'ne','speech_voice_en'=>'en'] as $field=>$language)<label>{{ $language==='ne'?'Nepali':'English' }} voice<select name="{{ $field }}">@foreach(\App\Editorial\Narration::VOICES[$language] as $id=>$label)<option value="{{ $id }}" @selected($settings[$field]===$id)>{{ $label }}</option>@endforeach
</select></label>@endforeach

</div><h3>Generation safety</h3><div class="ai-fields"><label>Maximum output tokens<input type="number" name="max_output_tokens" min="1000" max="12000" value="{{ $settings['max_output_tokens'] }}" required></label></div><h3>Gateway operation prices (GBP pence)</h3><p>Operator-defined fixed customer prices per attempted operation, not provider cost or invoice. A positive price is required for a budgeted or prepaid publisher.</p>
<div class="ai-fields ai-rate-card">@foreach(\App\Services\GlobalAi::KINDS as $kind)
<label>{{ ucfirst(str_replace('_',' ',$kind)) }} <small>{{ \App\Services\GlobalAi::weight($kind) }} usage units</small><input type="number" name="operation_prices_minor[{{ $kind }}]" min="0" max="100000" value="{{ $settings['operation_prices_minor'][$kind]??0 }}"></label>
@endforeach
</div><div class="ai-actions"><button>Save global settings</button></div></form></details>
<section id="ai-publishers"><h2>Publisher AI management</h2><p class="muted">Usage units are capacity limits, not money. Wallets are GBP prepaid balances. Failed or uncertain attempts can consume reserved units.</p>
<form method="get" class="ai-search"><label>Find publisher<input name="q" value="{{ request('q') }}" placeholder="Search organisation or website domain" maxlength="100"></label><button>Search</button>@if(request('q'))<a href="{{ route('platform.globalAi.index') }}">Clear search</a>@endif</form>
@if($organisations->isEmpty())<div class="panel">No matching organisations.</div>@endif
@foreach($organisations as $org)@if($org->licence)
<article class="panel ai-publisher">
<div class="ai-publisher-heading"><div><h3>{{ $org->name }}</h3><p class="muted">{{ $org->licence->plan?->name ?? 'No plan' }} · {{ $org->websites->count() }} website(s)</p></div><span class="ai-state">{{ str_replace('_',' ',ucfirst($org->licence->ai_mode)) }}</span></div>
<div class="ai-metrics ai-publisher-metrics"><div><span>Daily regular units</span><strong>{{ number_format($dailyGateway[$org->id]??0) }} / {{ number_format($policies[$org->id]->daily_units??0) }}</strong><progress max="{{ max(1,(int)($policies[$org->id]->daily_units??0)) }}" value="{{ min(max(1,(int)($policies[$org->id]->daily_units??0)),(int)($dailyGateway[$org->id]??0)) }}"></progress></div><div><span>Monthly regular units</span><strong>{{ number_format($usage[$org->id]->units??0) }} / {{ number_format($policies[$org->id]->monthly_units??0) }}</strong><small>{{ number_format($usage[$org->id]->attempts??0) }} total gateway requests</small></div><div><span>Prepaid wallet</span><strong>£{{ number_format(($wallets[$org->id]??0)/100,2) }}</strong><small>{{ ($policies[$org->id]->prepaid_required??false)?'Prepaid required':'Prepaid not enforced' }}</small></div><div><span>Monthly reserved charges</span><strong>£{{ number_format(($usage[$org->id]->reserved_minor??0)/100,2) }}</strong><small>Includes historical requests</small></div></div>
@if($org->licence->plan?->included_ai_daily!==null)
<details class="ai-section"><summary>Plan included AI operations</summary><div class="ai-fields" style="padding:1rem"><p>Included first, prepaid wallet second. Limits are shared across the organisation. <a href="{{ route('platform.plans') }}">Manage plan allowances</a></p>@php $includedByKind=collect($includedUsage[$org->id]??[])->pluck('total','kind'); @endphp
@foreach($org->licence->plan->included_ai_daily as $kind=>$limit)<div><strong>{{ ucfirst($kind) }}</strong><p>{{ number_format($includedByKind[$kind]??0) }} / {{ number_format($limit) }} used today</p><progress max="{{ max(1,$limit) }}" value="{{ min(max(1,$limit),(int)($includedByKind[$kind]??0)) }}"></progress></div>@endforeach</div></details>
@endif
<details class="ai-section"><summary>Gateway access &amp; spending limits</summary><form method="post" action="{{ route('platform.globalAi.policy',$org) }}">@csrf<div class="ai-fields">
<label>Mode<select name="mode"><option value="disabled" @selected($org->licence->ai_mode==='disabled')>Disabled</option>@if($org->licence->kind==='complimentary')<option value="platform" @selected($org->licence->ai_mode==='platform')>Legacy complimentary shared access</option>@endif
<option value="gateway" @selected($org->licence->ai_mode==='gateway')>Global AI gateway</option><option value="byok" @selected($org->licence->ai_mode==='byok')>Own API keys</option></select></label>
<label>Daily units<input type="number" name="daily_units" min="0" max="100000" required value="{{ $policies[$org->id]->daily_units??0 }}"></label><label>Monthly units<input type="number" name="monthly_units" min="0" max="1000000" required value="{{ $policies[$org->id]->monthly_units??0 }}"></label><label>Monthly gateway charge cap (GBP pence; blank = no monetary cap)<input type="number" name="monthly_budget_minor" min="0" max="100000000" value="{{ $policies[$org->id]->monthly_budget_minor??'' }}"></label><label><input type="checkbox" name="prepaid_required" value="1" @checked($policies[$org->id]->prepaid_required??false)> Require prepaid funds</label></div><div class="ai-actions"><button>Save publisher policy</button></div></form></details>
@foreach($org->websites as $site)
@if(!$site->remote_server_id)
@php $limits=\App\Editorial\AiLimits::forSite($site); $used=$editorialUsage[$site->id]??null; @endphp
<details class="ai-section"><summary><span>{{ $site->name }}</span><small>{{ $site->domain }} · Editorial &amp; archive limits</small></summary><form method="post" action="{{ route('platform.globalAi.editorialLimits',$site) }}">
@csrf
<h4>Daily newsroom usage</h4>
<p class="muted">Editorial limits apply to this website only. Values take effect without redeployment. Zero disables new requests of the relevant type. Daily tokens are a recorded-usage threshold, not a guaranteed provider spending cap.</p>
<div class="ai-fields"><label>Daily editorial attempts ({{ $used->attempts??0 }} used)<input type="number" name="daily_attempts" min="0" max="100000" required value="{{ $limits['daily_attempts'] }}"></label>
<label>Daily editorial tokens ({{ $used->tokens??0 }} recorded)<input type="number" name="daily_tokens" min="0" max="1000000000" required value="{{ $limits['daily_tokens'] }}"></label>
<label>Daily translations ({{ $used->translations??0 }} used)<input type="number" name="translation_daily_limit" min="0" max="100000" required value="{{ $limits['translation_daily_limit'] }}"></label>
<label>Daily AI thumbnails ({{ $used->thumbnails??0 }} used)<input type="number" name="daily_thumbnails" min="0" max="10000" required value="{{ $limits['daily_thumbnails'] }}"></label>
</div>@php $historical=\App\Editorial\HistoricalBatchLimits::forSite($site); $archiveUsed=$historicalUsage[$site->id]??null; @endphp
<h4>Historical translation <span class="ai-state {{ $historical['enabled']?'is-on':'is-off' }}">{{ $historical['enabled']?'Enabled':'Paused' }}</span></h4>
<p class="muted">Enabling submits paid OpenAI batches in production. Pausing stops new submissions; pending results can still be collected. Separate archive capacity; shared monthly monetary and prepaid controls.</p>
<div class="ai-fields"><label>Historical processing<select name="historical_enabled"><option value="0">Paused</option><option value="1" @selected($historical['enabled'])>Enabled</option></select></label>
<label>Articles per submitted batch<input type="number" name="historical_batch_size" min="1" max="100" required value="{{ $historical['batch_size'] }}"></label>
@if(!empty($site->editorial_ai_limits['historical_pause_reason']))<p class="muted">Last automatic suspension: {{ $site->editorial_ai_limits['historical_pause_reason'] }}</p>@endif
<label>Daily historical translations ({{ $archiveUsed->attempts??0 }} reserved)<input type="number" name="historical_daily_translations" min="0" max="10000" required value="{{ $historical['daily_translations'] }}"></label>
<label>Daily historical token reservations ({{ $archiveUsed->tokens??0 }} used/reserved)<input type="number" name="historical_daily_tokens" min="0" max="1000000000" required value="{{ $historical['daily_tokens'] }}"></label>
</div><div class="ai-metrics ai-archive-metrics">@forelse($historicalStates[$site->id]??[] as $state)<div><span>{{ ucfirst(str_replace('_',' ',$state->status)) }}</span><strong>{{ number_format($state->total) }}</strong></div>@empty<div><span>Historical requests</span><strong>0</strong></div>@endforelse</div><div class="ai-actions"><button>Save editorial limits</button></div></form></details>
@else
<p class="muted">{{ $site->name }}: remote installation. Central gateway allowances apply; local editorial limits remain managed on that installation.</p>
@endif
@endforeach
<details class="ai-section"><summary>Wallet &amp; manual credit grant</summary><p class="muted">Record an authorised payment or promotional credit. This form does not collect payment.</p><form method="post" action="{{ route('platform.globalAi.credit',$org) }}">@csrf<div class="ai-fields"><label>GBP pence<input type="number" name="amount_minor" min="1" max="100000000" required></label><label>Unique payment or promotional reference<input name="reference" required maxlength="100"></label><label>Reason<input name="reason" required maxlength="200"></label><label><input type="checkbox" name="confirm" value="1" required> Confirm authorised credit grant; no payment is collected here</label></div><div class="ai-actions"><button>Grant prepaid credit</button></div></form></details></article>
@else<div class="panel"><strong>{{ $org->name }}</strong><p class="muted">No active licence record. Configure a licence before enabling AI.</p></div>@endif @endforeach {{ $organisations->links() }}</section></div>
@endsection
