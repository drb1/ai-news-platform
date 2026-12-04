@extends('platform.layout')
@section('title','Remote servers')
@section('content')
<h1>Remote servers</h1>
<p class="muted">Register dedicated publisher installations and monitor their last outbound check-in. No shell commands or Docker socket access is granted to the central platform.</p>
<section class="panel"><h2>Register server</h2>
@if(!$publicKey)<p class="error">Configure REMOTE_SIGNING_SECRET_KEY on the central deployment first. The signing secret must never be copied to a publisher server.</p>@else
<form method="post" action="{{ route('platform.remote.create') }}">@csrf<label>Server label<input name="name" required maxlength="150"></label><button>Register remote server</button></form>
<p><label>Control-plane origin<input readonly value="https://{{ config('lnn.platform_host') }}"></label></p>
<label>Signing public key<input readonly value="{{ $publicKey }}"></label>
@if($token)<div class="notice"><label>Copy installation token now<input readonly value="{{ $token }}" autocomplete="off"></label>Keep it private. The central database stores only its hash. Renewal invalidates the previous token.</div>@endif
@endif
<p>After registration select the server when provisioning a new publisher. Deploy the same application image on a dedicated VPS/database, configure REMOTE_INSTALLATION_MODE, REMOTE_CONTROL_URL, REMOTE_INSTALLATION_TOKEN, REMOTE_SIGNING_PUBLIC_KEY and REMOTE_PUBLISHER_DOMAIN, then run <code>php artisan platform:remote-sync --initialize</code>. The local Compose installer can initialize a new installation or restore an encrypted, verified tenant snapshot. Configure the reverse proxy and TLS on the host. See the distributed hosting operations guide.</p>
</section>
<section class="panel"><h2>Release catalogue</h2><p>Register an immutable image built and verified by the operator. Registry authentication stays on the remote host.</p><form method="post" action="{{ route('platform.remote.release') }}">@csrf<div class="fields"><label>Version<input name="version" required></label><label>Image digest<input name="image" required placeholder="{{ config('remote.image_repository') }}@sha256:..."></label></div><label class="check"><input type="checkbox" name="rollback_safe" value="1"> Verified schema-compatible rollback</label><label class="check"><input type="checkbox" name="confirmed" value="1" required> Image build and quality checks verified</label><button>Register release</button></form>
@foreach($releases as $release)<p>{{ $release->version }} <small>{{ $release->image }}</small></p>@endforeach</section>
<section class="panel"><h2>Registered installations</h2><div class="table-scroll"><table><thead><tr><th>Server</th><th>Publisher</th><th>Connection</th><th>Capacity reported</th><th>Controls</th></tr></thead><tbody>
@forelse($servers as $server)
<tr><td><strong>{{ $server->name }}</strong><small>{{ $server->installation_id }}</small></td><td>@if($server->website)<a href="{{ route('platform.organisation',$server->website->organisation_id) }}">{{ $server->website->name }}</a><small>{{ $server->website->domain }}</small>@else Unassigned @endif</td>
<td>{{ !$server->enabled?'Suspended':($server->last_seen_at?($server->last_seen_at->gt(now()->subMinutes(15))?'Recently connected':'Stale check-in'):'Not connected') }}<small>{{ $server->last_seen_at?->format('d M Y H:i:s')??'—' }} UTC</small><small>Version: {{ $server->version??'Unknown' }}</small></td>
<td>@if($server->metrics)<small>Free disk: {{ isset($server->metrics['disk_free'])?number_format($server->metrics['disk_free']/1073741824,2).' GiB':'Unknown' }}</small><small>Total disk: {{ isset($server->metrics['disk_total'])?number_format($server->metrics['disk_total']/1073741824,2).' GiB':'Unknown' }}</small><small>Memory: {{ isset($server->metrics['memory_current'])?number_format($server->metrics['memory_current']/1073741824,2).' GiB':'Unknown' }}</small><small>Database: {{ ($server->metrics['database_healthy']??false)?'Connected':'Unavailable' }}</small><small>Queued jobs: {{ $server->metrics['queue_pending']??'Unknown' }}</small>@else Not reported @endif</td>
<td><form method="post" action="{{ route('platform.remote.rotate',$server) }}">@csrf<button class="secondary">Renew token</button></form><form method="post" action="{{ route('platform.remote.status',$server) }}">@csrf<input type="hidden" name="enabled" value="{{ $server->enabled?0:1 }}"><button class="secondary">{{ $server->enabled?'Suspend':'Enable' }}</button></form></td></tr>
@empty<tr><td colspan="5">No remote installations registered.</td></tr>@endforelse
</tbody></table></div>{{ $servers->links() }}
@foreach($servers as $server)
@if($server->website)
<details><summary>Operations — {{ $server->name }}</summary>
<p>Desired version: {{ $server->desiredRelease?->version??'None' }} · Reported deployment: {{ $server->operation_report['deployment_status']??'Not reported' }}</p>
<p>Last verified backup (operator reported): {{ $server->operation_report['backup_verified_at']??'Not reported' }} · Local files: {{ isset($server->operation_report['local_bytes'])?number_format($server->operation_report['local_bytes']/1073741824,2).' GiB':'Unknown' }} · Remote objects: {{ isset($server->operation_report['remote_bytes'])?number_format($server->operation_report['remote_bytes']/1073741824,2).' GiB':'Unknown' }}</p>
<form method="post" action="{{ route('platform.remote.assignRelease',$server) }}">@csrf<label>Assign release<select name="release_id" required>@foreach($releases as $release)<option value="{{ $release->id }}" @selected($server->desired_release_id===$release->id)>{{ $release->version }}</option>@endforeach</select></label><label class="check"><input type="checkbox" name="confirm" value="1" required> Approve deployment on this installation</label><button>Queue release</button></form>
<h3>Publisher configuration</h3><p>Revision {{ $server->operation_revision }} · Applied {{ $server->operation_report['applied_revision']??'Not reported' }}. Use local owner management to change an existing owner.</p>
<form method="post" enctype="multipart/form-data" action="{{ route('platform.remote.configure',$server) }}">@csrf
<label>Primary colour<input name="primary_color" placeholder="#de1c3e" pattern="#[0-9a-fA-F]{6}"></label><label>Secondary colour<input name="secondary_color" placeholder="#142539" pattern="#[0-9a-fA-F]{6}"></label><label>Logo<input type="file" name="logo_upload" accept="image/png,image/jpeg,image/webp"></label><label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove logo</label><label>Initial owner name<input name="owner_name"></label><label>Initial owner email<input name="owner_email" type="email"></label><label class="check"><input type="checkbox" name="confirm" value="1" required> Queue signed configuration revision</label><button>Synchronise configuration</button></form></details>
@endif
@endforeach
<p class="muted">Metrics are reported by the remote application, not independently verified. Signed leases last seven days and are renewed every five minutes. Suspension takes effect on the next successful check-in or lease expiry; public articles remain readable. Release assignments are signed; deployment requires an opted-in local runner. Reports are operator-supplied, not independent proof of a backup.</p></section>
@endsection
