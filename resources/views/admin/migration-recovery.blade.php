@extends('admin.layout')
@section('title','Migration recovery')
@section('content')
<h1>Migration recovery</h1>
<p><a href="{{ route('publisher.wordpress.index') }}">← WordPress migration</a> · <a href="{{ route('publisher.wordpress.recoveryReport') }}">Download unresolved CSV</a></p>
<section class="card"><h2>Default story card placeholder</h2>
<p>Optional publisher-owned image from the media library. It is only a card placeholder, never recorded as an original article photograph.</p>
<form method="post" action="{{ route('publisher.wordpress.recoveryPlaceholder') }}">@csrf
<label>Media asset ID (blank restores text placeholder)<input type="number" min="1" name="asset_id" value="{{ app(\App\Tenancy\CurrentSite::class)->get()->publisher_profile['recovery_placeholder_asset_id']??'' }}"></label>
<button class="button" type="submit">Save placeholder</button></form>
<p><a href="{{ route('editorial.media') }}">Media library</a> · Operator cleanup: <code>php artisan news:cleanup-missing-media --help</code> (preview first).</p>
</section>
<section class="card"><h2>Held imported drafts</h2>
<p>{{ $counts['all'] }} unresolved · {{ $counts['media'] }} media-only candidates · {{ $counts['manual'] }} need individual review</p>
<p>Original text, dates and IDs are preserved. Selecting an article acknowledges that its recorded missing images or conversions are acceptable. Empty or untitled content cannot be bulk approved. Existing website placeholders are used where no featured image exists.</p>
<p>Operator: <code>php artisan news:recover-media --help</code> previews or restores exact local originals without publication. No remote downloads or AI rewriting.</p>
<nav><a href="?filter=all">All</a> · <a href="?filter=media">Media-only</a> · <a href="?filter=manual">Manual review</a></nav>
<form method="post" action="{{ route('publisher.wordpress.recoveryApprove') }}">@csrf
<div style="overflow:auto"><table><thead><tr><th>Approve</th><th>Legacy ID</th><th>Headline</th><th>Issues</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td>@if($row['eligible'])<input aria-label="Select {{ $row['article']->legacy_id }}" type="checkbox" name="items[]" value="{{ $row['article']->id }}:{{ $row['article']->revision }}" data-recovery-item>@else Manual @endif</td><td>{{ $row['article']->legacy_id }}</td><td><a href="{{ route('admin.edit',$row['article']) }}">{{ $row['article']->title }}</a></td><td>{{ implode('; ',$row['issues']) }}</td></tr>
@empty<tr><td colspan="4">No matching drafts.</td></tr>@endforelse
</tbody></table></div>
@if(count($rows))
<p><button type="button" class="button secondary" data-recovery-select>Select eligible on this page</button></p>
<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed the selected records and accept the media limitations.</label></p>
<p><label><input type="checkbox" name="publish" value="1"> Publish using original dates (otherwise keep reviewed drafts)</label></p>
<button type="submit" class="button">Approve selected articles</button>
@endif
</form>
<p>Page {{ $page }} of {{ max(1,(int)ceil($total/50)) }} · @if($page>1)<a href="?filter={{ $filter }}&amp;page={{ $page-1 }}">Previous</a> · @endif @if($page*50<$total)<a href="?filter={{ $filter }}&amp;page={{ $page+1 }}">Next</a>@endif</p>
</section><script src="/js/migration-recovery.js" defer></script>
@endsection
