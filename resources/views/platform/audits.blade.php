@extends('platform.layout')
@section('title','Audit trail')
@section('content')
<h1>Administrative audit trail</h1><section class="panel">@include('platform.audit-table'){{ $audits->links() }}</section>
@endsection
