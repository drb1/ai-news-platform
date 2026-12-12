@extends(($ownerView??false)?'admin.layout':'platform.layout')
@section('title','Publisher storage')
@section('content')
<h1>{{ $site->name }} — storage destinations</h1>
@unless(($ownerView??false)||config('remote.mode'))<p><a href="{{ route('platform.cloudStorage.index',['website'=>$site->id]) }}">Create a private Backblaze media bucket in Cloud storage management</a></p>@endunless
@if($ownerView??false)<p><a href="{{ route('publisher.cdn.index') }}">CDN delivery settings</a></p>@else<p><a href="{{ route('platform.organisation',$site->organisation_id) }}">Back to publisher</a> · <a href="{{ route('platform.publisherCdn.index',$site->id) }}">CDN delivery settings</a></p>@endif
@if(($site->publisher_profile['hosting_storage_policy']['type']??null)==='cloud')<p>Cloud-only hosting plan: connect and select a verified cloud destination before uploading media.</p>@endif
<p class="muted">Separate live media and encrypted backup destinations. Existing media stays in its original location. Credentials are encrypted and never redisplayed. Remote publishers configure this page on their own installation.</p>
@foreach(['media'=>'Live media','backup'=>'Encrypted tenant backups'] as $purpose=>$label)
<section class="panel"><h2>{{ $label }}</h2>@if($purpose==='backup')<p class="muted">Optional individual publisher archive. The system-wide disaster recovery backup is managed separately.</p>@endif
<p>Current destination: {{ $site->publisher_profile[$purpose.'_storage_uuid']??($purpose==='media'?($site->publisher_profile['media_storage_mode']??'default'):'local operator archive') }}</p>
<form method="post" action="{{ ($ownerView??false)?route('publisher.storage.select'):route('platform.publisherStorage.select',$site->id) }}">@csrf<input type="hidden" name="purpose" value="{{ $purpose }}"><label>Destination<select name="selection"><option value="default">Deployment default / operator archive</option><option value="local">Local storage / archive</option>@foreach($profiles->where('purpose',$purpose) as $p)<option value="{{ $p->uuid }}" @selected(($site->publisher_profile[$purpose.'_storage_uuid']??null)===$p->uuid)>{{ $p->provider }} · {{ $p->bucket }} · {{ $p->region }}</option>@endforeach
</select></label><button>Choose destination</button></form>
<details @if($errors->any()) open @endif><summary>Connect an existing bucket manually</summary>
<form method="post" action="{{ ($ownerView??false)?route('publisher.storage.save'):route('platform.publisherStorage.save',$site->id) }}" autocomplete="off">@csrf<input type="hidden" name="purpose" value="{{ $purpose }}"><label>Provider<select name="provider"><option value="backblaze">Backblaze B2</option><option value="spaces">DigitalOcean Spaces</option><option value="s3">Amazon S3</option><option value="r2">Cloudflare R2</option><option value="contabo">Contabo Object Storage</option></select></label><label>Bucket<input name="bucket" required></label><label>Region<input name="region" required placeholder="eu-central-003 / lon1 / eu-west-2 / auto / eu2"></label><small>Backblaze B2: use the full region from the bucket S3 endpoint (e.g. eu-central-003), and a bucket-restricted application key ID and secret. Use separate private buckets and keys for media and backups. Contabo: use eu2 (EU), usc1 (US Central), or sin1 (Singapore). Create a private bucket with restricted credentials first.</small><label>R2 account ID (R2 only)<input name="account"></label><label>Access key<input type="password" name="access_key" required autocomplete="new-password"></label><label>Secret key<input type="password" name="secret_key" required autocomplete="new-password"></label><button>Test and save</button></form></details>
</section>
@endforeach

<section class="panel"><h2>Verified encrypted uploads</h2><p>Run the host-side publisher-backup.sh script during an approved inactive-publisher maintenance window. These records verify archive upload checksums, not successful application restore.</p>
@forelse($backups as $b)<p>Backup #{{ $b->id }} · {{ number_format($b->bytes/1048576,1) }} MiB · {{ $b->created_at }}<small>{{ $b->object_key }} · SHA-256 {{ $b->sha256 }}</small></p>@empty<p>No verified uploads.</p>@endforelse

<p class="muted">Retention and off-site copies remain operator-managed. Download with platform:publisher-backup-download and restore to an isolated destination using platform:tenant-restore. Never upload the shared platform database to a publisher's bucket.</p></section>
@endsection
