@extends('admin.layout')
@section('title','Categories')
@section('content')
<div class="section-heading"><div><span class="eyebrow">CONTENT MANAGEMENT</span><h1>Categories</h1><p class="muted">Manage bilingual categories and province assignments.</p></div></div>
<section class="card cms-panel"><h2>New category</h2><form class="form-grid" method="post" action="{{ route('editorial.categories.create') }}">@csrf<div class="cms-fields"><label>URL slug<input name="slug" required maxlength="100" placeholder="e.g. province-koshi"></label><label>Nepali name<input name="name_ne" required maxlength="150"></label><label>English name<input name="name_en" required maxlength="150"></label></div><div><button class="button">Create category</button></div></form></section>
<section class="card"><div class="section-heading"><div><h2>Existing categories</h2><p class="muted">{{ $categories->total() }} categories found. Article counts include primary and additional assignments.</p></div></div>
<form class="cms-filters" method="get" action="{{ route('editorial.categories') }}"><label>Search categories<input name="q" value="{{ $q }}" maxlength="100" placeholder="Name or slug"></label><div class="newsroom-actions"><button class="button secondary">Search</button>@if($q!=='')<a class="small-link" href="{{ route('editorial.categories') }}">Clear</a>@endif</div></form>
@forelse($categories as $cat)
<div class="cms-row newsroom-category-row">
<form class="form-grid" method="post" action="{{ route('editorial.categories.update',$cat) }}">@csrf
<div class="cms-fields"><label>Slug<input name="slug" value="{{ $cat->slug }}" required maxlength="100"></label><label>Nepali name<input name="name_ne" value="{{ $cat->name_ne }}" required maxlength="150"></label><label>English name<input name="name_en" value="{{ $cat->name_en }}" required maxlength="150"></label></div>
<div class="newsroom-actions"><button class="button secondary">Save category</button><span class="muted">{{ $cat->articles_count }} {{ $cat->articles_count===1?'article':'articles' }}</span>@if($cat->articles_count>0&&app(\App\Editorial\Access::class)->canReadArticles())<a class="small-link" href="{{ route('admin.index',['category'=>$cat->id]) }}">View articles</a>@endif</div></form>
@if(app(\App\Editorial\Access::class)->can('categories.delete') && !$cat->articles_count)
<details class="newsroom-delete"><summary>Delete unused category</summary><p class="muted">Deletion is permanent. Categories referenced by layouts or revision history cannot be deleted.</p><form method="post" class="form-grid" action="{{ route('editorial.categories.delete',$cat) }}">@csrf @method('DELETE')<label>Type {{ $cat->slug }} to confirm<input name="confirm_slug" required autocomplete="off"></label><div><button class="button newsroom-danger">Delete category</button></div></form></details>
@endif
</div>
@empty
<div class="empty">No categories match your search.</div>
@endforelse
{{ $categories->links() }}</section>
@endsection
