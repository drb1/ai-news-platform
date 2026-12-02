@extends('admin.layout')
@section('title','Categories')
@section('content')
<h1>Categories</h1><section class="card cms-panel"><h2>New category</h2><form class="form-grid" method="post" action="{{ route('editorial.categories.create') }}">@csrf<div class="cms-fields"><label>URL slug<input name="slug" required></label><label>Nepali name<input name="name_ne" required></label><label>English name<input name="name_en" required></label></div><button class="button">Create category</button></form></section>
<section class="card"><h2>Existing categories</h2>@foreach($categories as $cat)<form class="form-grid cms-row" method="post" action="{{ route('editorial.categories.update',$cat) }}">@csrf<div class="cms-fields"><label>Slug ({{ $cat->articles_count }} articles)<input name="slug" value="{{ $cat->slug }}" required></label><label>Nepali name<input name="name_ne" value="{{ $cat->name_ne }}" required></label><label>English name<input name="name_en" value="{{ $cat->name_en }}" required></label></div><button class="button secondary">Save category</button></form>@endforeach {{ $categories->links() }}</section>
@endsection
