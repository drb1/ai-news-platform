@extends('platform.layout')
@section('title','Server & storage')
@section('content')
<h1>Server &amp; storage</h1>
<p class="muted">Application infrastructure and publisher storage. Host operations, disk expansion, credentials and service restarts remain in Dokploy.</p>
<section class="panel" data-server-overview data-url="{{ route('platform.server.status',[],false) }}">
<h2>Live infrastructure</h2>
<p class="muted" data-server-connection role="status">Refreshing every 15 seconds while visible. Measurements are container-visible, not a dedicated host monitoring agent.</p>
@php
 $fmt=static fn($bytes)=>$bytes===null?'Unavailable':number_format($bytes/1073741824,2).' GiB';
 $disk=$server['disk'];$used=$disk['total']===null||$disk['free']===null?null:$disk['total']-$disk['free'];
@endphp
<div class="metrics">
<div><small>Shared filesystem used</small><strong class="metric" data-server-value="disk-used">{{ $fmt($used) }}</strong><small data-server-value="disk-total">of {{ $fmt($disk['total']) }}</small></div>
<div><small>Available disk</small><strong class="metric" data-server-value="disk-free">{{ $fmt($disk['free']) }}</strong><small data-server-value="disk-reserve">Reserve {{ $fmt($disk['reserve']) }}</small></div>
<div><small>Container memory</small><strong class="metric" data-server-value="memory-current">{{ $fmt($server['memory']['container_current']) }}</strong><small data-server-value="memory-limit">{{ $server['memory']['container_limit']===null?'No reported hard limit':'Limit '.$fmt($server['memory']['container_limit']) }}</small></div>
<div><small>Visible memory available</small><strong class="metric" data-server-value="memory-available">{{ $fmt($server['memory']['visible_available']) }}</strong><small data-server-value="memory-total">of {{ $fmt($server['memory']['visible_total']) }} (host-visible)</small></div>
<div><small>Load average (1 / 5 / 15 min)</small><strong class="metric" data-server-value="load">{{ $server['load']?implode(' / ',array_map(fn($x)=>number_format($x,2),$server['load'])):'Unavailable' }}</strong></div>
<div><small>Database</small><strong class="metric" data-server-value="database-health">{{ $server['database']['healthy']?'Connected':'Unavailable' }}</strong><small data-server-value="database-size">{{ $server['database']['driver'] }} · {{ $fmt($server['database']['bytes']) }}</small></div>
<div><small>Queue waiting / reserved / failed</small><strong class="metric" data-server-value="queue">{{ $server['queue']['pending']??'—' }} / {{ $server['queue']['reserved']??'—' }} / {{ $server['queue']['failed']??'—' }}</strong></div>
<div><small>Unfinished WordPress transfers</small><strong class="metric" data-server-value="transfers">{{ $server['active_transfers']??'—' }}</strong></div>
</div>
<p><progress data-server-disk max="{{ max(1,$disk['total']??1) }}" @if($used!==null) value="{{ $used }}" @endif style="width:100%" aria-label="Shared filesystem used"></progress></p>
<p data-server-warning role="status" @if($disk['free']===null||$disk['free']>=$disk['reserve']) hidden @endif><strong>Low disk space.</strong> The 15 GiB migration safety reserve has been reached. Arrange more capacity before starting additional imports.</p>
<p class="muted">Disk capacity includes other services sharing the filesystem. Load average is not CPU percentage. Queue counts are database records, not worker health. No host memory or disk is allocated by this dashboard.</p>
</section>
<section class="panel"><h2>Storage configuration</h2><div class="metrics">
<div><small>New media destination</small><strong>{{ $server['media_backend']==='s3'?'S3-compatible object storage':'Local private storage' }}</strong></div>
<div><small>Object storage configured</small><strong>{{ $server['object_configured']?'Yes':'No' }}</strong></div>
<div><small>Encrypted backup destination</small><strong>{{ $server['backup_destination'] }}</strong></div></div>
<p class="muted">These are the effective deployment settings, not a backup verification or connectivity test. Change credentials and storage backends in Dokploy; switching the upload destination does not move existing originals. Verify backups and migrate objects explicitly before removing old storage.</p>
</section>
<section class="panel"><h2>Publisher storage inventory</h2><p class="muted">Measured logical file sizes, including originals, generated watermarks and import working files. Local and remote counts are separate. Snapshots are scanned by the scheduler approximately every 30 minutes per site, subject to workload. Partial or unavailable measurements are explicitly marked. Database and host backups are not attributed to publishers.</p>
<div class="table-scroll"><table><thead><tr><th>Publisher</th><th>Local files</th><th>Remote objects</th><th>Inventory</th><th>Warning threshold</th><th>Actions</th></tr></thead><tbody>
@forelse($sites as $site)
@php
 $snapshot=$snapshots[$site->id]??null;
 $threshold=$site->publisher_profile['storage_warning_gib']??null;
 $known=$snapshot&&$snapshot['local']['complete']&&in_array($snapshot['remote']['status'],['complete','not_configured'],true);
 $bytes=$snapshot?($snapshot['local']['bytes']+$snapshot['remote']['bytes']):null;
@endphp
<tr><td><strong>{{ $site->name }}</strong><small>{{ $site->domain }}</small>@if($threshold&&$bytes!==null&&$bytes>=$threshold*1073741824)<small style="color:#8e1c1c">Storage warning reached</small>@endif</td>
<td>@if($snapshot){{ $fmt($snapshot['local']['bytes']) }} · {{ number_format($snapshot['local']['files']) }} files @unless($snapshot['local']['complete'])<small>Partial</small>@endunless
<details><summary>Breakdown</summary>@foreach($snapshot['local']['groups'] as $group=>$usage)<small>{{ ucfirst($group) }}: {{ $fmt($usage['bytes']) }}</small>@endforeach</details>
@else Not measured @endif</td>
<td>@if($snapshot){{ $snapshot['remote']['status']==='complete'?$fmt($snapshot['remote']['bytes']).' · '.number_format($snapshot['remote']['files']).' objects':str_replace('_',' ',$snapshot['remote']['status']) }}@if($snapshot['remote']['status']==='partial')<small>At least {{ $fmt($snapshot['remote']['bytes']) }}</small>@endif @else Not measured @endif</td>
<td>{{ $snapshot?\Illuminate\Support\Carbon::parse($snapshot['measured_at'])->utc()->format('d M H:i').' UTC':'Not measured' }}<small>{{ $requested[$site->id]?'Refresh requested':($known?'Measured':'Incomplete / unknown') }}</small></td>
<td><form method="post" action="{{ route('platform.server.budget',$site) }}">@csrf<label>GiB (blank disables)<input type="number" name="warning_gib" min="1" max="100000" value="{{ $threshold }}" style="max-width:130px"></label><button class="secondary">Save warning</button></form></td>
<td><form method="post" action="{{ route('platform.server.inventory',$site) }}">@csrf<button class="secondary" @disabled($requested[$site->id])>Request scan</button></form><small><a href="{{ route('platform.organisation',$site->organisation_id) }}">Publisher settings</a></small></td></tr>
@empty<tr><td colspan="6">No publishers.</td></tr>@endforelse
</tbody></table></div>{{ $sites->links() }}
<p class="muted">Warning thresholds are advisory. They do not reject uploads or delete files. Keep archive copies until reconciliation and verified backups. No storage cleanup, Docker control or host commands are exposed to the browser.</p>
</section>
<script src="/js/platform-server-storage.js?v=1" defer></script>
@endsection
