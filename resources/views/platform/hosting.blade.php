@extends('platform.layout')
@section('title','Hosting management')
@section('content')
<h1>Hosting &amp; quotas</h1>@if(request()->integer('website')>0)<p><a href="{{ route('platform.hosting.index') }}">View all publishers and infrastructure</a> · Showing selected publisher</p>@endif
<p>Track shared publisher hosting, client-owned installations and independent VPS resale in one place. Capacity and supplier references are manually reconciled; this page never orders, resizes or terminates provider infrastructure.</p>
<p>Monthly supplier cost: £{{ number_format($poolCost/100,2) }} · Scheduled integrated hosting charges: £{{ number_format($sharedRevenue/100,2) }} · Confirmed resale charges: £{{ number_format($resaleRevenue/100,2) }} · Estimated infrastructure contribution: £{{ number_format(($sharedRevenue+$resaleRevenue-$poolCost)/100,2) }}. Not collected revenue or profit; excludes labour, tax and other costs.</p>
<details @if($errors->any()) open @endif><summary>Advanced infrastructure: resource pools and allocations</summary><section class="card">
<h2>Register a purchased resource pool</h2>
<form method="post" action="{{ route('platform.hosting.pool.create') }}">
@csrf
@include('platform.hosting-pool-fields',['p'=>null])
<button>Record pool</button>
</form>
</section>
@foreach($pools as $pool)
<section class="card">
<h2>{{ $pool->name }} — {{ $pool->provider }}</h2>
<p>Reserved and confirmed capacity: {{ $used[$pool->id]['cpu'] }} / {{ $pool->cpu }} vCPU · {{ $used[$pool->id]['ram_mib'] }} / {{ $pool->ram_mib }} MiB RAM · {{ $used[$pool->id]['disk_gib'] }} / {{ $pool->disk_gib }} GiB disk · {{ $used[$pool->id]['ipv4'] }} / {{ $pool->ipv4 }} IPv4.</p>
<details><summary>Update pool capacity and supplier cost</summary>
<form method="post" action="{{ route('platform.hosting.pool.update',$pool->id) }}">
@csrf
@include('platform.hosting-pool-fields',['p'=>$pool])
<button>Save pool</button>
</form></details>
<p><a href="{{ route('platform.hosting.index',array_filter(['pool'=>$pool->id,'pools'=>request('pools'),'website'=>request('website')])) }}#resource-allocations">View allocations for this pool</a></p>
<details><summary>Reserve independent VPS or our central server</summary>
<form method="post" action="{{ route('platform.hosting.allocation.create',$pool->id) }}">
@csrf
@include('platform.hosting-allocation-fields',['a'=>null])
<button>Reserve resources</button>
</form>
</details>
</section>
@endforeach
{{ $pools->links() }}
</details>
<section class="card" id="resource-allocations"><h2>Resource allocations</h2>
@if($selectedPool)<p>Showing selected resource pool. <a href="{{ route('platform.hosting.index',request()->only(['website','pools'])) }}#resource-allocations">Show all allocations</a></p>@endif
@foreach($allocations as $a)
<details>
<summary>{{ $a->pool_name }} · {{ $a->label }} — {{ $a->kind }} / {{ $a->state }} — {{ $a->cpu }} vCPU, {{ $a->ram_mib }} MiB RAM, {{ $a->disk_gib }} GiB, {{ $a->ipv4 }} IPv4</summary>
<form method="post" action="{{ route('platform.hosting.allocation.update',[$a->hosting_pool_id,$a->id]) }}">
@csrf
@include('platform.hosting-allocation-fields',['a'=>$a])
<button>Save allocation</button>
</form>
<form method="post" action="{{ route('platform.hosting.allocation.release',[$a->hosting_pool_id,$a->id]) }}">
@csrf
<label><input type="checkbox" name="provider_reconciled" value="1" required> I verified the provider resources are unused or released and no live service depends on them.</label>
<button class="secondary">Release ledger reservation only</button>
</form>
</details>
@endforeach

@if($allocations->isEmpty())<p>No active allocations on this page.</p>@endif
{{ $allocations->links() }}
</section><section class="card"><h2>Publisher hosting terms</h2>
<p>Integrated sites share the central application and do not consume a separate VPS or IP. Warning budgets are advisory; the optional original-media quota blocks managed uploads when exceeded. CPU, RAM, database, temporary imports, generated caches and bandwidth are not hard per-tenant limits. Overdue dates are informational and never suspend editorial access automatically.</p>
@foreach($sites as $site)
<div><h3>{{ $site->name }} — {{ $site->domain }}</h3>
@if($site->remote_server_id)
@if(isset($dedicated[$site->remote_server_id]))
<p>Independent managed VPS — {{ $dedicated[$site->remote_server_id]->state }}; charge £{{ number_format($dedicated[$site->remote_server_id]->monthly_price_pence/100,2) }}/month. Edit its allocation above.</p>
@else
<p>Client-owned / unassigned remote installation — no integrated hosting charge.</p>
@endif
@else
@php($contract=$contracts[$site->id] ?? null)
@php($snapshot=$snapshots[$site->id] ?? null)
<p>Integrated managed hosting.</p>
@if($snapshot)
<p>Last media inventory {{ $snapshot['measured_at'] }} — local {{ number_format($snapshot['local']['bytes']/1073741824,2) }} GiB ({{ $snapshot['local']['complete'] ? 'complete' : 'partial' }}); object storage {{ number_format($snapshot['remote']['bytes']/1073741824,2) }} GiB ({{ $snapshot['remote']['status'] }}). Database size excluded.</p>
@else
<p>Media inventory not yet available.</p>
@endif
<p><a class="workspace-button secondary" href="{{ route('platform.hosting.commercial',['website'=>$site->id]) }}">Manage hosting subscription</a></p><details @if($errors->any()) open @endif><summary>Advanced: manual hosting terms</summary><form method="post" action="{{ route('platform.hosting.contract',$site->id) }}">
@csrf
<label>Monthly hosting charge (GBP pence) <input type="number" name="monthly_price_pence" min="0" value="{{ $contract->monthly_price_pence ?? 0 }}" required></label>
<label>Media storage warning (GiB) <input type="number" name="storage_warning_gib" min="1" value="{{ $site->publisher_profile['storage_warning_gib'] ?? '' }}"></label>
<label>Paid through <input type="date" name="paid_through" value="{{ $contract->paid_through ?? '' }}"></label>
<button>Save hosting terms</button>
</form></details>
@if($policy=$site->publisher_profile['hosting_storage_policy']??null)
<p>Agreed storage: {{ ucfirst($policy['type']) }} · Local {{ $policy['local_gib'] }} GiB · Cloud {{ $policy['cloud_gib'] }} GiB · {{ $policy['hard']?'Hard allowances':'Advisory' }}. Manage via Hosting subscriptions.</p>
@endif
<details @if($errors->any()||request()->integer('website')===$site->id) open @endif><summary>Manage original media quota</summary><form method="post" action="{{ route('platform.hosting.quota',$site->id) }}">@csrf
<label>Hard original-media quota (GiB; blank disables) <input type="number" name="storage_hard_gib" min="1" value="{{ $site->publisher_profile['storage_hard_gib'] ?? '' }}"></label>
<label><input type="checkbox" name="managed_ledger" value="1" @checked($site->publisher_profile['storage_managed_ledger']??false)> Fast local-only managed-write accounting (exclusive managed writes, no direct filesystem uploads; strict scan otherwise)</label>
<label><input type="checkbox" name="quiesced" value="1" required> Publisher inactive and media writers stopped; shared storage lock available.</label>
<button @disabled($site->active)>Save hard media quota</button>
</form></details>
@endif
</div>
@endforeach
{{ $sites->links() }}
</section>
@endsection
