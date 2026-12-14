<div data-transfer-content data-state="{{ $transfer->status }}" data-expired="{{ $transfer->expires_at->isPast()?1:0 }}">
<section class="card"><div data-transfer-metrics><h2>2. Transfer #{{ $transfer->id }} · {{ str_replace('_',' ',$transfer->status) }}</h2>
<p>Source: {{ $transfer->source_url??'Waiting for connector' }} · Token expires {{ $transfer->expires_at->format('Y-m-d H:i') }}</p>
@if($transfer->incremental_baseline!==null)<p><strong>Incremental transfer</strong> · protected historical IDs through {{ $transfer->incremental_baseline }} · fallback category {{ $transfer->incremental_fallback }}. Historical records are compared only; new records become drafts until released.</p>@endif
<p>Preflight {{ $transfer->audited }} / {{ $transfer->total }} · Import {{ $transfer->processed }} / {{ $transfer->total }}</p>
@if(in_array($transfer->status,['importing','completed'],true))<p>Drafts created: {{ (int)($importCounts['imported_ready']??0)+(int)($importCounts['imported_held']??0) }} · Ready drafts {{ $importCounts['imported_ready']??0 }} · Held drafts {{ $importCounts['imported_held']??0 }} · Other records accounted for {{ max(0,$transfer->processed-(int)($importCounts['imported_ready']??0)-(int)($importCounts['imported_held']??0)) }}</p>@endif
<progress aria-label="Preflight progress" max="{{ max(1,$transfer->total) }}" value="{{ $transfer->audited }}" style="width:100%"></progress>
<progress aria-label="Import progress" data-total="{{ $transfer->total }}" max="{{ max(1,$transfer->total) }}" value="{{ $transfer->processed }}" style="width:100%"></progress>
<p>{{ $transfer->ready }} ready · {{ $transfer->held }} held · {{ $transfer->quarantined }} quarantined · {{ $transfer->existing }} existing / changed</p>
<p>Available local disk: {{ $freeBytes===false?'Unknown':number_format($freeBytes/1073741824,1).' GiB' }}. @if($freeBytes!==false && $transfer->media_bytes>max(0,$freeBytes-15360*1048576)) <strong>Storage warning:</strong> estimated transferred media exceeds the space above the safety reserve. Arrange additional storage before approval. @endif</p>
<p>Media received during preflight: {{ number_format($transfer->media_bytes/1048576,1) }} MiB (before duplication, watermark cache or database overhead). A 15 GiB local free-space reserve is enforced per request. No articles or paid translations are created during preflight.</p>
<p class="muted">Last recorded change: {{ $transfer->updated_at?->format('d M Y H:i:s') }} UTC. The source connector must be running for progress to advance.</p></div>
<p><a class="button secondary" href="{{ route('publisher.wordpress.transferShow',$transfer) }}">Refresh manually</a> <a href="{{ route('publisher.wordpress.transferReport',$transfer) }}">Download report (CSV)</a></p>
@if($transfer->status==='awaiting_approval')
<form method="post" action="{{ route('publisher.wordpress.transferApprove',$transfer) }}">@csrf
<label><input type="checkbox" name="confirm" value="1" required> I have reviewed the preflight report and authorise importing the listed source records as drafts.</label>
<button class="button" type="submit">Approve import</button></form>
<p>Connector v1.2 waits for approval and resumes automatically if running. With an older or paused connector, return to WordPress → Tools → News Platform Migration and click Start / Resume. A changed article or image still blocks import.</p>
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
<div data-transfer-recent>
@if($transfer->status==='importing'&&!$transfer->processed)<p role="status">Import approved; waiting for the first source record. If the counter stays at zero, check the WordPress connector status and click Start / Resume if needed. The preflight does not store the full source media, so the source connector must send the second pass.</p>@endif
@if(count($recent))
<h3>{{ in_array($transfer->status,['importing','completed'],true)?'Recently processed import records':'Recent preflight records' }}</h3><div class="table-scroll" role="region" aria-label="Migration records" tabindex="0"><table><thead><tr><th>Legacy ID</th><th>Headline</th><th>Status</th><th>Details</th></tr></thead><tbody>
@foreach($recent as $i)<tr><td>{{ $i->legacy_id }}</td><td>{{ $i->report['title']??'' }}</td><td>{{ $i->state }}</td><td>{{ $i->report['details']??'' }}</td></tr>@endforeach
</tbody></table></div>
@endif
</div>
</section>
@if(in_array($transfer->status,['completed','revoked'],true))
<p><a class="button" href="{{ route('publisher.wordpress.transfer') }}">Start another migration</a></p>
@endif
@if($transfer->status==='completed')
<section class="card"><h2>3. Review and release verified drafts</h2>
<p>All imports are drafts until explicitly published. Ready records can be released in batches of 50, preserving original publication dates. Held records require <a href="{{ route('publisher.wordpress.recovery') }}">migration recovery</a>. Changed records are skipped. Publication enables translation eligibility under existing limits.</p>
@if(count($items))
<form method="post" action="{{ route('publisher.wordpress.transferRelease',$transfer) }}">@csrf
<div class="table-scroll" role="region" aria-label="Migration records" tabindex="0"><table><thead><tr><th>Select</th><th>Legacy ID</th><th>Headline</th></tr></thead><tbody>
@foreach($items as $i)<tr><td><input type="checkbox" data-recovery-item name="items[]" value="{{ $i->id }}" aria-label="Select {{ $i->legacy_id }}"></td><td>{{ $i->legacy_id }}</td><td><a href="{{ route('admin.edit',$i->article_id) }}">{{ $i->report['title']??'' }}</a></td></tr>@endforeach
</tbody></table></div>
<button type="button" class="button secondary" data-recovery-select>Select this batch</button>
<label><input type="checkbox" name="confirm" value="1" required> I approve publication of the selected drafts.</label>
<button class="button">Publish selected drafts</button></form>
@else<p>No ready drafts on this page.</p>@endif
{{ $items->links() }}
</section>
@endif
</div>
