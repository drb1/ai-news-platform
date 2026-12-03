@php
    $state=$job?\App\Editorial\AiGeneration::effectiveStatus($job):null;
@endphp
@if($out)
<details @if($kind==='editor') open @endif><summary>Review output</summary>@if($kind==='editor')<div class="ai-output"><b>Suggested headline</b><p>{{ $out->payload['headline'] }}</p><b>Edited article</b><p class="preserve">{{ $out->payload['edited_body'] }}</p><b>SEO description</b><p>{{ $out->payload['seo_description'] }}</p><small>Copy any accepted suggestions into the article fields manually. Saving a changed article creates a new AI revision.</small></div>@elseif($kind==='summary')<ul>@foreach($out->payload['points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@elseif($kind==='translation')<div class="ai-output"><b>{{ $out->payload['title'] }}</b><p class="preserve">{{ $out->payload['body'] }}</p>
@if(!empty($out->payload['summary_points']))
<b>English summary</b><ul>@foreach($out->payload['summary_points'] as $point)<li>{{ $point }}</li>@endforeach</ul>
@endif
</div>@elseif($kind==='embedding')<p>Semantic index generated for this revision.</p>@elseif(in_array($kind,['categorise','seo','duplicate','factcheck','social'],true))<div class="ai-output">@foreach($out->payload as $key=>$value)<b>{{ ucfirst(str_replace('_',' ',$key)) }}</b><p class="preserve">{{ is_string($value)?$value:json_encode($value,JSON_UNESCAPED_UNICODE) }}</p>@endforeach<small>Review suggestions before using them.</small></div>@else<audio controls preload="none" src="{{ route('admin.previewAudio',[$article,$out]) }}"></audio>@endif</details>
@if(in_array($kind,['categorise','seo'],true))
<form method="post" action="{{ route('admin.applySuggestion',[$article,$out]) }}">@csrf<button class="button secondary">{{ $kind==='categorise'?'Apply suggested category':'Apply SEO description' }}</button></form>
@endif
@if(in_array($kind,['summary','translation','audio'],true))<form method="post" action="{{ route($out->approved_at?'admin.revoke':'admin.approve',[$article,$out]) }}">@csrf<button class="button {{ $out->approved_at?'secondary':'' }}">{{ $out->approved_at?'Revoke approval':'Approve for publication' }}</button></form>@endif
@elseif(in_array($state,['queued','started'],true))
    <p role="status" data-ai-pending="{{ $job->id }}">{{ $state==='started'?'Generating…':'Queued — waiting for AI worker.' }}</p>
@else
    @if($job && $state==='failed')
        <p class="muted" role="status">Generation failed: {{ $job->error_code??'stale_job' }}. You may retry.</p>
    @elseif($job && $state==='skipped')
        <p class="muted">No current output found. You may generate again.</p>
    @endif
    <form method="post" action="{{ route('admin.generate',[$article,$kind]) }}">
        @csrf
        <button class="button secondary" type="submit">{{ $state==='failed'?'Retry generation':'Generate' }}</button>
    </form>
@endif
