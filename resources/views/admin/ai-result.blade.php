@php
    $state=$job?\App\Editorial\AiGeneration::effectiveStatus($job):null;
@endphp
@if(in_array($state,['queued','started'],true))
    <p role="status" data-ai-pending="{{ $job->id }}">{{ $state==='started'?'Generating…':'Queued — waiting for AI worker.' }}</p>
    @if($out)
        <p class="muted">The earlier output remains available while the replacement is generated.</p>
    @endif
@elseif($out)
<details @if($kind==='editor') open @endif><summary>Review output</summary>@if($kind==='editor')<div class="ai-output"><b>Suggested headline</b><p>{{ $out->payload['headline'] }}</p><b>Edited article</b>@if(isset($out->payload['edited_body_html']))
<div class="formatted">{!! \App\Editorial\ArticleText::sanitize($out->payload['edited_body_html']) !!}</div>
@else
<p class="preserve">{{ $out->payload['edited_body'] }}</p>
@endif
<b>SEO description</b><p>{{ $out->payload['seo_description'] }}</p><small>Review the changes before applying. Approval copies the suggestions into the unsaved article editor; only saving the article updates its status or live content.</small></div>@elseif($kind==='summary')<ul>@foreach($out->payload['points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@elseif($kind==='translation')<div class="ai-output"><b>{{ $out->payload['title'] }}</b>
@if(isset($out->payload['body_html']))
    <div class="formatted translation-preview">{!! \App\Editorial\ArticleText::sanitize($out->payload['body_html']) !!}</div>
@else
    <p class="preserve">{{ $out->payload['body'] }}</p>
@endif
@if(!empty($out->payload['summary_points']))
<b>{{ $article->targetLanguage()==='en'?'English summary':'Nepali summary' }}</b><ul>@foreach($out->payload['summary_points'] as $point)<li>{{ $point }}</li>@endforeach</ul>
@endif
</div>@elseif($kind==='thumbnail')<img class="editor-image" src="{{ route('admin.previewThumbnail',[$article,$out]) }}" alt="Generated editorial illustration"><p class="muted">AI-generated illustration, not a documentary photograph. Review it before use.</p>@elseif($kind==='embedding')<p>Semantic index generated for this revision.</p>@elseif(in_array($kind,['categorise','seo','duplicate','factcheck','social'],true))<div class="ai-output">@foreach($out->payload as $key=>$value)<b>{{ ucfirst(str_replace('_',' ',$key)) }}</b><p class="preserve">{{ is_string($value)?$value:json_encode($value,JSON_UNESCAPED_UNICODE) }}</p>@endforeach<small>Review suggestions before using them.</small></div>@else<p class="muted">{{ $out->payload['voice']??'Neural narration' }} · AI-generated voice</p><audio controls preload="none" src="{{ route('admin.previewAudio',[$article,$out]) }}?v={{ $out->updated_at?->timestamp }}"></audio>@endif</details>
@if($kind==='editor')
    @if(isset($out->payload['edited_body_html']) || (($article->body_format??'plain')==='plain' && empty($article->inline_media)))
        <div data-editor-suggestion hidden>
            <textarea data-suggestion-title>{{ $out->payload['headline'] }}</textarea>
            <textarea data-suggestion-body>{{ $out->payload['edited_body_html']??$out->payload['edited_body'] }}</textarea>
            <textarea data-suggestion-seo>{{ $out->payload['seo_description'] }}</textarea>
            <input data-suggestion-format value="{{ isset($out->payload['edited_body_html'])?'html':'plain' }}">
        </div>
        <button type="button" class="button" data-approve-editor="{{ $out->id }}">Approve &amp; apply to editor</button>
    @else
        <p class="muted">This older suggestion has no preserved formatting. Generate a formatted replacement before applying it.</p>
        @if($state==='failed')
            <p class="muted">Replacement failed: {{ $job->error_code??'generation_failed' }}. You can retry.</p>
        @endif
        <form method="post" action="{{ route('admin.generate',[$article,$kind]) }}">
            @csrf
            <input type="hidden" name="replace_legacy" value="1">
            <button type="submit" class="button secondary">Regenerate with original formatting</button>
        </form>
    @endif
@endif
@if(in_array($kind,['categorise','seo','thumbnail'],true))
<form method="post" action="{{ route('admin.applySuggestion',[$article,$out]) }}" @if($kind==='thumbnail') onsubmit="return confirm('Replace the saved featured image? This applies immediately, including to live articles.')" @endif>@csrf<button class="button secondary">{{ match($kind){'categorise'=>'Apply suggested category','thumbnail'=>'Use as featured image',default=>'Apply SEO description'} }}</button></form>
@endif
@if($kind==='translation')
    <a class="button secondary" href="{{ route('admin.translationEdit',[$article,$out]) }}">Edit translation</a>
    @if($out->pending_payload)
        <p class="muted">A replacement is awaiting review. The previous approved version remains live.</p>
        <p>{{ $out->pending_payload['title'] }}</p>
        <div class="formatted">{!! \App\Editorial\ArticleText::sanitize($out->pending_payload['body_html']??e($out->pending_payload['body'])) !!}</div>
        <form method="post" action="{{ route('admin.approve',[$article,$out]) }}">@csrf<input type="hidden" name="pending_version" value="{{ \App\Http\Controllers\TranslationEditController::version($out) }}"><button class="button">Approve replacement</button></form>
    @endif
@endif
@if(in_array($kind,['summary','translation','audio','audio_en'],true))<form method="post" action="{{ route($out->approved_at?'admin.revoke':'admin.approve',[$article,$out]) }}">@csrf<button class="button {{ $out->approved_at?'secondary':'' }}">{{ $out->approved_at?'Revoke approval':'Approve for publication' }}</button></form>@endif
@if(\App\Editorial\Narration::isAudio($kind) && \App\Editorial\Narration::available($article,\App\Editorial\Narration::english($kind)))
    @if($state==='failed')<p class="muted">Replacement failed. Previous narration retained.</p>@endif
    <form method="post" action="{{ route('admin.generate',[$article,$kind]) }}" onsubmit="return confirm('Generate a new narration using the current voice settings? Successful replacement requires approval before publication.')">@csrf<input type="hidden" name="replace_legacy" value="1"><button class="button secondary">Regenerate narration</button></form>
@endif
@if($kind==='translation' && !isset($out->payload['body_html']) && !$out->pending_payload)
    @if($state==='failed')
        <p class="muted">Formatting update failed: {{ $job->error_code??'stale_job' }}. Previous translation retained.</p>
    @endif
    <form method="post" action="{{ route('admin.generate',[$article,$kind]) }}" onsubmit="return confirm('Generate a new formatted translation? The previous version stays available until successful generation. The replacement requires approval before publication; the old approved version stays live.')">
        @csrf
        <input type="hidden" name="replace_legacy" value="1">
        <button class="button secondary" type="submit">Regenerate with original formatting</button>
    </form>
@endif
@else
    @if($job && $state==='failed')
        <p class="muted" role="status">Generation failed: {{ $job->error_code??'stale_job' }}. You may retry.</p>
    @elseif($job && $state==='skipped')
        <p class="muted">No current output found. You may generate again.</p>
    @endif
    @if(\App\Editorial\Narration::isAudio($kind) && !\App\Editorial\Narration::available($article,\App\Editorial\Narration::english($kind)))
        <p class="muted">Approve the current {{ $kind==='audio_en'?'English':'Nepali' }} edition before generating narration.</p>
    @else
        <form method="post" action="{{ route('admin.generate',[$article,$kind]) }}">
            @csrf
            <button class="button secondary" type="submit">{{ $state==='failed'?'Retry generation':($kind==='thumbnail'?'AI generate thumbnail':'Generate') }}</button>
        </form>
    @endif
@endif
