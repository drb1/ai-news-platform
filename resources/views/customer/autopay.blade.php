@extends('customer.layout')
@section('content')
<h1>Automatic payments</h1><p>Optional fixed-price authorisation for each eligible future hosting or combined publishing subscription. Stripe stores card details. Revoking stops future payment submissions, but cannot cancel a payment already submitted. Missed, declined or uncertain payments require review. Price or interval changes require a new authorisation. No arrears are automatically collected.</p>
@if($mode)<section class="card"><h2>{{ $mode==='test'?'Test mode — no actual statement settlement':'Authorise future payments' }}</h2>
@foreach(['shared'=>$shared,'vps'=>$vps,'package'=>$packages] as $kind=>$services)
@foreach($services as $s)
@php($amount=app(\App\Hosting\HostingAutopay::class)->amount($s))
@if($s->next_bill_on>now('UTC')->toDateString())
<form method="post" action="{{ route('platform.customer.autopay.setup') }}">@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="service" value="{{ $s->id }}"><input type="hidden" name="amount" value="{{ $amount }}"><input type="hidden" name="interval" value="{{ $s->billing_interval }}"><input type="hidden" name="first_period" value="{{ $s->next_bill_on }}">
<p>{{ $kind==='shared'?'Publisher hosting contract #'.$s->id:$s->label }} · £{{ number_format($amount/100,2) }} / {{ $s->billing_interval }} · First eligible period {{ $s->next_bill_on }}</p>
<label><input type="checkbox" name="consent" value="1" required> I authorise {{ config('lnn.platform_name') }} to charge my saved card £{{ number_format($amount/100,2) }} each {{ $s->billing_interval==='annual'?'year':'month' }} for this service on its billing date until I revoke authorisation, subject to unchanged terms. {{ $mode==='test'?'This is a simulated test payment.':'' }}</label><button>Set up card securely with Stripe</button></form>
@endif
@endforeach
@endforeach</section>@else<p>New automatic payment setup is disabled.</p>@endif
<section class="card"><h2>My authorisations</h2>
@forelse($mandates as $m)<p>#{{ $m->id }} · {{ $m->kind }} #{{ $m->service_id }} · £{{ number_format($m->amount_pence/100,2) }}/{{ $m->interval }} · {{ $m->test_mode?'Test':'Live' }} · {{ $m->state }}</p>
@if($m->state==='awaiting')<form method="post" action="{{ route('platform.customer.autopay.finish',$m->id) }}">@csrf<button>Verify completed Stripe setup</button></form>@endif
@if(in_array($m->state,['creating','awaiting','active'],true))<form method="post" action="{{ route('platform.customer.autopay.revoke',$m->id) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Disable future automatic payment submissions</label><button>Revoke authorisation</button></form>@endif
@empty<p>No authorisations.</p>@endforelse {{ $mandates->links() }}</section>
@endsection
