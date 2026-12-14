@extends('admin.layout')
@section('title','WordPress migration wizard')
@section('content')
<h1>WordPress migration wizard</h1>
<p><a href="{{ route('publisher.wordpress.index') }}">← All WordPress imports</a> · <a href="{{ route('publisher.wordpress.transferPlugin') }}">Download WordPress connector v1.2 (.zip)</a></p>
<section class="card"><h2>1. Connect the old website</h2>
<p>Install the ZIP in the old WordPress dashboard (Plugins → Add New → Upload Plugin). Activate it, then open Tools → News Platform Migration. Enter this publisher's HTTPS endpoint and the one-time transfer token. No database password is required.</p>
<p><label>Receiver URL <input readonly value="https://{{ app(\App\Tenancy\CurrentSite::class)->get()->domain }}/migration/wordpress/receive"></label></p>
@if($token)<p><label>Copy this token now (shown only once) <input readonly value="{{ $token }}" autocomplete="off"></label></p><p>Keep this credential private. It expires in 30 days and is valid only for this publisher.</p>@endif
@if(!$transfer)
<form method="post" action="{{ route('publisher.wordpress.transferCreate') }}">@csrf
@if($incrementalSource)
<p>Previous completed source: {{ $incrementalSource->source_url }} (transfer #{{ $incrementalSource->id }}, through ID {{ $incrementalSource->through }}).</p>
<label>Migration mode <select name="mode"><option value="incremental" selected>Incremental — new articles only; review historical differences</option><option value="full">Full archive transfer — use only for an intentional new import</option></select></label>
<label>Existing fallback category for incremental review drafts <select name="fallback_category" required>@foreach($fallbackCategories as $category)<option value="{{ $category->slug }}" @selected($category->slug==='news')>{{ $category->name_en }} ({{ $category->slug }})</option>@endforeach</select></label>
<p>Incremental mode keeps the original source and language, does not restore missing historical IDs or create categories, and never overwrites existing articles. Upgrade the source connector to v1.2 first.</p>
@endif
<label>Fallback article language <select name="language"><option value="ne">Nepali</option><option value="en">English</option></select></label>
<button class="button" type="submit">Create transfer token</button>
</form>
@endif
</section>
@if($transfer)
<div data-transfer-live data-url="{{ route('publisher.wordpress.transferProgress',$transfer, false) }}" data-transfer-id="{{ $transfer->id }}">
<p data-transfer-connection role="status" class="muted">Live progress updates every 5 seconds while this page is visible.</p>
@include('admin.wordpress-transfer-progress')
</div>
@endif
<section class="card"><h2>Transfer history</h2>
@forelse($transfers as $t)<p><a href="{{ route('publisher.wordpress.transferShow',$t) }}">Transfer #{{ $t->id }}</a> · <span data-transfer-history="{{ $t->id }}">{{ $t->status }} · {{ $t->processed }}/{{ $t->total }} imported or accounted for</span></p>@empty<p>No transfers yet.</p>@endforelse
{{ $transfers->links() }}</section>
<script src="/js/migration-recovery.js" defer></script>
<script src="/js/wordpress-transfer-live.js?v=1" defer></script>
@endsection
