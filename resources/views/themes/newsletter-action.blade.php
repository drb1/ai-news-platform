@extends('layout')
@section('title',$confirm?'Confirm subscription':'Unsubscribe')
@section('content')
<section class="card login"><h1>{{ $confirm?'Confirm newsletter subscription':'Unsubscribe from newsletter' }}</h1>
<form method="post" action="{{ route($confirm?'newsletter.confirm':'newsletter.unsubscribe',$token) }}">@csrf<button class="button">{{ $confirm?'Confirm subscription':'Unsubscribe' }}</button></form></section>
@endsection