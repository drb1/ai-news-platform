@extends('customer.layout')
@section('content')
<h1>My websites &amp; services</h1><p class="muted">Manage your websites, domains and hosting from one account. Open your newsroom to edit content; billing and account security remain here.</p><div class="workspace-actions"><a class="workspace-button" href="{{ route('platform.customer.catalogue') }}">Browse services</a><a class="workspace-button secondary" href="{{ route('platform.customer.invoices') }}">View invoices</a><a class="workspace-button secondary" href="{{ route('platform.customer.tickets') }}">Get support</a></div>
<section class="card"><h2>My websites</h2>
@forelse($sites as $s)<article class="workspace-tile"><h3>{{ $s->name }}</h3><p>{{ $s->domain }} · {{ $s->remote_server_id ? 'Independent installation' : ($s->active ? 'Active' : 'Setup or payment pending') }}</p>
@if(!$s->active&&!$s->remote_server_id&&!\App\Tenancy\PlatformDomains::managed($s->domain)&&$s->domain_token)
<details><summary>Verify custom domain</summary>
<p>DNS ownership: {{ $s->domain_verified_at?'Verified':'Pending' }}. At your DNS provider add a TXT record:</p><p><code>_news-platform.{{ $s->domain }}</code></p><p><code>news-platform={{ $s->domain_token }}</code></p>
<form method="post" action="{{ route('platform.customer.publisher.domain.verify',$s->id) }}">@csrf<button>Verify DNS ownership</button></form><p>Routing and TLS must still be ready before launch.</p></details>
@endif
@if($s->active&&!$s->remote_server_id)
<div class="workspace-actions">
@if(in_array((int)$s->id,$newsroomOwners,true)&&$s->domain_verified_at)
<a class="workspace-button" href="https://{{ $s->domain }}/newsroom/customer-sign-in">Open newsroom</a>
<a class="workspace-button secondary" href="https://{{ $s->domain }}/newsroom/customer-sign-in?destination=management">Website &amp; hosting settings</a>
@else
<a class="workspace-button secondary" href="https://{{ $s->domain }}/newsroom">Newsroom sign-in</a>
@endif
<a class="workspace-button secondary" href="https://{{ $s->domain }}">Visit website</a>
<a class="workspace-button secondary" href="{{ route('platform.customer.publisher.domains',$s->id) }}">Manage domains</a>
</div>
@if(in_array((int)$s->id,$newsroomOwners,true))
<p class="muted">Open newsroom uses this customer account. Editors and journalists continue to use their own newsroom logins.</p>
<details><summary>Optional direct newsroom login</summary><p>Use this only if you need to set a separate newsroom password.</p><form method="post" action="{{ route('platform.customer.publisher.setup',$s->id) }}">@csrf<button>Send newsroom password setup email</button></form><p><a href="https://{{ $s->domain }}/forgot-password">Reset an existing newsroom password</a></p></details>
@else
<p class="muted">The commercial account is not matched to a newsroom owner for this website. Use your existing editorial credentials or ask support to review the ownership link.</p>
@endif
<details><summary>Manage logo and brand colours</summary><form method="post" enctype="multipart/form-data" action="{{ route('platform.customer.publisher.branding',$s->id) }}">@csrf<label>Logo<input type="file" name="logo_upload" accept="image/jpeg,image/png,image/webp"></label><label>Accent colour (optional)<input name="primary_color" placeholder="#de1c3e" pattern="#[0-9a-fA-F]{6}"></label><label>Header colour (optional)<input name="secondary_color" placeholder="#142539" pattern="#[0-9a-fA-F]{6}"></label><button>Save branding</button></form></details>
@endif</article>@empty<p>No websites yet. Browse publishing packages to get started.</p>@endforelse {{ $sites->links() }}</section>
<section class="card"><h2>Subscriptions &amp; licences</h2>@forelse($licenses as $l)<p>{{ $l->name }} · {{ $l->kind }} · {{ $l->status }} · {{ $l->ends_at ?? 'No end date recorded' }}</p>@empty<p>No linked CMS licences.</p>@endforelse</section>
<section class="card"><h2>VPS services</h2>@forelse($allocations as $v)<p>{{ $v->label }} (#{{ $v->id }}) · {{ $v->state }} · {{ $v->cpu }} vCPU · {{ $v->ram_mib }} MiB RAM · {{ $v->disk_gib }} GiB · £{{ number_format($v->monthly_price_pence/100,2) }}/month equivalent</p>@empty<p>No linked VPS allocations.</p>@endforelse {{ $allocations->links() }}<p><a href="{{ route('platform.customer.tickets') }}">Request a service change</a>. Requests never directly resize or terminate a server.</p></section>
@foreach(['shared'=>$shared,'vps'=>$vps] as $kind=>$list)
<section class="card"><h2>{{ $kind==='shared'?'Publisher hosting':'Dedicated VPS' }} statements</h2>
@forelse($list as $i)<div><p>#{{ $i->id }} · {{ $i->period_start }} – {{ $i->period_end }} (exclusive) · £{{ number_format($i->amount_pence/100,2) }} · {{ $i->state }} · <a href="{{ route('platform.customer.statement',[$kind,$i->id]) }}">Printable statement</a> · <a href="{{ route('platform.customer.statement',['kind'=>$kind,'invoice'=>$i->id,'download'=>1]) }}">Download HTML</a> · <a href="{{ route('platform.customer.statement',['kind'=>$kind,'invoice'=>$i->id,'pdf'=>1]) }}">Download PDF</a></p>
@if($i->state==='open' && app(\App\Hosting\HostingPayments::class)->mode())<form method="post" action="{{ route('platform.customer.checkout',[$kind,$i->id]) }}">@csrf<button>{{ app(\App\Hosting\HostingPayments::class)->mode()==='test'?'Test checkout':'Pay securely with Stripe' }}</button></form>@endif</div>@empty<p>No statements.</p>@endforelse {{ $list->links() }}</section>
@endforeach
@endsection
