@extends('platform.layout')
@section('title','Plans and pricing')
@section('content')
@php
 $featureNames=['cms'=>'News CMS','ai.editor'=>'AI writing assistant','ai.summary'=>'Article summaries','ai.translation'=>'Bilingual translation','ai.audio'=>'Audio news','ai.categorise'=>'Automatic categories','ai.seo'=>'SEO assistant','ai.duplicate'=>'Duplicate detection','ai.factcheck'=>'Fact-checking assistant','ai.social'=>'Social media assistant','ai.embedding'=>'Semantic search & recommendations','ai.moderation'=>'Comment moderation'];
@endphp
<h1>Plans &amp; pricing</h1>
<p class="muted">Manage software packages and catalogue prices. Each software plan is available as software only or software + managed hosting; the publisher setup automatically adds the selected hosting package price. Existing customer agreements are protected.</p>
<div class="workspace-actions">
    <a class="workspace-button" href="#new-plan">Create plan</a>
    @unless(config('remote.mode'))
        <a class="workspace-button secondary" href="{{ route('platform.hosting.commercial') }}">Manage hosting prices</a>
    @endunless
</div>
<section class="panel">
    <h2>Available plans</h2>
    @forelse($plans as $plan)
        @php
            $privateCustom=str_starts_with($plan->code,'private-custom-');
            $inUse=$plan->licences_count>0||$plan->billing_orders_count>0;
            $planPrices=$prices->where('plan_id',$plan->id);
        @endphp
        <article class="workspace-tile">
            <h3>{{ $plan->name }} <span class="workspace-status {{ $plan->active?'ready':'off' }}">{{ $privateCustom?'Private customer plan':($plan->active?'Available':'Retired') }}</span></h3>
            <p class="muted">{{ $plan->code }} · {{ $plan->licences_count }} assigned licence(s)</p>
            <p>{{ $plan->website_limit }} website(s) · {{ $plan->editor_limit }} editor(s)</p>
            <p>{{ collect($plan->features)->map(fn($feature)=>$featureNames[$feature]??$feature)->implode(', ') }}</p>
            @unless(config('remote.mode')||$privateCustom)
                <details @if($errors->any() && (string)old('editing_plan')===(string)$plan->id) open @endif>
                    <summary>Edit plan</summary>
                    @if($inUse)
                        <p class="muted">This plan has licences or billing orders. Saving creates a new version with the same catalogue prices and retires this version for new sales. Existing customers retain their original features and limits.</p>
                    @else
                        <p class="muted">This plan is unused and can be edited directly.</p>
                    @endif
                    <form method="post" action="{{ route('platform.plans.edit',$plan) }}">
                        @csrf
                        <input type="hidden" name="editing_plan" value="{{ $plan->id }}">
                        <div class="fields">
                            <label>Plan name<input name="name" value="{{ $plan->name }}" required maxlength="255"></label>
                            <label>Maximum websites<input type="number" name="website_limit" value="{{ $plan->website_limit }}" min="1" max="1000" required></label>
                            <label>Maximum editors<input type="number" name="editor_limit" value="{{ $plan->editor_limit }}" min="1" max="10000" required></label>
                        </div>
                        <fieldset>
                            <legend>Included features</legend>
                            <div class="fields">
                                @foreach($features as $feature)
                                    <label class="check"><input type="checkbox" name="features[]" value="{{ $feature }}" @checked(in_array($feature,$plan->features,true))>{{ $featureNames[$feature]??$feature }}</label>
                                @endforeach
                            </div>
                            <small>News CMS is required.</small>
                        </fieldset>
                        @php $planForAllowance=$plan; @endphp
<fieldset><legend>Managed AI: daily included operations</legend>
<label>Billing policy<select name="managed_ai_allowances"><option value="0">Legacy / no included allowance policy</option><option value="1" @selected(isset($planForAllowance) && $planForAllowance->included_ai_daily!==null)>Included allowance then prepaid wallet</option></select></label>
<div class="fields">@foreach(\App\Billing\IncludedAiAllowance::KINDS as $kind)
<label>{{ ucfirst($kind) }} per day<input name="included_ai_daily[{{ $kind }}]" type="number" min="0" max="1000" value="{{ $planForAllowance?->included_ai_daily[$kind]??0 }}" required></label>
@endforeach</div><small>Organisation-wide, resets daily; historical archive work is paid separately. Positive allowances require the corresponding AI feature. Existing customer plans retain their original policy when versioned.</small></fieldset>
                        <button>{{ $inUse?'Save new version':'Save changes' }}</button>
                    </form>
                </details>
            @endunless
            @if($privateCustom)
                <p class="muted">Agreed price is stored on the publisher record. This private plan cannot be published or edited as a catalogue plan.</p>
            @else
            <details>
                <summary>Prices ({{ $planPrices->count() }})</summary>
                <p class="muted">Catalogue prices are for future purchases, not changes to existing payments.</p>
                @forelse($planPrices as $price)
                    <form method="post" action="{{ route('platform.prices.save',$plan) }}">
                        @csrf
                        <input type="hidden" name="currency" value="{{ $price->currency }}">
                        <input type="hidden" name="period" value="{{ $price->period }}">
                        <div class="fields">
                            <label>{{ $price->currency }} · {{ ucfirst($price->period) }}
                                <input name="amount_major" type="number" min="0" max="10000000" step="0.01" value="{{ number_format($price->amount_minor/100,2,'.','') }}" required>
                            </label>
                        </div>
                        <button class="secondary">Save price</button>
                    </form>
                @empty
                    <p>No prices configured.</p>
                @endforelse
                <details>
                    <summary>Add a currency or billing period</summary>
                    <form method="post" action="{{ route('platform.prices.save',$plan) }}">
                        @csrf
                        <div class="fields">
                            <label>Currency<select name="currency">
                                @foreach(['GBP','NPR','USD','AUD','EUR'] as $currency)
                                    <option>{{ $currency }}</option>
                                @endforeach
                            </select></label>
                            <label>Billing period<select name="period"><option value="monthly">Monthly</option><option value="annual">Annual</option><option value="lifetime">Lifetime</option></select></label>
                            <label>Price<input type="number" name="amount_major" min="0" max="10000000" step="0.01" placeholder="149.00" required></label>
                        </div>
                        <button>Save price</button>
                    </form>
                </details>
            </details>
            <form method="post" action="{{ route('platform.plans.status',$plan) }}">
                @csrf
                <input type="hidden" name="active" value="{{ $plan->active?0:1 }}">
                <button class="secondary">{{ $plan->active?'Retire plan':'Reopen plan' }}</button>
            </form>
            @endif
        </article>
    @empty
        <p>No plans yet. Create your first software package below.</p>
    @endforelse
    {{ $plans->links() }}
</section>
<section class="panel" id="new-plan">
    <h2>Create plan</h2>
    <form method="post" action="{{ route('platform.plans.create') }}">
        @csrf
        <div class="fields">
            <label>Plan name<input name="name" required></label>
            <label>Unique code<input name="code" required></label>
            <label>Maximum websites<input type="number" name="website_limit" min="1" value="1" required></label>
            <label>Maximum editors<input type="number" name="editor_limit" min="1" value="2" required></label>
        </div>
        <fieldset>
            <legend>Included features</legend>
            <div class="fields">
                @foreach($features as $feature)
                    <label class="check"><input type="checkbox" name="features[]" value="{{ $feature }}" @checked($feature==='cms')>{{ $featureNames[$feature]??$feature }}</label>
                @endforeach
            </div>
        </fieldset>
        @php $planForAllowance=null; @endphp
<fieldset><legend>Managed AI: daily included operations</legend>
<label>Billing policy<select name="managed_ai_allowances"><option value="0">Legacy / no included allowance policy</option><option value="1" @selected(isset($planForAllowance) && $planForAllowance->included_ai_daily!==null)>Included allowance then prepaid wallet</option></select></label>
<div class="fields">@foreach(\App\Billing\IncludedAiAllowance::KINDS as $kind)
<label>{{ ucfirst($kind) }} per day<input name="included_ai_daily[{{ $kind }}]" type="number" min="0" max="1000" value="{{ $planForAllowance?->included_ai_daily[$kind]??0 }}" required></label>
@endforeach</div><small>Organisation-wide, resets daily; historical archive work is paid separately. Positive allowances require the corresponding AI feature. Existing customer plans retain their original policy when versioned.</small></fieldset>
        <button>Create plan</button>
    </form>
</section>
@endsection
