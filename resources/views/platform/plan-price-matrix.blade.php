<div class="plan-price-matrix">
@foreach($group['currencies'] as $currency=>$periodPrices)
<div class="currency-prices">
<span class="currency-label">{{ $currency }}</span>
<dl>
@foreach(\App\Commercial\PublicPlanCatalogue::PERIODS as $period=>$label)
@if($price=$periodPrices->get($period))
<div><dt>{{ $label }}</dt><dd>{{ $currency }} {{ number_format($price->amount_minor/100,2) }}</dd></div>
@endif
@endforeach
</dl>
</div>
@endforeach
</div>
