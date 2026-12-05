@extends('platform.layout')
@section('title','Publisher enquiries')
@section('content')
<h1>Publisher enquiries</h1><p>Review incoming requests, provision publishers through the existing Publishers section, then link the created organisation here. No payment is collected by an enquiry.</p>
@forelse($enquiries as $e)
<section class="panel"><h2>{{ $e->publisher }}</h2><p>{{ $e->contact }} · {{ $e->email }} · {{ $e->domain }}</p><p>{{ $e->hosting }} · {{ $e->licence }} · {{ $e->created_at }}</p><p>{{ $e->message }}</p>
@if($e->status==='approved'&&!$e->organisation_id)<p><a href="{{ route('platform.organisations',['enquiry'=>$e->id]) }}">Provision this approved enquiry</a></p>@endif
<form method="post" action="{{ route('platform.enquiries.update',$e->id) }}">@csrf<label>Status<select name="status">@foreach(['new','contacted','approved','provisioned','closed'] as $status)<option value="{{ $status }}" @selected($e->status===$status)>{{ ucfirst($status) }}</option>@endforeach</select></label><label>Linked publisher<select name="organisation_id"><option value="">Not provisioned</option>@foreach($organisations as $org)<option value="{{ $org->id }}" @selected($e->organisation_id===$org->id)>{{ $org->name }}</option>@endforeach</select></label><button>Save status</button></form></section>
@empty
<p>No enquiries.</p>
@endforelse
{{ $enquiries->links() }}
@endsection
