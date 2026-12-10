@extends('admin.layout')
@section('title','WordPress migration')
@section('content')
<h1>WordPress migration</h1>
<p class="muted">Import public published WordPress posts and their related editorial data. The source database is never modified. Preview first, then commit in small resumable batches.</p>
@if(!$job)
<p><a class="button" href="{{ route('publisher.wordpress.transfer') }}">Open self-service WordPress migration wizard</a></p>
<p><a class="button" href="{{ route('publisher.wordpress.recovery') }}">Open migration recovery</a></p>
<section class="card" data-bulk-dashboard data-status-url="{{ route('publisher.wordpress.bulkStatus',[],false) }}">
<h2>Bulk archive migration</h2>
<p class="muted">Monitor server-side migrations here. The secure operator command runs independently of this page. Refreshes automatically while the page is open.</p>
<label>Show runs <select data-bulk-filter><option value="all">All runs</option><option value="audit">Preflight audits</option><option value="issues">Needs review</option><option value="completed">Completed</option><option value="blocked">Blocked / interrupted</option></select></label>
<p data-bulk-message role="status">Loading migration status…</p>
<div class="table-scroll" role="region" aria-label="Migration records" tabindex="0"><table data-bulk-table hidden>
<thead><tr><th>Source / pass</th><th>Status</th><th>Progress</th><th>Imported</th><th>Skipped</th><th>Review</th><th>Held drafts</th><th>Quarantined</th><th>Missing media</th><th>Retries</th><th>Report</th></tr></thead>
<tbody data-bulk-rows></tbody>
</table></div>
<details><summary>Server-side migration instructions</summary><p>Restore the old database to an isolated MySQL/MariaDB snapshot, mount the old uploads privately, and run <code>php artisan news:wordpress-bulk --help</code> in the application container. Use <code>--preflight</code> for a complete read-only article audit with a CSV report, or <code>--resilient --execute</code> to import valid records and hold incomplete drafts. Use <code>--only-id=158</code> with a new source ID to retry a quarantined record after recovery. Existing drafts can be repaired in the article editor; the importer never overwrites them. Use <code>--incremental</code> for a new snapshot after a completed pass. Portable NDJSON is also supported via <code>news:cms-bulk --source=portable</code>. The web interface never requests database credentials.</p></details>
</section>
<section class="card">
<h2>Prepare an import</h2>
<form method="post" action="{{ route('publisher.wordpress.preview',[],false) }}" enctype="multipart/form-data">
@csrf
<div class="cms-fields">
<label>WordPress export (.json, .csv or .sql)<input type="file" name="export" accept=".json,.csv,.sql" required><small>Up to 32 MB. Use joined phpMyAdmin JSON/CSV or standard table INSERT dumps. Export only relevant editorial data; never upload passwords or plugin configuration.</small></label>
<label>WordPress uploads ZIP (optional)<input type="file" name="media" accept=".zip"><small>Up to 24 MB. Include relative paths such as 2026/12/photo.jpg or wp-content/uploads/2026/12/photo.jpg. No remote downloads.</small></label>
<label>Article selection<select name="limit"><option value="10">Latest 10</option><option value="100">Latest 100</option><option value="1000">Latest 1,000</option><option value="0">All in this export</option></select></label>
<label>Fallback language for ambiguous articles<select name="language"><option value="ne">Nepali</option><option value="en">English</option></select><small>Recognised WordPress language and Devanagari text take priority.</small></label>
</div>
<label><input type="checkbox" name="allow_missing_media" value="1"> Allow missing or unsupported images (references are retained privately for review)</label>
@if(config('lnn.deployment_role')==='staging')
<label><input type="checkbox" name="publish" value="1"> Publish imported articles on staging instead of saving drafts</label>
@endif
<p>Imported articles are automatically queued for translation into the opposite language, subject to the publisher's AI licence and daily limits. Generated translations require editorial approval. @if(config('lnn.deployment_role')!=='production') This deployment can translate at most 80 distinct articles in total (including existing attempts). Importing additional original articles remains available. @endif Imported comments require manual moderation. Existing articles are never overwritten. Additional categories and tags are retained as migration metadata; the primary category is mapped to the newsroom.</p>
<button class="button" type="submit">Validate and preview</button>
</form>
</section>
<section class="card"><h2>Import history</h2>
@forelse($jobs as $item)
<p><a href="{{ route('publisher.wordpress.show',$item) }}">Import #{{ $item->id }}</a> · {{ ucfirst($item->status) }} · {{ $item->processed }} / {{ $item->total }} processed · {{ $item->created_at }} · <a href="{{ route('publisher.wordpress.report',$item,false) }}">CSV report</a></p>
@empty
<p>No imports yet.</p>
@endforelse
{{ $jobs->links() }}
</section>
@else
<a href="{{ route('publisher.wordpress.index') }}">← All imports</a>
<section class="card"><h2>Import #{{ $job->id }} · {{ ucfirst($job->status) }}</h2>
<p data-import-status>{{ $job->processed }} / {{ $job->total }} articles processed. {{ $job->imported }} imported · {{ $job->skipped }} skipped.</p>
<progress data-import-progress max="{{ $job->total }}" value="{{ $job->processed }}" style="width:100%"></progress>
<p><a href="{{ route('publisher.wordpress.report',$job,false) }}">Download CSV report</a></p>
<p>Mode: {{ $job->publish?'Published staging pilot':'Drafts' }} · Available in export: {{ $job->report['available'] }}</p>
<p>New: {{ $job->report['new'] }} · Existing: {{ $job->report['existing'] }} · Conflicts: {{ $job->report['conflicts'] }} · Missing media: {{ $job->report['missing_media'] }} · Comments: {{ $job->report['comments'] }}</p>
@if($job->report['prefix'])
<p>Detected prefix: {{ $job->report['prefix'] }}</p>
@endif
@if(in_array($job->status,['ready','running'],true)&&(int)$job->user_id===(int)auth()->id())
@if($job->report['conflicts']>0||($job->report['missing_media']>0&&!$job->allow_missing_media))
<div class="error">Import blocked. Resolve conflicts or supply media, then prepare a new preview. No articles have been overwritten.</div>
@else
<form method="post" action="{{ route('publisher.wordpress.advance',$job,false) }}" data-wordpress-advance>
@csrf
<button type="submit" class="button">{{ $job->processed?'Continue import':'Start import' }}</button>
</form>
<p class="muted">The import advances in small batches while this page is open. You can leave and resume later; each completed article is committed with its progress.</p>
@endif
<form method="post" action="{{ route('publisher.wordpress.cancel',$job,false) }}">
@csrf
<button type="submit" class="button secondary">Cancel remaining import</button>
</form>
@endif
</section>
@if($job->report['warnings'])
<section class="card"><h2>Validation warnings</h2><ul>
@foreach($job->report['warnings'] as $warning)
<li>{{ $warning }}</li>
@endforeach
</ul></section>
@endif
<section class="card"><h2>Article preview (first 100)</h2><div class="table-scroll" role="region" aria-label="Migration records" tabindex="0"><table><thead><tr><th>Legacy ID</th><th>Headline</th><th>Category</th><th>Language</th><th>UTC date</th><th>State</th><th>Missing images</th><th>Comments</th><th>Details</th></tr></thead><tbody>
@foreach($job->report['preview'] as $row)
<tr><td>{{ $row['id'] }}</td><td>{{ $row['title'] }}</td><td>{{ $row['category'] }}</td><td>{{ $row['language'] }}</td><td>{{ $row['date'] }}</td><td>{{ $row['status'] }}</td><td>{{ $row['missing'] }}</td><td>{{ $row['comments'] }}</td><td>{{ $row['details']??'' }}</td></tr>
@endforeach
</tbody></table></div></section>
@if($job->report['results'])
<section class="card"><h2>Committed results</h2><div class="table-scroll" role="region" aria-label="Migration records" tabindex="0"><table><thead><tr><th>Legacy ID</th><th>Outcome</th><th>Imported comments</th></tr></thead><tbody>
@foreach(array_slice($job->report['results'],-100) as $result)
<tr><td><a href="{{ route('admin.edit',$result['article_id']) }}">{{ $result['id'] }}</a></td><td>{{ $result['status'] }}</td><td>{{ $result['comments'] }}</td></tr>
@endforeach
</tbody></table></div></section>
@endif
@endif
<script src="/js/wordpress-import.js?v=1" defer></script>
<script src="/js/bulk-migration.js?v=2" defer></script>
@endsection
