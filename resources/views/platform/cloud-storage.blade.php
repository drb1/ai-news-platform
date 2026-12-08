@extends('platform.layout')
@section('title','Cloud storage management')
@section('content')
<h1>Cloud storage</h1>@if(request()->integer('website')>0)<p><a href="{{ route('platform.cloudStorage.index') }}">View all publishers</a> · Showing selected publisher</p>@endif
<p>Provision private Backblaze B2 media buckets for centrally hosted publishers. The management account must be separate from the system backup account. No bucket or media is automatically deleted. Remote installations retain their own storage settings.</p>
<section class="panel"><h2>Backblaze B2 management</h2>
<p>{{ \App\Hosting\BackblazeProvisioner::enabled()?'Configured — verify account separation and connection':'Disabled or missing management credentials' }}</p>
<details><summary>Advanced: API configuration</summary><p>Configure HOSTING_BACKBLAZE_PROVISION_ENABLED, HOSTING_BACKBLAZE_KEY_ID and HOSTING_BACKBLAZE_APPLICATION_KEY securely in the deployment environment. Never use the system backup key here.</p></details>
@if(\App\Hosting\BackblazeProvisioner::enabled())<form method="get" action="{{ route('platform.cloudStorage.index') }}"><input type="hidden" name="refresh" value="1">@if(request()->integer('website')>0)<input type="hidden" name="website" value="{{ request()->integer('website') }}">@endif<button>Verify account &amp; list buckets</button></form>@endif
@if($failure)<p role="alert">{{ $failure }}</p>@endif
@if($cloud)<p>Verified separate account · Region {{ $cloud['region'] }}</p>
@forelse($cloud['buckets'] as $bucket)<p>{{ $bucket['name'] }} · {{ $bucket['type'] }} · {{ $bucket['encryption'] }} · {{ count($bucket['retention']) }} lifecycle rules</p>@empty<p>No buckets.</p>@endforelse
@endif
</section>
<section class="panel"><h2>Publisher media buckets</h2>
<p>Usage is the last measured inventory of current media, not the Backblaze bill (hidden versions, requests, egress and taxes are excluded). Estimated storage cost is configurable and indicative only. Use Server &amp; storage to refresh inventory and Hosting management for quotas.</p>
@forelse($sites as $site)
@php($active=($profiles[$site->id]??collect())->firstWhere('uuid',$site->publisher_profile['media_storage_uuid']??null))
@php($snapshot=$snapshots[$site->id]??null)
<div class="workspace-tile"><h3>{{ $site->name }} — {{ $site->domain }}</h3>
@if($active)<p>{{ $active->provider }} · {{ $active->bucket }} · {{ $active->region }}</p>@else<p>No dedicated active media bucket.</p>@endif
@if($snapshot && $snapshot['remote']['status']==='complete')<p>Remote current media: {{ number_format($snapshot['remote']['bytes']/1073741824,2) }} GiB · {{ $snapshot['measured_at'] }} @if(config('hosting.backblaze.usd_per_tb')>0 && $active?->provider==='backblaze') · indicative USD {{ number_format($snapshot['remote']['bytes']/1000000000000*config('hosting.backblaze.usd_per_tb'),2) }}/month @endif</p>@else<p>Complete remote inventory not yet available.</p>@endif
<p><a href="{{ route('platform.publisherStorage.show',$site->id) }}">Storage settings</a> · <a href="{{ route('platform.hosting.index',['website'=>$site->id]) }}">Quotas and hosting terms</a></p>
@if(\App\Hosting\BackblazeProvisioner::enabled()&&!$active&&!($profiles[$site->id]??collect())->contains('provider','backblaze'))
<form method="post" action="{{ route('platform.cloudStorage.provision',$site->id) }}">@csrf
<label>Globally unique bucket name <input name="bucket" required minlength="6" maxlength="63" pattern="[a-z0-9][a-z0-9-]*[a-z0-9]" placeholder="news-publisher-{{ $site->id }}-media"></label>
<label>Days to retain hidden previous versions (blank keeps all) <input type="number" name="retention_days" min="7" max="365" placeholder="30"></label>
<label><input type="checkbox" name="confirmed" value="1" required> Create a new private bucket and restricted key, assign future media writes here; storage charges may apply. Existing files are not moved.</label>
<button>Create and assign bucket</button>
</form>@endif
</div>
@empty<p>No central publishers.</p>@endforelse
{{ $sites->links() }}</section>
@endsection
