@extends('admin.layout')
@section('title','Website management')
@section('content')
<div class="section-heading"><div><span class="eyebrow">CUSTOMER WEBSITE MANAGEMENT</span><h1>{{ app(\App\Tenancy\CurrentSite::class)->get()->name }}</h1><p>Manage website setup, integrations and hosting. Editorial content and staff permissions remain in the newsroom.</p></div></div>
<section class="card"><h2>Website configuration</h2><p><a href="{{ route('design.index') }}">Website design</a> · <a href="{{ route('publisher.profile') }}">Publisher profile</a> · <a href="{{ route('publisher.integrations') }}">Integrations</a></p></section>
<section class="card"><h2>Hosting &amp; migration</h2><p><a href="{{ route('publisher.storage.index') }}">Storage &amp; backups</a> · <a href="{{ route('publisher.cdn.index') }}">CDN delivery</a> · <a href="{{ route('publisher.monitoring') }}">Monitoring</a> · <a href="{{ route('publisher.wordpress.index') }}">WordPress migration</a></p></section>
@if((int)app(\App\Tenancy\CurrentSite::class)->id()===(int)app(\App\Tenancy\CurrentSite::class)->get()->organisation->websites()->min('id'))
<section class="card"><h2>AI services &amp; legacy billing</h2><p><a href="{{ route('billing.index') }}">AI service credentials, usage and billing</a></p></section>
@endif
@endsection
