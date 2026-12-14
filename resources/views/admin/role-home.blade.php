@extends('admin.layout')
@section('title','Newsroom overview')
@section('content')
<div class="section-heading"><div><span class="eyebrow">EDITORIAL WORKSPACE</span><h1>Newsroom overview</h1><p>Welcome, {{ auth()->user()->name }}. Use the navigation to open the editorial tools assigned to your role.</p></div></div>
<section class="card"><h2>Your access</h2><p>Your role has no article-list permission. You can use the modules shown in the sidebar. Ask your publisher owner if additional access is required.</p></section>
@endsection
