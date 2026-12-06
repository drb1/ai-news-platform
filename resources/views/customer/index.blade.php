@extends('customer.layout')
@section('content')
<h1>My services</h1>
<section class="card"><h2>CMS licences</h2>@forelse($licenses as $l)<p>{{ $l->name }} · {{ $l->kind }} · {{ $l->status }} · {{ $l->ends_at ?? 'No end date recorded' }}</p>@empty<p>No linked CMS licences.</p>@endforelse
@foreach($sites as $s)<p>{{ $s->name }} — {{ $s->domain }} · {{ $s->remote_server_id ? 'Independent installation' : ($s->active ? 'Integrated / active' : 'Integrated / inactive') }}</p>@endforeach {{ $sites->links() }}</section>
<section class="card"><h2>VPS services</h2>@forelse($allocations as $v)<p>{{ $v->label }} (#{{ $v->id }}) · {{ $v->state }} · {{ $v->cpu }} vCPU · {{ $v->ram_mib }} MiB RAM · {{ $v->disk_gib }} GiB · £{{ number_format($v->monthly_price_pence/100,2) }}/month equivalent</p>@empty<p>No linked VPS allocations.</p>@endforelse {{ $allocations->links() }}<p><a href="{{ route('platform.customer.tickets') }}">Request a service change</a>. Requests never directly resize or terminate a server.</p></section>
@foreach(['shared'=>$shared,'vps'=>$vps] as $kind=>$list)
<section class="card"><h2>{{ $kind==='shared'?'Publisher hosting':'Dedicated VPS' }} statements</h2>
@forelse($list as $i)<div><p>#{{ $i->id }} · {{ $i->period_start }} – {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }} · <a href="{{ route('platform.customer.statement',[$kind,$i->id]) }}">Printable statement</a> · <a href="{{ route('platform.customer.statement',['kind'=>$kind,'invoice'=>$i->id,'download'=>1]) }}">Download HTML</a> · <a href="{{ route('platform.customer.statement',['kind'=>$kind,'invoice'=>$i->id,'pdf'=>1]) }}">Download PDF</a></p>
@if($i->state==='open' && app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.customer.checkout',[$kind,$i->id]) }}">@csrf<button>{{ app(\App\Hosting\HostingPayments::class)->mode()==='test'?'Test checkout':'Pay securely with Stripe' }}</button></form>@endif</div>@empty<p>No statements.</p>@endforelse {{ $list->links() }}</section>
@endforeach
@endsection
