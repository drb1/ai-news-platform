@extends('admin.layout')
@section('title','Website notices')
@section('content')
<div class="card"><h1>Website notices</h1><p class="muted">Opening notices are displayed in ascending rank order (rank 1 first). Readers can dismiss each notice or close the stack.</p><a class="button" href="{{ route('editorial.notices.new') }}">Create notice</a></div>
@forelse($notices as $n)
<section class="card"><strong>Rank {{ $n->rank }} · {{ $n->title }}</strong><p>{{ $n->active?'Enabled':'Disabled' }} @if($n->starts_at) · Starts {{ $n->starts_at }} @endif @if($n->ends_at) · Ends {{ $n->ends_at }} @endif</p><p>{{ \Illuminate\Support\Str::limit($n->body??'',150) }}</p><div class="admin-links"><a class="button secondary" href="{{ route('editorial.notices.edit',$n) }}">Edit</a><form method="post" action="{{ route('editorial.notices.delete',$n) }}" onsubmit="return confirm('Delete this notice?')">@csrf @method('DELETE')<button class="button secondary">Delete</button></form></div></section>
@empty <div class="card">No notices yet.</div>
@endforelse
{{ $notices->links() }}
@endsection
