@extends('platform.layout')
@section('title','Hosting operations')
@section('content')
<p>Changing a dedicated VPS billing schedule revokes its existing recurring payment authorisations. Customers must approve the revised schedule.</p>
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
<section class="card"><h2>Payment reconciliation</h2><p>Verify existing Stripe attempts; never blindly create a second charge.</p>
@foreach($attempts as $a)<details><summary>#{{ $a->id }} · {{ $a->kind }} statement {{ $a->invoice_id }} · {{ $a->test_mode?'Test':'Live' }} · {{ $a->method }} · {{ $a->state }}</summary><p>Reference {{ $a->reference }} · £{{ number_format($a->amount_pence/100,2) }}</p><form method="post" action="{{ route('platform.hosting.payment.reconcile',$a->id) }}">@csrf<label>Exact Checkout session or PaymentIntent ID (required when unknown) <input name="session" maxlength="255" value="{{ $a->method==='autopay'?$a->stripe_payment:$a->stripe_session }}"></label><label><input type="checkbox" name="confirmed" value="1" required> Verify session against Stripe</label><button>Reconcile</button></form></details>@endforeach {{ $attempts->links() }}</section>
<section class="card"><h2>Central resource history (last 24 hours)</h2><p>15-minute samples; missing samples mean unknown, not uptime.</p><div class="table-scroll" tabindex="0" role="region" aria-label="Central resource history"><table><thead><tr><th>Sample UTC</th><th>Disk free</th><th>Container memory</th><th>DB</th><th>Queue failed</th></tr></thead><tbody>@foreach($samples as $m)<tr><td>{{ $m->sampled_at }}</td><td>{{ $m->disk_free===null?'Unknown':number_format($m->disk_free/1073741824,2).' GiB' }} @if($m->disk_total>0 && $m->disk_free!==null)<meter min="0" max="100" value="{{ min(100,max(0,100*(1-$m->disk_free/$m->disk_total))) }}"></meter>@endif</td><td>{{ $m->memory_current===null?'Unknown':number_format($m->memory_current/1048576).' MiB' }}</td><td>{{ $m->database_healthy===null?'Unknown':($m->database_healthy?'Healthy':'Failed') }}</td><td>{{ $m->queue_failed ?? 'Unknown' }}</td></tr>@endforeach</tbody></table></div></section>
<section class="card"><h2>Backup and restore evidence</h2><p>Host operator records encrypted backup and isolated restore checks. This dashboard never restores or deletes live data.</p>@forelse($backups as $b)<p>{{ $b->archive }} · {{ number_format($b->bytes/1048576,1) }} MiB · {{ $b->offsite_verified?'Off-site verified':'Local only' }} · Restore check {{ $b->restore_verified_at ?? 'pending' }}</p>@empty<p>No backup evidence recorded.</p>@endforelse {{ $backups->links() }}</section>
@endsection
