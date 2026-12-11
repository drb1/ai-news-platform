@extends('platform.layout')
@section('title','CDN management')
@section('content')
<h1>CDN management</h1>
<p>Central media delivery, scoped invalidation and publisher DNS. Extended news TTL is optional; retain the baseline until invalidation tests pass.</p>
<div class="card">
 <h2>Configuration</h2>
 <p>Media host: <strong>{{ $host ?: 'Not configured' }}</strong> · Baseline edge TTL: {{ $ttl }} seconds · Pending purges: {{ $pending }} · Retry pending: {{ $failed }}</p>
 <p>Pending DNS jobs: {{ $dnsPending }} · DNS retries: {{ $dnsFailed }} · HTTPS health: {{ $settings?->health_status ?? 'Not checked' }} @if($settings?->health_checked_at) ({{ $settings->health_checked_at }} UTC) @endif</p>
 <form method="post" action="{{ route('platform.cdn.save') }}">@csrf
 <label>Cloudflare zone ID<input name="zone_id" required maxlength="32" value="{{ old('zone_id',$settings?->zone_id) }}"></label>
 <label>Zone name<input name="zone_name" required value="{{ old('zone_name',$settings?->zone_name ?? config('lnn.publisher_base_domain')) }}"></label>
 <label>Scoped API token<input type="password" name="cdn_api_token" autocomplete="new-password" placeholder="{{ $settings?'Stored securely — leave blank to retain':'Enter token' }}"></label>
 <p>Zone Read, Cache Purge, optional DNS Write and Analytics Read. Restrict to this zone. Never enter a Global API key.</p>
 <label>Central origin IPv4<input name="origin_ipv4" value="{{ old('origin_ipv4',$settings?->origin_ipv4) }}"></label>
 <label><input type="checkbox" name="auto_dns" value="1" @checked($settings?->auto_dns)> Automatically provision DNS for newly created managed publishers</label>
 <button>Verify and save</button>
 </form>
 @if($settings)
 <form method="post" action="{{ route('platform.cdn.health') }}">@csrf <button class="secondary">Check CDN HTTPS</button></form>
 <form method="post" action="{{ route('platform.cdn.analytics') }}">@csrf <button class="secondary">Refresh 24-hour CDN analytics</button></form>
 @endif
 @if($stats=session('cdn_stats'))
 <h3>{{ $stats['scope'] }} — last 24 hours (provider estimates)</h3>
 <p>{{ number_format($stats['requests']) }} requests · {{ $stats['hit_ratio'] === null ? 'No traffic' : $stats['hit_ratio'].'% HIT' }} · {{ number_format($stats['bytes']/1048576,2) }} MiB transferred · {{ number_format($stats['hit_bytes']/1048576,2) }} MiB on HIT responses</p>
 @if(!empty($stats['statuses']))
 <table><thead><tr><th>Cache status</th><th>Requests</th><th>MiB</th></tr></thead><tbody>
 @foreach($stats['statuses'] as $status=>$counts)
 <tr><td>{{ strtoupper($status) }}</td><td>{{ number_format($counts['requests']) }}</td><td>{{ number_format($counts['bytes']/1048576,2) }}</td></tr>
 @endforeach
 </tbody></table>
 @endif
 <p>HIT bytes are not an exact measure of origin bandwidth savings. Updated {{ $stats['as_of'] }}.</p>
 @endif
</div>
<div class="card"><h2>Publishers</h2>
@foreach($sites as $site)
<section style="border-bottom:1px solid #d5dbe3;padding:16px 0">
 <h3>{{ $site->name }}</h3><p>{{ $site->domain }} · {{ $site->remote_server_id ? 'Dedicated server — not eligible' : ($site->active?'Active':'Inactive') }}</p>
 @if(!$site->remote_server_id)
 <form method="post" action="{{ route('platform.cdn.publisher',$site->id) }}">@csrf
 <label><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(($site->publisher_profile['central_media_enabled']??false)===true)> Central news images</label>
 <label><input type="checkbox" name="commercial" value="1" @checked(($site->publisher_profile['commercial_cdn_enabled']??false)===true)> Commercial image variants</label>
 <label><input type="checkbox" name="versioned" value="1" @checked(($site->publisher_profile['versioned_cdn_urls']??false)===true)> Revisioned image URLs</label>
 <label>News edge TTL (validated revisioned URLs only above baseline)
 <select name="news_cdn_ttl">
 <option value="" @selected(!isset($site->publisher_profile['news_cdn_ttl']))>Use baseline ({{ $ttl }} seconds)</option>
 @foreach(\App\Hosting\CdnCachePolicy::OPTIONS as $seconds)
 <option value="{{ $seconds }}" @selected(($site->publisher_profile['news_cdn_ttl']??null)===$seconds)>{{ $seconds }} seconds</option>
 @endforeach
 </select></label>
 <label><input type="checkbox" name="ttl_confirm" value="1"> I have tested invalidation and accept the stale-content risk of extended TTL if purging fails.</label>
 <p>Ads retain the baseline TTL. Pending purges fall back to the baseline for newly fetched news images. Existing edge entries are unaffected until purged or expired.</p>
 <button>Save publisher settings</button></form>
 @if($settings)
 <form method="post" action="{{ route('platform.cdn.purge',$site->id) }}">@csrf <label><input type="checkbox" name="confirm" value="1" required> Confirm this publisher’s cache purge</label><button class="secondary">Queue purge</button></form>
 <form method="post" action="{{ route('platform.cdn.dns',$site->id) }}">@csrf <button class="secondary">Ensure DNS record</button></form>
 <form method="post" action="{{ route('platform.cdn.analytics') }}">@csrf <input type="hidden" name="website" value="{{ $site->id }}"><button class="secondary">View publisher analytics</button></form>
 @endif
 @endif
</section>
@endforeach
{{ $sites->links() }}
</div>
<p>Custom publisher CDN hostnames, remote servers, wildcard certificates and usage-based billing require separate origin routing, certificate ownership and billing controls. No automated change is made to existing DNS records or TLS settings.</p>
@endsection
