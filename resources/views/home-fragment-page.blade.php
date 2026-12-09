@extends('layout')
@section('title',app(\App\Themes\Design::class)->current()['name'])
@section('content')
{!! $homepageContent !!}
@endsection
