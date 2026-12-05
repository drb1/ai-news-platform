@extends('platform.layout')
@section('title','Hosting operations')
@section('content')
@if(session('hosting_checkout_url'))<p><a href="{{ session('hosting_checkout_url') }}" rel="noopener noreferrer" target="_blank">Open secure Stripe checkout link</a> — copy the link for the customer.</p>@endif

<h1>Hosting operations</h1>
<p>Dedicated VPS charges are separate from shared publisher contracts. Recurring statements do not debit customer cards, and are not tax invoices.</p>
<section class="card"><h2>Confirmed VPS billing schedules</h2>
@foreach($allocations as $a)
<details><summary>{{ $a->label }} · £{{ number_format($a->monthly_price_pence/100,2) }}/month equivalent · {{ $a->billing_interval }}</summary>
<form method="post" action="{{ route('platform.hosting.vps.schedule',$a->id) }}">@csrf
<label>Interval <select name="billing_interval"><option value="monthly" @selected($a->billing_interval==='monthly')>Monthly</option><option value="annual" @selected($a->billing_interval==='annual')>Annual</option></select></label>
<label>Next period starts (empty pauses billing) <input type="date" name="next_bill_on" value="{{ $a->next_bill_on }}"></label><button>Save billing schedule</button></form></details>
@endforeach
{{ $allocations->links() }}</section>
<section class="card"><h2>Dedicated VPS statements</h2>
@foreach($invoices as $i)<p>{{ $i->label }} · #{{ $i->id }} · {{ $i->period_start }} to {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }}</p>
@if($i->state==='open')@if(app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.hosting.payment.checkout',['kind'=>'vps','invoice'=>$i->id]) }}">@csrf<label><input type="checkbox" name="confirmed" value="1" required> Create a {{ app(\App\Hosting\HostingPayments::class)->mode() }} Stripe payment link for this statement</label><button>Generate checkout link</button></form>@endif<form method="post" action="{{ route('platform.hosting.vps.paid',$i->id) }}">@csrf<label>External reference <input name="reference" maxlength="150" required></label><label><input type="checkbox" name="confirmed" value="1" required> Payment independently reconciled</label><button>Record payment</button></form>@endif
@endforeach
{{ $invoices->links() }}</section>
<section class="card"><h2>Open infrastructure alerts</h2><p>Scheduled central and remote heartbeat checks. No public uptime probe or automatic remediation.</p>
@forelse($alerts as $a)<p><strong>{{ $a->severity }} · {{ $a->scope }}</strong> — {{ $a->message }} · Last seen {{ $a->last_seen_at }}</p>@empty<p>No open recorded alerts. This is not an uptime guarantee.</p>@endforelse
{{ $alerts->links() }}</section>
@endsection
