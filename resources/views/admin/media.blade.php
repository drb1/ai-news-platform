@extends('admin.layout')
@section('title','Media library')
@section('content')
<h1>Media library</h1><section class="card cms-panel"><h2>Upload image</h2><form class="form-grid" enctype="multipart/form-data" method="post" action="{{ route('editorial.media.upload') }}">@csrf<div class="cms-fields"><label>File (JPEG, PNG, WebP; up to 5 MB)<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><label>Display name<input name="name" required></label><label>Alt text<input name="alt_text"></label><label>Photo credit<input name="credit"></label></div><button class="button">Upload</button></form></section>
<div class="media-grid">@forelse($assets as $asset)<article class="card"><img src="{{ route('editorial.media.image',$asset) }}" alt="{{ $asset->alt_text }}" loading="lazy"><strong>{{ $asset->name }}</strong><small class="muted cms-block">{{ $asset->credit }}</small></article>@empty<p>No uploaded images.</p>@endforelse</div>{{ $assets->links() }}
@endsection
