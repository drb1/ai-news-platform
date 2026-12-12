@extends($adminView?'platform.layout':'admin.layout')
@section('title','Publisher CDN delivery')
@section('content')
<h1>CDN delivery — {{ $site->name }}</h1>
<p>Storage and delivery are independent. Existing private media stays in its original storage. Only eligible public media is delivered through CDN routes.</p>
<p><a href="{{ $adminView?route('platform.publisherStorage.show',$site->id):route('publisher.storage.index') }}">Storage settings</a></p>
@php($actionUrl=$adminView?route('platform.publisherCdn.save',$site->id):route('publisher.cdn.save'))
@php($p=$site->publisher_profile??[])
<section class="card">
<h2>Current delivery</h2>
<p>Mode: {{ $mode }} · Host: {{ $deliveryHost??$site->domain }}</p>
<form method="post" action="{{ $actionUrl }}">@csrf
<button name="action" value="publisher">Use publisher domain only</button>
@if($sharedAvailable)<button name="action" value="shared">Use platform shared CDN</button>@endif
</form>
@if(! $sharedAvailable)<p>Shared CDN must be enabled by the platform administrator.</p>@endif
</section>
<section class="card">
<h2>Branded / customer-managed CDN</h2>
<p>Connect a pull CDN (Cloudflare, Bunny, CloudFront or another compatible provider) or ask the hosting operator to configure a branded origin. Your provider must preserve the exact hostname and request path when forwarding to this application. The operator must configure the reverse proxy and a valid certificate for that hostname. Do not point a public CDN at a private original-media bucket.</p>
<form method="post" action="{{ $actionUrl }}">@csrf
<label>Hostname<select name="hostname"><option>cdn.{{ $site->domain }}</option><option>media.{{ $site->domain }}</option></select></label>
<button name="action" value="prepare">Create DNS verification challenge</button>
</form>
@if(!empty($p['publisher_cdn_pending_host'])&&!empty($p['publisher_cdn_pending_token']))
<h3>DNS verification</h3>
<p>TXT record name: <code>_news-platform-cdn.{{ $p['publisher_cdn_pending_host'] }}</code></p>
<p>TXT value: <code>news-platform-cdn={{ $p['publisher_cdn_pending_token'] }}</code></p>
<p>Configure DNS/CDN and HTTPS for <code>{{ $p['publisher_cdn_pending_host'] }}</code> first. Open the <a href="https://{{ $p['publisher_cdn_pending_host'] }}/cdn-verification/{{ $p['publisher_cdn_pending_token'] }}" target="_blank" rel="noopener noreferrer">HTTPS origin verification link</a> in a new tab. It must show the same TXT value above without a certificate error. The previous delivery mode remains active until verification succeeds.</p>
<form method="post" action="{{ $actionUrl }}">@csrf
<label><input type="checkbox" name="routing_ready" value="1"> DNS, origin forwarding and HTTPS are configured; the CDN respects origin cache controls.</label>
<button name="action" value="activate">Verify and activate</button>
</form>
<form method="post" action="{{ $actionUrl }}">@csrf<button name="action" value="cancel">Cancel pending hostname</button></form>
@endif
<p>Public image URLs use <code>/media/{{ $site->id }}/ARTICLE_ID/ne/featured.webp</code> and similar edition-specific routes. Respect origin cache headers; do not cache errors, authenticated responses or private paths. Custom CDNs use bounded origin TTLs; purge your provider manually for urgent removals. Provider-specific API automation and TLS provisioning are not performed by this form.</p>
</section>
@endsection
