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
