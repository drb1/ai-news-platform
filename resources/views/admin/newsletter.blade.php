@extends('admin.layout')
@section('title','Reader settings')
@section('content')
<h1>Newsletter</h1>
<form method="post" action="{{ route('publisher.readerSettings.save') }}" class="card form-grid">@csrf
<label class="checkbox"><input type="checkbox" name="newsletter_enabled" value="1" @checked($site->newsletter_enabled)> Enable newsletter signup</label>
@if(app(\App\Editorial\Access::class)->role()==='owner'&&config('remote.mode'))
<input type="hidden" name="search_indexing" value="0">
<label class="checkbox"><input type="checkbox" name="search_indexing" value="1" @checked($site->search_indexing)> Allow public search indexing</label>
@endif
@unless(config('remote.mode'))
<p class="muted">Search indexing is managed separately through customer domain settings.</p>
@endunless
<p>Newsletter uses email confirmation; configure SMTP before enabling. This section manages subscriptions, not bulk newsletter delivery.</p><button class="button">Save settings</button></form>
<section class="card"><h2>Confirmed subscribers ({{ $subscribers->total() }})</h2>
@forelse($subscribers as $s)<p>{{ $s->email }} · {{ strtoupper($s->language) }} · {{ $s->confirmed_at }}</p>@empty<p>No confirmed subscribers yet.</p>@endforelse
{{ $subscribers->links() }}</section>
@endsection