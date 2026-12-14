@extends('platform.layout')
@section('title','Publishers')
@section('content')
<h1>Publishers</h1><p class="muted">Manage existing publishers or set up a new website.</p>@unless(config('remote.mode'))<div class="workspace-actions"><a class="workspace-button" href="#new-publisher">Add publisher</a></div>@endunless
<section class="panel"><form method="get" action="{{ route('platform.organisations') }}" class="inline"><label>Search publishers<input name="q" maxlength="100" value="{{ $q }}"></label><button>Search</button></form>
<div class="table-scroll"><table><thead><tr><th>Publisher</th><th>Licence</th><th>Plan</th><th>Websites</th></tr></thead><tbody>@forelse($organisations as $org)<tr><td><a href="{{ route('platform.organisation',$org) }}">{{ $org->name }}</a><small>{{ $org->slug }}</small></td><td>{{ $org->licence?->kind ?? 'None' }} / {{ $org->licence?->isActive() ? 'Active' : 'Inactive' }}</td><td>{{ $org->licence?->plan?->name ?? '—' }}</td><td>{{ $org->websites_count }}</td></tr>@empty<tr><td colspan="4">No matching publishers.</td></tr>@endforelse
</tbody></table></div>{{ $organisations->links() }}</section>

@unless(config('remote.mode'))
<section class="panel" id="new-publisher">
    <h2>Create publisher</h2>
@if($packageOrder)<p><strong>Approved order #{{ $packageOrder->id }} — {{ $packageQuote['package'] }}</strong>. The approved package is enforced on the server. Complete DNS, server and owner setup before launch.</p>@endif
    <p class="muted">Enter the publisher details, choose a software plan and decide whether we provide hosting.</p>
    <form method="post" enctype="multipart/form-data" action="{{ route('platform.organisations.create') }}" data-publisher-setup @if($packageOrder) data-approved-package @endif>
        @csrf
        @if($packageOrder)<input type="hidden" name="package_order_id" value="{{ $packageOrder->id }}"><label>Verified payment or agreed billing terms<textarea name="package_payment_note" maxlength="1000" required>{{ old('package_payment_note') }}</textarea></label><label><input type="checkbox" name="package_confirmed" value="1" required> Confirm payment or agreed billing terms were independently checked. No charge is collected here.</label>@endif
        <fieldset>
            <legend>1. Publisher details</legend>
            <label>Website category<select name="website_type">@foreach(\App\Cms\WebsiteTypes::LABELS as $key=>$label)<option value="{{ $key }}" @selected(old('website_type','news')===$key)>{{ $label }}</option>@endforeach</select><small>Non-news categories use the central website workspace. Existing news publishers are unchanged.</small></label>
            <div class="fields">
                <label>Publisher name<input name="name" value="{{ old('name',$packageDetails['name']??'') }}" required maxlength="255" placeholder="London Nepal News"></label>
                <label>Website domain (optional for managed hosting)
                    <input name="domain" value="{{ old('domain',$packageDetails['domain']??'') }}" placeholder="news.example.com" data-publisher-domain>
                    <small>{{ config('lnn.publisher_base_domain')?'Leave blank to use a temporary platform subdomain.':'Enter a custom domain.' }}</small>
                </label>
            </div>
        </fieldset>
        <fieldset>
            <legend>2. Choose a plan</legend>
            <label>Software plan
                <select name="plan_id" required data-software-plan>
                    <option value="">Select a software plan</option>
                    @foreach($plans as $plan)
                        <option value="{{ $plan->id }}" @selected((string)old('plan_id',$packageQuote['plan_id']??null)===(string)$plan->id)>{{ $plan->name }} — {{ $plan->website_limit }} website(s), {{ $plan->editor_limit }} editor(s)</option>
                    @endforeach
                    <option value="custom" @selected(old('plan_id')==='custom')>Custom — agreed price and features</option>
                </select>
                @if($plans->isEmpty())<small><a href="{{ route('platform.plans') }}">Create a standard software plan</a></small>@endif
            </label>
            <div data-custom-plan class="workspace-tile">
                <h3>Custom software package</h3>
                <p class="muted">These terms belong only to this publisher, not the public catalogue.</p>
                <div class="fields">
                    <label>Package name<input name="custom_name" value="{{ old('custom_name','Custom') }}" maxlength="150" data-custom-required></label>
                    <label>Maximum websites<input name="custom_website_limit" type="number" min="1" max="1000" value="{{ old('custom_website_limit',1) }}" data-custom-required></label>
                    <label>Maximum editors<input name="custom_editor_limit" type="number" min="1" max="10000" value="{{ old('custom_editor_limit',10) }}" data-custom-required></label>
                    <label data-custom-price-label>Agreed software price (selected currency and billing period)<input name="custom_software_price" type="number" min="0.01" max="9999999.99" step="0.01" value="{{ old('custom_software_price') }}" data-custom-price></label>
                </div>
                @php
                    $featureLabels=['cms'=>'News CMS','ai.editor'=>'AI writing assistant','ai.summary'=>'Article summaries','ai.translation'=>'Bilingual translation','ai.audio'=>'Audio news','ai.categorise'=>'Automatic categories','ai.seo'=>'SEO assistant','ai.duplicate'=>'Duplicate detection','ai.factcheck'=>'Fact-checking assistant','ai.social'=>'Social media assistant','ai.embedding'=>'Semantic search & recommendations','ai.moderation'=>'Comment moderation'];
                @endphp
                <div class="fields">
                    @foreach($customFeatures as $feature)
                        <label class="check"><input type="checkbox" name="custom_features[]" value="{{ $feature }}" @checked(in_array($feature,(array)old('custom_features',$customFeatures),true))>{{ $featureLabels[$feature]??$feature }}</label>
                    @endforeach
                </div>
            </div>
            <div class="workspace-grid">
                <label class="workspace-tile"><input type="radio" name="offer_type" value="managed_hosting" @checked(old('offer_type',$packageOrder?($packageQuote['hosting']?'managed_hosting':'software_only'):'managed_hosting')==='managed_hosting') required><span><strong>Software + hosting</strong><small>We host and manage the website. Hosting is billed separately from the software.</small></span></label>
                <label class="workspace-tile"><input type="radio" name="offer_type" value="software_only" @checked(old('offer_type',$packageOrder&&!$packageQuote['hosting']?'software_only':null)==='software_only') required><span><strong>Software only</strong><small>The publisher uses its own registered server. No hosting fee.</small></span></label>
            </div>
            <div class="fields">
                <label>Software billing
                    <select name="software_period" data-software-period>
                        @foreach(['lifetime'=>'Lifetime — one-time payment','monthly'=>'Monthly licence','annual'=>'Annual licence','complimentary'=>'Complimentary licence'] as $period=>$label)
                            <option value="{{ $period }}" @selected(old('software_period',$packageQuote['software_period']??'lifetime')===$period)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small>Monthly and annual licences start today and expire after the selected term. Renew them manually when agreed.</small>
                </label>
                <label>Currency
                    <select name="software_currency" data-software-currency>
                        @foreach(['GBP','NPR','USD','AUD','EUR'] as $currency)
                            <option value="{{ $currency }}" @selected(old('software_currency',$packageQuote['currency']??'GBP')===$currency)>{{ $currency }}</option>
                        @endforeach
                    </select>
                    <small>Managed hosting is priced in GBP.</small>
                </label>
            </div>
            <div data-hosting-fields>
                <div class="fields">
                    <label>Hosting package
                        <select name="hosting_package_id" data-hosting-package>
                            <option value="">Select hosting package</option>
                            @foreach($hostingPackages as $package)
                                <option value="{{ $package->id }}" data-price="{{ $package->price_pence }}" @selected((string)old('hosting_package_id',$packageQuote['hosting']['id']??null)===(string)$package->id)>{{ $package->name }} — £{{ number_format($package->price_pence/100,2) }}/month</option>
                            @endforeach
                            <option value="custom" @selected(old('hosting_package_id')==='custom')>Custom hosting — agreed monthly price</option>
                        </select>
                        @if($hostingPackages->isEmpty())<small><a href="{{ route('platform.hosting.commercial') }}">Create a standard hosting package</a></small>@endif
                    </label>
                    <label>Hosting billing
                        <select name="hosting_billing_interval" data-hosting-interval>
                            <option value="monthly" @selected(old('hosting_billing_interval',$packageQuote['hosting']['interval']??'monthly')==='monthly')>Monthly</option>
                            <option value="annual" @selected(old('hosting_billing_interval',$packageQuote['hosting']['interval']??null)==='annual')>Annual</option>
                        </select>
                    </label>
                    <label>Start hosting billing (optional)<input type="date" name="hosting_start_on" min="{{ now()->toDateString() }}" value="{{ old('hosting_start_on') }}"><small>Leave blank until you agree the start date with the publisher.</small></label>
                </div>
                <div data-custom-hosting class="fields">
                    <label>Agreed monthly hosting price (£)<input name="custom_hosting_price" type="number" min="0" max="99999.99" step="0.01" value="{{ old('custom_hosting_price') }}" data-custom-hosting-price></label>
                    <label>Storage warning (GiB, optional)<input name="custom_storage_warning" type="number" min="1" max="100000" value="{{ old('custom_storage_warning') }}"></label>
@include('platform.storage-policy-fields',['storagePolicy'=>null])
                </div>
            </div>
            <div data-remote-fields>
                <label>Publisher's own server
                    <select name="remote_server_id" data-remote-server>
                        <option value="">Select registered server</option>
                        @foreach($remoteServers as $server)
                            <option value="{{ $server->id }}" @selected((string)old('remote_server_id')===(string)$server->id)>{{ $server->name }}</option>
                        @endforeach
                    </select>
                    <small>Software-only installations require a registered, unassigned <a href="{{ route('platform.remote.index') }}">dedicated server</a>.</small>
                </label>
            </div>
            <div class="workspace-tile" data-price-summary aria-live="polite">
                <h3>Price summary</h3>
                <ul class="workspace-checklist">
                    <li>Software <strong data-price-software>Choose a plan</strong></li>
                    <li data-price-hosting-row>Hosting <strong data-price-hosting>Choose hosting</strong></li>
                    <li>First licence and hosting period <strong data-price-total>—</strong></li>
                    <li>Ongoing charges <strong data-price-recurring>—</strong></li>
                </ul>
                <p class="muted">These are the selected or agreed prices, not a payment request. Software licences are manually granted and renewed; only an agreed hosting start date schedules hosting statements.</p>
                <p data-price-message role="status"></p>
            </div>
            @foreach($offerPrices as $price)
                <span hidden data-catalogue-price data-plan="{{ $price->plan_id }}" data-currency="{{ $price->currency }}" data-period="{{ $price->period }}" data-amount="{{ $price->amount_minor }}"></span>
            @endforeach
        </fieldset>
        <details @if($errors->any()) open @endif>
            <summary>3. Customer and publisher owner (optional)</summary>
            @if($packageOrder)<p class="muted">The approved order's customer email is the owner email; it is filled automatically if left blank.</p>@endif
            @include('platform.owner-fields',['optional'=>true])
        </details>
        <details @if($errors->any()) open @endif>
            <summary>Branding and advanced settings (optional)</summary>
            <label>Custom publisher slug<input name="slug" value="{{ old('slug',$packageDetails['slug']??'') }}" placeholder="Generated automatically from the name"><small>Used for the temporary website address. Use a unique DNS-compatible name.</small></label>
            @include('platform.branding-fields',['brand'=>null])
            <label>Initial media storage<select name="media_storage_mode"><option value="default" @selected(old('media_storage_mode','default')==='default')>Deployment default</option><option value="local" @selected(old('media_storage_mode')==='local')>Local private storage</option></select></label>
            <label>AI service<select name="ai_service"><option value="disabled" @selected(old('ai_service',($packageQuote['included_ai_daily']??null)!==null?'gateway':'disabled')==='disabled')>Disabled until configured</option><option value="byok" @selected(old('ai_service')==='byok')>Publisher's own keys</option><option value="gateway" @selected(old('ai_service',($packageQuote['included_ai_daily']??null)!==null?'gateway':null)==='gateway')>Central AI service</option></select></label>
            <div class="fields"><label>Daily AI units<input type="number" name="daily_units" min="0" max="100000" value="{{ old('daily_units',0) }}"></label><label>Monthly AI units<input type="number" name="monthly_units" min="0" max="1000000" value="{{ old('monthly_units',0) }}"></label></div>
        </details>
        <div class="workspace-actions"><button type="submit">Create publisher</button><small>Website starts inactive. Activate after DNS and HTTPS setup.</small></div>
    </form>
</section>
<script src="/js/publisher-setup.js?v=3" defer></script>
@endunless
@endsection
