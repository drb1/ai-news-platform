@extends('admin.layout')
@section('title','WordPress migration wizard')
@section('content')
<h1>WordPress migration wizard</h1>
<p><a href="{{ route('publisher.wordpress.index') }}">← All WordPress imports</a> · <a href="{{ route('publisher.wordpress.transferPlugin') }}">Download WordPress connector plugin (.zip)</a></p>
<section class="card"><h2>1. Connect the old website</h2>
<p>Install the ZIP in the old WordPress dashboard (Plugins → Add New → Upload Plugin). Activate it, then open Tools → News Platform Migration. Enter this publisher's HTTPS endpoint and the one-time transfer token. No database password is required.</p>
<p><label>Receiver URL <input readonly value="https://{{ app(\App\Tenancy\CurrentSite::class)->get()->domain }}/migration/wordpress/receive"></label></p>
@if($token)<p><label>Copy this token now (shown only once) <input readonly value="{{ $token }}" autocomplete="off"></label></p><p>Keep this credential private. It expires in 30 days and is valid only for this publisher.</p>@endif
@if($transfer && in_array($transfer->status,['completed','revoked'],true))
<p><a class="button" href="{{ route('publisher.wordpress.transfer') }}">Start another migration</a></p>
@endif
@if(!$transfer)
<form method="post" action="{{ route('publisher.wordpress.transferCreate') }}">@csrf
<label>Fallback article language <select name="language"><option value="ne">Nepali</option><option value="en">English</option></select></label>
<button class="button" type="submit">Create transfer token</button>
</form>
@endif
</section>
@if($transfer)
<section class="card"><h2>2. Transfer #{{ $transfer->id }} · {{ str_replace('_',' ',$transfer->status) }}</h2>
<p>Source: {{ $transfer->source_url??'Waiting for connector' }} · Token expires {{ $transfer->expires_at->format('Y-m-d H:i') }}</p>
<p>Preflight {{ $transfer->audited }} / {{ $transfer->total }} · Import {{ $transfer->processed }} / {{ $transfer->total }}</p>
<progress max="{{ max(1,$transfer->total) }}" value="{{ $transfer->audited }}" style="width:100%"></progress>
<progress max="{{ max(1,$transfer->total) }}" value="{{ $transfer->processed }}" style="width:100%"></progress>
<p>{{ $transfer->ready }} ready · {{ $transfer->held }} held · {{ $transfer->quarantined }} quarantined · {{ $transfer->existing }} existing / changed</p>
<p>Available local disk: {{ $freeBytes===false?'Unknown':number_format($freeBytes/1073741824,1).' GiB' }}. @if($freeBytes!==false && $transfer->media_bytes>max(0,$freeBytes-15360*1048576)) <strong>Storage warning:</strong> estimated transferred media exceeds the space above the safety reserve. Arrange additional storage before approval. @endif</p>
<p>Media received during preflight: {{ number_format($transfer->media_bytes/1048576,1) }} MiB (before duplication, watermark cache or database overhead). A 15 GiB local free-space reserve is enforced per request. No articles or paid translations are created during preflight.</p>
<p><a class="button secondary" href="{{ route('publisher.wordpress.transferShow',$transfer) }}">Refresh progress</a> <a href="{{ route('publisher.wordpress.transferReport',$transfer) }}">Download report (CSV)</a></p>
@if($transfer->status==='awaiting_approval')
<form method="post" action="{{ route('publisher.wordpress.transferApprove',$transfer) }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> I have reviewed the preflight report and authorise importing the listed source records as drafts.</label>
<button class="button" type="submit">Approve import</button></form>
<p>After approval, resume the source WordPress plugin. A changed article or image blocks the import rather than silently replacing the reviewed source.</p>
@endif
@if(in_array($transfer->status,['created','preflight','awaiting_approval','importing'],true))
<p>An unfinished transfer already exists. Continue with your saved token, or renew it if lost or expired. Renewing the token does not restart the preflight or import.</p>
@if($transfer->expires_at->isPast())<p role="status"><strong>Token expired.</strong> Renew it before resuming the source connector.</p>@endif
@if((int)$transfer->user_id===(int)auth()->id())
<form method="post" action="{{ route('publisher.wordpress.transferRotate',$transfer) }}">@csrf<button class="button secondary">Rotate / renew token</button></form>
<p class="muted">Renewal invalidates the old token. Paste the new token into the same WordPress connector.</p>
@else
<p class="muted">The owner who created this transfer can renew its token. Alternatively, revoke the transfer and create a new one.</p>
@endif
<form method="post" action="{{ route('publisher.wordpress.transferRevoke',$transfer) }}">@csrf<button class="button secondary">Revoke and stop transfer (retains committed drafts)</button></form>
@endif
@if(count($recent))
<h3>Recent records</h3><div style="overflow:auto"><table><thead><tr><th>Legacy ID</th><th>Headline</th><th>Status</th><th>Details</th></tr></thead><tbody>
@foreach($recent as $i)<tr><td>{{ $i->legacy_id }}</td><td>{{ $i->report['title']??'' }}</td><td>{{ $i->state }}</td><td>{{ $i->report['details']??'' }}</td></tr>@endforeach
</tbody></table></div>
@endif
</section>
@if($transfer->status==='completed')
<section class="card"><h2>3. Review and release verified drafts</h2>
<p>All imports are drafts until explicitly published. Ready records can be released in batches of 50, preserving original publication dates. Held records require <a href="{{ route('publisher.wordpress.recovery') }}">migration recovery</a>. Changed records are skipped. Publication enables translation eligibility under existing limits.</p>
@if(count($items))
<form method="post" action="{{ route('publisher.wordpress.transferRelease',$transfer) }}">@csrf
<div style="overflow:auto"><table><thead><tr><th>Select</th><th>Legacy ID</th><th>Headline</th></tr></thead><tbody>
@foreach($items as $i)<tr><td><input type="checkbox" data-recovery-item name="items[]" value="{{ $i->id }}" aria-label="Select {{ $i->legacy_id }}"></td><td>{{ $i->legacy_id }}</td><td><a href="{{ route('admin.edit',$i->article_id) }}">{{ $i->report['title']??'' }}</a></td></tr>@endforeach
</tbody></table></div>
<button type="button" class="button secondary" data-recovery-select>Select this batch</button>
<label><input type="checkbox" name="confirm" value="1" required> I approve publication of the selected drafts.</label>
<button class="button">Publish selected drafts</button></form>
@else<p>No ready drafts on this page.</p>@endif
{{ $items->links() }}
</section>
@endif
@endif
<section class="card"><h2>Transfer history</h2>
@forelse($transfers as $t)<p><a href="{{ route('publisher.wordpress.transferShow',$t) }}">Transfer #{{ $t->id }}</a> · {{ $t->status }} · {{ $t->processed }}/{{ $t->total }} imported or accounted for</p>@empty<p>No transfers yet.</p>@endforelse
{{ $transfers->links() }}</section>
<script src="/js/migration-recovery.js" defer></script>
@endsection
