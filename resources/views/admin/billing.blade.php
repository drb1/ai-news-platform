@extends('admin.layout')
@section('title','Billing and AI')
@section('content')
<h1>Billing &amp; AI settings</h1><p><a href="{{ route('billing.hosting') }}">Hosting &amp; usage dashboard</a></p>
<div class="card"><h2>{{ $licence->plan->name }} — {{ ucfirst($licence->kind) }}</h2><p>{{ $licence->isActive()?'Active':'Inactive' }} · {{ $licence->ends_at?->toDateString() ?? 'No fixed expiry' }}</p><p>Hosting and updates are separate from software access.</p><p>Software renewal checkout remains sandbox-only. Live AI top-ups, when enabled, are separate from software renewal.</p>
@if(request('checkout'))<p>Checkout return is not proof of payment. Refresh after the signed webhook is processed.</p>@endif
@if($enabled && $licence->kind==='subscription')
@foreach($prices as $price)<form method="post" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="purpose" value="software"><input type="hidden" name="selection" value="{{ $price->id }}"><button class="button">Test {{ $price->period }} — £{{ number_format($price->amount_minor/100,2) }}</button></form>@endforeach
@endif
</div>
@if($licence->ai_mode==='gateway')
<div class="card"><h2>Global AI allowance</h2>@if($gatewayBalance!==null)<p>Prepaid AI credits: {{ number_format($gatewayBalance) }} (equivalent to £{{ number_format($gatewayBalance/100,2) }}).</p>@else<p>Global AI budget and balance are managed by the central operator.</p>@endif
@if(!empty($includedDaily))
<h3>Today's included AI usage</h3><p>Resets daily (server billing timezone). Once included operations are used, additional requests use the prepaid balance, subject to usage and spending limits. Archive jobs are billed separately.</p>
<div class="table-scroll"><table><thead><tr><th>Operation</th><th>Used</th><th>Included daily</th><th>Remaining</th></tr></thead><tbody>@foreach($includedDaily as $kind=>$limit)<tr><td>{{ ucfirst($kind) }}</td><td>{{ (int)($includedUsed[$kind]??0) }}</td><td>{{ $limit }}</td><td>{{ max(0,$limit-(int)($includedUsed[$kind]??0)) }}</td></tr>@endforeach</tbody></table></div>
@endif
@if(is_array($gatewayRateCard??null)&&$gatewayRateCard)
<h3>AI credit rate card</h3><p>Standard operation prices; included daily operations are used first. Failed provider attempts can incur costs.</p>
<div class="table-scroll"><table><thead><tr><th>Operation</th><th>Credits per operation</th></tr></thead><tbody>
@foreach($gatewayRateCard as $kind=>$price)
@if((int)$price>0&&in_array(\App\Services\GlobalAi::feature($kind),$licence->plan?->features??[],true))
<tr><td>{{ ucfirst(str_replace('_',' ',$kind)) }}</td><td>{{ number_format((int)$price) }}</td></tr>
@endif
@endforeach
@if((int)($historicalTranslationRate??0)>0&&in_array('ai.translation',$licence->plan?->features??[],true))<tr><td>Historical batch translation (per article)</td><td>{{ number_format((int)$historicalTranslationRate) }}</td></tr>@endif
</tbody></table></div>
@endif
@if($gatewayTopupsEnabled)<h3>Buy AI credits</h3><p>100 credits = £1 of prepaid AI usage. Credits are applied only after payment verification.</p><div class="form-grid">@foreach($gatewayAmounts as $amount)<form method="post" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="purpose" value="gateway_credits"><input type="hidden" name="selection" value="{{ $amount }}"><button class="button">{{ number_format($amount) }} credits — £{{ number_format($amount/100,2) }}</button></form>@endforeach</div>@else<p>Contact the platform operator for top-ups or allowance changes.</p>@endif
</div>
@endif
@if($gatewayEntries!==null && ($licence->ai_mode==='gateway'||$gatewayEntries->total()>0))<div class="card"><h2>AI wallet transactions</h2><div class="table-scroll"><table><thead><tr><th>Date</th><th>Description</th><th>Credit change</th></tr></thead><tbody>@forelse($gatewayEntries as $entry)<tr><td>{{ $entry->created_at }}</td><td>{{ $entry->reason }}</td><td>{{ $entry->amount_minor>=0?'+':'−' }}{{ number_format(abs($entry->amount_minor)) }} <small>(£{{ number_format(abs($entry->amount_minor)/100,2) }})</small></td></tr>@empty<tr><td colspan="3">No wallet transactions yet.</td></tr>@endforelse</tbody></table></div>{{ $gatewayEntries->links() }}</div>@endif
@if($enabled || app()->environment('local','testing'))
<div class="card"><h2>Sandbox AI credits: {{ $balance }}</h2><p>Test credits have no monetary value. Shared-key generation is blocked unless the local operator explicitly enables it. Credits are deducted per provider attempt; failed attempts require review.</p>
@if($enabled)
@foreach($bundles as $code=>$bundle)<form method="post" action="{{ route('billing.checkout') }}">@csrf<input type="hidden" name="purpose" value="credits"><input type="hidden" name="selection" value="{{ $code }}"><button class="button">Test purchase {{ $bundle['credits'] }} credits — £{{ number_format($bundle['amount_minor']/100,2) }}</button></form>@endforeach @endif
</div>
@endif
<div class="card"><h2>Bring your own API keys</h2><p>Current mode: {{ $licence->ai_mode }}. Provider calls using your keys are charged by your provider. Blank fields keep existing keys. Choosing another mode disables shared complimentary access until an operator restores it.</p>
<form method="post" action="{{ route('billing.credentials') }}" class="form-grid">@csrf<label>AI mode<select name="mode">@if($licence->ai_mode==='gateway')<option value="gateway" selected>Central global AI service</option>@endif
@if($licence->ai_mode==='platform')<option value="platform" selected>Existing complimentary shared access</option>@endif
<option value="disabled" @selected($licence->ai_mode==='disabled')>Disabled</option><option value="byok" @selected($licence->ai_mode==='byok')>Own API keys</option>@if($enabled||$licence->ai_mode==='prepaid')<option value="prepaid" @selected($licence->ai_mode==='prepaid')>Sandbox prepaid credits</option>@endif</select></label>
<label>OpenAI key ({{ $openaiConfigured?'configured':'not configured' }})<input type="password" name="openai_key" autocomplete="new-password"></label>
<h3>Azure Speech setup</h3><p>In <a href="https://portal.azure.com/" target="_blank" rel="noopener noreferrer">Azure Portal</a>, create a Speech resource, open Keys and Endpoint, and copy Key 1 or Key 2 and its resource region (for example uksouth). Save these fields, then test the connection. The key stays encrypted; never paste it into support messages.</p><label>Azure Speech key ({{ $speechConfigured?'configured':'not configured' }})<input type="password" name="speech_key" autocomplete="new-password"></label>
<label>Azure region<input name="speech_region" value="{{ $speechRegion }}" placeholder="uksouth"></label>
<label>Nepali narration voice<select name="speech_voice"><option value="ne-NP-HemkalaNeural" @selected($speechVoice==='ne-NP-HemkalaNeural')>Hemkala (female)</option><option value="ne-NP-SagarNeural" @selected($speechVoice==='ne-NP-SagarNeural')>Sagar (male)</option></select></label><label>British English narration voice<select name="speech_voice_en">@foreach(\App\Editorial\Narration::VOICES['en'] as $id=>$label)<option value="{{ $id }}" @selected($speechVoiceEn===$id)>{{ $label }}</option>@endforeach
</select></label><p class="muted">Both languages use the same Azure Speech resource. Changing a voice applies to new generations; regenerate an existing narration if needed.</p><label><input type="checkbox" name="clear_openai" value="1"> Remove OpenAI key</label><label><input type="checkbox" name="clear_speech" value="1"> Remove Azure key</label><button class="button">Save settings</button></form>@if($licence->ai_mode==='byok')<form method="post" action="{{ route('billing.speech.test') }}">@csrf<button class="button secondary" @disabled(!$speechConfigured)>Test Azure Speech connection</button></form><small class="muted">Tests the saved key, region and both selected voices without generating audio.</small>@endif
</div>
<div class="card"><h2>Order history (not tax invoices)</h2><div class="table-scroll" role="region" aria-label="Order history" tabindex="0"><table><thead><tr><th>Reference</th><th>Purpose</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody>@forelse($orders as $order)<tr><td>{{ $order->reference }}</td><td>{{ $order->purpose }} {{ $order->period }}</td><td>{{ $order->currency }} {{ number_format($order->amount_minor/100,2) }}</td><td>{{ $order->status }}</td><td>{{ $order->created_at }}</td></tr>@empty<tr><td colspan="5">No orders</td></tr>@endforelse
</tbody></table></div>{{ $orders->links() }}</div>
@endsection
