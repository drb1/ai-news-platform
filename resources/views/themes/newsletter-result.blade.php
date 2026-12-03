@extends('layout')
@section('title','Newsletter')
@section('content')
<section class="card login"><h1>{{ $message }}</h1><a href="{{ route('home') }}">Return home</a></section>
@endsection