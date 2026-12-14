@if($launchBundles->isNotEmpty())
<div class="catalogue-group">
<h3 class="group-title">Managed publishing plans</h3>
<p class="group-description">One website, bilingual publishing, managed media storage, standard backups and daily AI allowances. Additional AI uses prepaid credits. Setup and taxes are separate where applicable.</p>
<div class="pricing-grid plan-grid">
@foreach($launchBundles as $bundle)
<article class="pricing-card plan-card">
<p class="eyebrow">{{ $bundle['tier']==='professional'?'For growing newsrooms':'Managed publishing' }}</p>
<h3>{{ $bundle['name'] }}</h3>
<p class="price">£{{ number_format($bundle['monthly']/100,2) }} <small>/ month</small></p>
<p>£{{ number_format($bundle['annual']/100,2) }} billed annually</p>
<p>Regional Nepal quote: NPR {{ number_format($bundle['npr']) }}/month or NPR {{ number_format($bundle['npr_annual']) }}/year (reviewed setup; no NPR online checkout).</p>
<ul class="plan-features"><li>{{ $bundle['plan']->editor_limit }} staff seats</li><li>{{ $bundle['storage'] }} GiB managed {{ ($bundle['storage_type']??'local')==='cloud'?'cloud':'local' }} media storage</li>
@foreach($bundle['plan']->included_ai_daily as $kind=>$count)
@if($count>0)<li>{{ $count }} {{ str_replace('_',' ',$kind) }} operations/day</li>@endif
@endforeach
</ul>
<p>Unused daily allowances do not roll over. Purchased credits are separate.</p>
@if($customerCatalogue ?? false)
<a href="{{ route('platform.customer.catalogue',['price'=>$bundle['prices']['monthly']->id,'hosting'=>$bundle['hosting']->id,'hosting_interval'=>'monthly']) }}">Review monthly package</a> ·
<a href="{{ route('platform.customer.catalogue',['price'=>$bundle['prices']['annual']->id,'hosting'=>$bundle['hosting']->id,'hosting_interval'=>'annual']) }}">Review annual package</a>
@else
<a class="button" href="{{ route('platform.apply',[],false) }}?bundle={{ $bundle['tier'] }}">Discuss this package</a>
@endif
</article>
@endforeach
<article class="pricing-card"><p class="eyebrow">Media groups</p><h3>Enterprise</h3><p class="price quote">Custom quote</p><p>Multiple publications, dedicated infrastructure, custom AI limits and support terms, subject to review.</p>
@if(!($customerCatalogue ?? false))<a class="button secondary" href="{{ route('platform.apply',[],false) }}">Discuss enterprise</a>@endif
</article>
</div>
</div>
@endif
