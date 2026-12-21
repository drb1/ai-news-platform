@extends('admin.layout')
@section('title','Website notice')
@section('content')
<section class="card"><h1>{{ $notice->exists?'Edit notice':'Create notice' }}</h1>
<form class="form-grid" method="post" enctype="multipart/form-data" action="{{ $notice->exists?route('editorial.notices.update',$notice):route('editorial.notices.store') }}">@csrf
<p class="muted">The public popup displays only the uploaded image and a close icon. Each image is shown separately in rank order. Once a reader dismisses a notice on any page, that notice will not appear again in the same browser for this website, even if it is edited. Create a new notice to show a new announcement. Add a destination link to open it in a new tab when the image is clicked. Notices without an image are not displayed; the title is used for accessibility. Existing message and video values are retained but not shown in the popup.</p>
<label>Title<input name="title" required maxlength="200" value="{{ old('title',$notice->title) }}"></label>
<label>Message (optional, not shown in popup)<textarea name="body" rows="5" maxlength="5000">{{ old('body',$notice->body) }}</textarea></label>
<label>Rank (1 appears first)<input type="number" name="rank" min="1" max="9999" required value="{{ old('rank',$notice->rank??1) }}"></label>
<label>Image (required to display a public popup)<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif"></label>
@if($notice->media)<img src="{{ route('editorial.media.image',$notice->media) }}" alt="{{ $notice->title }}" style="max-width:240px"><label class="checkbox"><input type="checkbox" name="remove_image" value="1">Remove image</label>@endif
<label>Video URL (optional, not shown in popup)<input type="url" name="video_url" maxlength="2048" value="{{ old('video_url',$notice->video_url) }}"></label>
<label>Destination link (optional)<input type="url" name="link_url" maxlength="2048" value="{{ old('link_url',$notice->link_url) }}"></label>
<label>Starts at (optional)<input type="datetime-local" name="starts_at" value="{{ old('starts_at',$notice->starts_at?->format('Y-m-d\TH:i')) }}"></label>
<label>Ends at (optional)<input type="datetime-local" name="ends_at" value="{{ old('ends_at',$notice->ends_at?->format('Y-m-d\TH:i')) }}"></label>
<input type="hidden" name="active" value="0"><label class="checkbox"><input type="checkbox" name="active" value="1" @checked(old('active',$notice->active))>Enable notice</label>
<button class="button">Save notice</button><a href="{{ route('editorial.notices') }}">Cancel</a>
</form></section>
@endsection
