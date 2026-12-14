@if($launchBundles->isNotEmpty())
<div class="managed-pricing" data-pricing>
 <div class="pricing-controls" data-pricing-controls hidden>
  <fieldset><legend>Billing period</legend><div class="choice-group"><label><input type="radio" name="marketing-period" value="monthly" checked><span>Monthly</span></label><label><input type="radio" name="marketing-period" value="annual"><span>Annual</span></label></div></fieldset>
  <fieldset><legend>Market</legend><div class="choice-group"><label><input type="radio" name="marketing-market" value="GBP" checked><span>International · GBP</span></label><label><input type="radio" name="marketing-market" value="NPR"><span>Nepal · NPR</span></label></div></fieldset>
 </div>
 <p class="pricing-context" data-pricing-context hidden aria-live="polite">Monthly managed publishing prices in GBP.</p>
 <div class="pricing-grid managed-grid">
 @foreach($launchBundles as $bundle)
 <article class="pricing-card managed-card{{ $bundle['tier']==='professional'?' featured-plan':'' }}" data-reveal data-managed-tier="{{ $bundle['tier'] }}">
  <p class="eyebrow">{{ ['starter'=>'Independent publishers','professional'=>'Growing newsrooms','business'=>'High-volume publishers'][$bundle['tier']]??'Managed publishing' }}</p>
  <h3>{{ $bundle['name'] }}</h3>
  <p class="plan-intro">{{ ['starter'=>'Everything you need to launch.','professional'=>'More room to grow your editorial team.','business'=>'More storage and AI for busy newsrooms.'][$bundle['tier']]??'A managed publishing package.' }}</p>
  <div class="dynamic-prices">
  @foreach(['GBP','NPR'] as $currency)
   @foreach(['monthly','annual'] as $period)
   @php
    $value = $currency==='GBP' ? $bundle[$period]/100 : $bundle[$period==='monthly'?'npr':'npr_annual'];
    $monthlyEquivalent = $period==='annual' ? $value/12 : $value;
   @endphp
   <div data-price-market="{{ $currency }}" data-price-period="{{ $period }}" class="price-option">
    <p class="price">{{ $currency==='GBP'?'£':'NPR ' }}{{ number_format($monthlyEquivalent,2) }} <small>/ month{{ $period==='annual'?' equivalent':'' }}</small></p>
    <p class="price-note">@if($period==='annual'){{ $currency==='GBP'?'£':'NPR ' }}{{ number_format($value,2) }} billed annually @else Billed monthly @endif @if($currency==='NPR') · reviewed quote @endif</p>
   </div>
   @endforeach
  @endforeach
  </div>
  <div class="plan-numbers"><div><strong>{{ $bundle['plan']->editor_limit }}</strong><small>staff seats</small></div><div><strong>{{ $bundle['storage'] }} GiB</strong><small>{{ ($bundle['storage_type']??'local')==='cloud'?'cloud':'local' }} media storage</small></div></div>
  <ul class="plan-features"><li>One managed website</li><li>Structured content management</li><li>Managed hosting, HTTPS and backups</li><li>Industry features according to website category</li></ul>
  <details class="allowance-details"><summary>Daily included AI operations <span aria-hidden="true">+</span></summary><dl>@foreach($bundle['plan']->included_ai_daily as $kind=>$count)@if($count>0)<div><dt>{{ ucfirst(str_replace('_',' ',$kind)) }}</dt><dd>{{ $count }}</dd></div>@endif @endforeach</dl></details>
  @if($central)<a class="button {{ $bundle['tier']==='professional'?'':'secondary' }}" data-plan-link href="{{ route('platform.apply',[],false) }}?bundle={{ $bundle['tier'] }}">Choose {{ $bundle['name'] }} <span aria-hidden="true">↗</span></a>@endif
 </article>
 @endforeach
 </div>
 <div class="enterprise-band" data-reveal><div><p class="eyebrow">Enterprise</p><h3>Need something more tailored?</h3><p>Multiple publications, dedicated VPS, larger AI allowances and custom service terms.</p></div>@if($central)<a class="button secondary" href="{{ route('platform.apply',[],false) }}">Request a custom quote ↗</a>@endif</div>
</div>
@else
<div class="enterprise-band"><div><h3>Let's build your publishing package.</h3><p>Publishing licence, managed hosting, AI usage and migration options — discuss your requirements with our team.</p></div>@if($central)<a class="button" href="{{ route('platform.apply',[],false) }}">Request a quote ↗</a>@endif</div>
@endif
