@extends('customer.layout')
@section('content')
<h1>#{{ $ticket->id }} {{ $ticket->subject }}</h1><p>{{ $ticket->kind }} · {{ $ticket->status }}</p><section class="card">@foreach($messages as $m)<article><strong>{{ ucfirst($m->author) }} · {{ $m->created_at }}</strong><p style="white-space:pre-wrap">{{ $m->body }}</p></article>@endforeach {{ $messages->links() }}</section>@if($ticket->status!=='closed')<form method="post" action="{{ route('platform.customer.ticket.reply',$ticket->id) }}">@csrf<label>Reply <textarea name="body" maxlength="5000" required></textarea></label><button>Send reply</button></form>@endif
@endsection
