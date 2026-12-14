@extends('admin.layout')
@php $editingShort=$article->exists&&$article->isShortFormat(); @endphp
@section('title',$editingShort?'Edit short':($article->exists?'Edit article':'New article'))
@section('content')
<div class="section-heading"><div><a class="small-link" href="{{ route($editingShort?'publisher.shorts':'admin.index') }}">{{ $editingShort?'← All shorts':'← All articles' }}</a><h1>{{ $editingShort?'Edit short':($article->exists?'Edit article':'New article') }}</h1><p class="muted">Write, review and publish. AI never publishes on its own.</p></div>@if($article->exists && $article->status==='published')<a class="button secondary" href="{{ $article->publicUrl($article->sourceLanguage()==='en') }}">{{ $editingShort?'View live short':'View live article' }} ↗</a>@endif</div>
@if($article->exists&&$article->legacy_id&&($article->legacy_data['source']??null)==='wordpress'&&$canPublish)
<section class="card"><details><summary>WordPress source details · #{{ $article->legacy_id }}</summary>
<p class="muted">Read-only migration metadata. Review category mapping, original URLs and image references before publication.</p>
<dl><dt>Original headline</dt><dd>{{ $article->legacy_data['original_title']??$article->title }}</dd><dt>Original slug</dt><dd>{{ $article->legacy_data['original_slug']??'—' }}</dd><dt>Original identifier / URL</dt><dd style="overflow-wrap:anywhere">{{ $article->legacy_data['permalink']?:($article->legacy_data['guid']??'—') }}</dd><dt>Original modified date</dt><dd>{{ $article->legacy_data['modified_at']??'—' }}</dd><dt>Featured image reference</dt><dd>{{ $article->legacy_data['image_path']??'—' }}</dd></dl>
@if(!empty($article->legacy_data['migration_issues']))
<h3>Migration review</h3><p>{{ empty($article->legacy_data['migration_reviewed_at'])?'Held for review — not eligible for translation.':'Resolved on '.$article->legacy_data['migration_reviewed_at'] }}</p><ul>@foreach($article->legacy_data['migration_issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@foreach($article->legacy_data['migration_media_recovery']??[] as $original=>$recovered)<p>{{ $original }} → {{ $recovered }}</p>@endforeach
@endif
<h3>Original categories and tags</h3><ul>
@foreach($article->legacy_data['taxonomy']??[] as $term)
<li>{{ $term['name'] }} · {{ $term['taxonomy'] }} · source ID {{ $term['id'] }} @if($term['parent']) · parent {{ $term['parent'] }} @endif</li>
@endforeach
</ul>
<h3>Inline image references</h3><ul>
@foreach($article->legacy_data['inline_images']??[] as $image)
<li>{{ $image['path'] }} @if($image['alt']) · {{ $image['alt'] }} @endif</li>
@endforeach
</ul>
<h3>Source metadata</h3><dl>
@foreach($article->legacy_data['metadata']??[] as $key=>$value)
<dt>{{ $key }}</dt><dd style="overflow-wrap:anywhere">{{ $value }}</dd>
@endforeach
</dl>
</details></section>
@endif
<div class="card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><button class="button" type="submit" form="news-article-form">Save article and status</button>
@if($article->exists)
<a class="button secondary" href="{{ route('admin.preview',$article) }}" target="_blank" rel="noopener">Preview saved article ↗</a>
@endif
<a class="button secondary" href="#headline">Headline &amp; content</a>@if($canAi)<a class="button secondary" href="#ai-editor">AI tools</a>@endif</div><div class="editor-grid{{ $canAi?' split-editor':'' }}"><section class="card editor-post-pane" tabindex="0" aria-label="Article editor"><h2>{{ $editingShort?'Short details':'Article details' }}</h2><form id="news-article-form" data-draft-key="{{ app(\App\Tenancy\CurrentSite::class)->id().':'.auth()->id().':'.($article->id??'new') }}" data-draft-revision="{{ $article->revision??0 }}" data-server-draft="{{ route('admin.autosave') }}" data-article-id="{{ $article->id??'' }}" data-upload-url="{{ route('admin.editorUpload') }}" @if($canPublish) data-editor-media-url="{{ route('editorial.media.editor-picker',[],false) }}" @endif data-cleared-draft="{{ session('cleared_draft','') }}" method="post" enctype="multipart/form-data" action="{{ $article->exists?route('admin.update',$article):route('admin.store') }}" class="form-grid">@csrf @if($article->exists) @method('PUT') <input type="hidden" name="revision" value="{{ $article->revision }}"> <input type="hidden" name="editor_approved_output" value="{{ old('editor_approved_output') }}">@endif
@if($article->exists&&!empty($article->legacy_data['migration_issues'])&&empty($article->legacy_data['migration_reviewed_at']))
<div class="notice"><strong>Legacy import held for review.</strong><p>Recover original text, replace missing images or explicitly accept recovered media, and verify the article before publication or translation.</p><ul>@foreach($article->legacy_data['migration_issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul>
@if($canPublish)<label><input type="checkbox" name="resolve_migration_review" value="1" @checked(old('resolve_migration_review'))> I have reviewed and resolved or explicitly accepted all listed migration issues.</label>@endif
</div>
@endif
<label>Original article language<select name="source_language"><option value="ne" @selected(old('source_language',$article->sourceLanguage())==='ne')>Nepali</option><option value="en" @selected(old('source_language',$article->sourceLanguage())==='en')>English</option></select></label><label>Headline<input id="headline" name="title" maxlength="250" value="{{ old('title',$article->title) }}" required></label><div class="editor-field"><div id="draft-recovery" class="notice" hidden><span id="draft-recovery-status"></span> <button type="button" id="restore-draft">Restore draft</button> <button type="button" id="discard-draft">Discard</button></div><small id="draft-save-status" class="muted" role="status"></small>
 <div class="structured-editor-heading"><label for="visual-body">News content</label><span id="editor-engine" role="status">Loading Tiptap…</span></div>
@if(!is_file(public_path('build/news-editor.js')))
<div class="editor-build-warning" role="alert">The Tiptap bundle is missing. Run <code>npm install &amp;&amp; npm run build</code> in the project directory, then refresh. The article is preserved in the fallback field below.</div>
@endif
 <div id="visual-toolbar" class="visual-toolbar" hidden>
  <select aria-label="Paragraph style" data-command="formatBlock"><option value="p">Paragraph</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option><option value="h4">Heading 4</option><option value="blockquote">Quote</option></select>
  <button type="button" data-command="bold" aria-label="Bold"><b>B</b></button>
  <button type="button" data-command="italic" aria-label="Italic"><i>I</i></button>
  <button type="button" data-command="underline" aria-label="Underline"><u>U</u></button>
  <button type="button" data-command="insertUnorderedList" aria-label="Bullet list">• List</button>
  <button type="button" data-command="insertOrderedList" aria-label="Numbered list">1. List</button>
  <button type="button" data-command="createLink" aria-label="Insert link">Link</button>
  @if($canPublish)<button type="button" id="insert-inline-image" aria-label="Insert image at cursor">＋ Image</button>@endif
  <button type="button" data-command="undo">Undo</button><button type="button" data-command="redo">Redo</button>
 </div>
 <div id="visual-body" class="visual-body" aria-label="News content" hidden></div>
 <textarea id="body" name="body" rows="17" required>{{ old('body',$article->body) }}</textarea>
 <input type="hidden" id="body-format" name="body_format" value="{{ old('body_format',$article->body_format??'plain') }}">
 <template id="editor-source">{!! \App\Editorial\ArticleText::editorHtml(old('body',$article->body??''),old('body_format',$article->body_format??'plain')) !!}</template>
 @if($canPublish)
 <input type="hidden" id="structured-media" name="structured_media" value="{{ json_encode($inlineMedia,JSON_UNESCAPED_UNICODE) }}">
 <dialog id="editor-image-dialog" class="editor-image-dialog" aria-labelledby="editor-image-title">
 <div class="editor-image-dialog-heading"><h2 id="editor-image-title">Insert news image</h2><button type="button" data-image-cancel aria-label="Close">×</button></div>
 <div class="form-grid">
 <div data-editor-media-picker data-select-id="editor-asset"><label>Search existing images<input type="search" data-editor-media-search maxlength="100" placeholder="Image name"></label><button type="button" class="button secondary" data-editor-media-find>Find images</button><label data-editor-media-results hidden>Results<select data-editor-media-options></select></label><button type="button" data-editor-media-use class="button secondary" hidden>Use selected image</button><button type="button" data-editor-media-next class="button secondary" hidden>More results</button><p data-editor-media-status role="status" class="muted"></p></div><label>Choose existing image<select id="editor-asset"><option value="">Select image</option>@foreach($assets as $asset)<option value="{{ $asset->id }}" data-preview="{{ route('editorial.media.image',$asset) }}" data-alt="{{ $asset->alt_text }}">{{ $asset->name }}</option>@endforeach</select></label>
 <label>Or upload image<input id="editor-upload" type="file" accept="image/jpeg,image/png,image/webp"></label>
 <label>Photo credit<input id="editor-credit" maxlength="255"></label><label>Alt text<input id="editor-alt" maxlength="255"></label>
 <label>Nepali caption<input id="editor-caption" maxlength="255"></label><label>English caption<input id="editor-caption-en" maxlength="255"></label>
 <p id="editor-image-error" role="status"></p><button type="button" id="editor-image-confirm" class="button">Insert image</button>
 </div></dialog>
 @endif
 <small class="muted" id="editor-help">Structured editor loading. If it does not load, rebuild frontend assets before saving.</small>
</div>
@if($canPublish)
<label>Author / byline<input name="author_name" list="article-authors" maxlength="150" value="{{ old('author_name',$article->author_name??$article->user?->name??auth()->user()->name) }}" placeholder="Select a staff name or type a byline"></label>
<datalist id="article-authors">@foreach($authors as $author)<option value="{{ $author->name }}"></option>@endforeach</datalist>
@endif
<div class="category-field"><label>Primary category<select id="article-category" name="category_id"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected((string)old('category_id',$article->category_id)===(string)$category->id)>{{ $category->name_ne }} / {{ $category->name_en }}</option>@endforeach</select></label>
<input type="hidden" name="additional_categories_present" value="1">
@php
 $provinceDesign=app(\App\Themes\Design::class)->current();
 $provinceMappings=$provinceDesign['province_categories']??[];
 $provinceChoices=collect();
 foreach(\App\Themes\NepalHd::PROVINCES as $provinceSlug=>$provinceLabel){
  $provinceCat=isset($provinceMappings[$provinceSlug])?$categories->firstWhere('id',(int)$provinceMappings[$provinceSlug]):($categories->firstWhere('slug',$provinceSlug)??$categories->firstWhere('slug','province-'.$provinceSlug));
  if($provinceCat)$provinceChoices->push($provinceCat);
 }
 $provinceChoices=$provinceChoices->unique('id')->values();
 $selectedAdditional=array_map('intval',(array)(old('additional_categories_present')?old('additional_category_ids',[]):($article->additional_category_ids??[])));
@endphp
@if($provinceChoices->isNotEmpty())
<fieldset style="border:1px solid var(--line);padding:12px;border-radius:8px"><legend>Province news / प्रदेश समाचार</legend><small class="muted">Select one or more provinces. The primary category is kept separately.</small><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px">@foreach($provinceChoices as $category)<label class="checkbox"><input type="checkbox" name="additional_category_ids[]" value="{{ $category->id }}" @checked(in_array((int)$category->id,$selectedAdditional,true))>{{ $category->name_ne }} / {{ $category->name_en }}</label>@endforeach</div></fieldset>
@endif
<fieldset style="border:1px solid var(--line);padding:12px;border-radius:8px"><legend>Additional categories</legend><small class="muted">The article will appear in the primary and every selected additional category.</small><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px;max-height:240px;overflow:auto">@foreach($categories->whereNotIn('id',$provinceChoices->pluck('id')) as $category)<label class="checkbox"><input type="checkbox" name="additional_category_ids[]" value="{{ $category->id }}" @checked(in_array((int)$category->id,$selectedAdditional,true))>{{ $category->name_ne }} / {{ $category->name_en }}</label>@endforeach</div></fieldset>
@if($canPublish)
@if(app(\App\Editorial\Access::class)->can('categories.manage'))
<details @if(old('new_category_name')) open @endif class="inline-category"><summary>+ Create a new category</summary><div class="two-fields"><label>Nepali category name<input name="new_category_name" maxlength="150" value="{{ old('new_category_name') }}"></label><label>English category name<input name="new_category_english" maxlength="150" value="{{ old('new_category_english') }}"></label></div><small class="muted">A filled new category is created and assigned when you save the article.</small></details>
@endif

@endif
</div>
<div class="two-fields"><label>Publication status<select name="status"><option value="draft" @selected(old('status',$article->status)==='draft')>Draft</option><option value="review" @selected(old('status',$article->status)==='review')>Submit for review</option>@if($canPublish)<option value="scheduled" @selected(old('status',$article->status)==='scheduled')>Scheduled</option><option value="published" @selected(old('status',$article->status)==='published')>Published</option><option value="archived" @selected(old('status',$article->status)==='archived')>Archived</option>@endif</select></label></div>@if($canPublish)<label>Schedule publication (UTC; only for Scheduled status)<input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at',$article->scheduled_at?->format('Y-m-d\\TH:i')) }}"></label><div data-editor-media-picker data-select-id="featured-media-asset"><label>Search featured images<input type="search" data-editor-media-search maxlength="100" placeholder="Image name"></label><button type="button" class="button secondary" data-editor-media-find>Find images</button><label data-editor-media-results hidden>Results<select data-editor-media-options></select></label><button type="button" data-editor-media-use class="button secondary" hidden>Use selected image</button><button type="button" data-editor-media-next class="button secondary" hidden>More results</button><p data-editor-media-status role="status" class="muted"></p></div><label>Choose existing media (optional)<select id="featured-media-asset" name="media_asset_id"><option value="">Keep current / upload below</option>@foreach($assets as $asset)<option value="{{ $asset->id }}" @selected((string)old('media_asset_id')===(string)$asset->id)>{{ $asset->name }}</option>@endforeach</select></label><p class="muted">To create a thumbnail with AI, save the article and use the AI thumbnail tool in the AI panel.</p><label>Featured image<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>@if($article->image_path)<img class="editor-image" id="current-featured-image" loading="lazy" decoding="async" src="{{ route('admin.previewImage',$article) }}" alt="Current featured image">@endif<label>Photo credit<input name="image_credit" maxlength="255" value="{{ old('image_credit',$article->image_credit) }}"></label><label class="checkbox"><input type="checkbox" name="featured" value="1" @checked(old('featured',$article->featured))> Feature on homepage</label>@endif<label>YouTube video ID (optional, 11 characters)<input name="youtube_id" maxlength="11" value="{{ old('youtube_id',$article->youtube_id) }}" placeholder="Video ID only"></label><label>SEO description<input name="seo_description" maxlength="320" value="{{ old('seo_description',$article->seo_description) }}"></label>@if($canPublish && $article->exists && $article->publicTranslation())<label class="checkbox"><input type="checkbox" name="retain_translation" value="1" @checked(old('retain_translation',(bool)$article->retained_translation))> Keep the previous approved translation online, clearly labelled as an earlier edition, if the original changes. Leave unchecked for factual corrections or withdrawals.</label>@endif
<button class="button">{{ $editingShort?'Save short and status':'Save article and status' }}</button></form></section>
@if($canAi)<aside class="card ai-panel" tabindex="0" aria-label="AI Studio"><span class="eyebrow">AI STUDIO</span><h2>AI editorial tools</h2>@if(app(\App\Editorial\Access::class)->can('ai.automation'))<a class="small-link" href="{{ route('admin.automation') }}">Manage automatic AI features →</a>@endif
@if($article->is_demo)<p class="muted">Demo AI uses configured providers and may incur actual API charges. Results remain labelled demo content.</p>@endif<p class="muted">Generate once per saved revision. Review all output for accuracy before approval.</p>@if(!$article->exists)<p>Save the article as a draft to enable AI tools.</p>@else
@foreach(['thumbnail'=>['AI thumbnail','Generate a labelled editorial illustration from the saved article. Shorts use a 9:14 portrait image; other articles use landscape. Review before applying. Provider charges may apply.'],'editor'=>['Editorial assistant','Copyedit in the original language and suggest a headline and SEO description.'],'summary'=>['News summary','Generate one or two short sentences (maximum 30 words) in the original language.'],'translation'=>[$article->targetLanguage()==='en'?'English translation':'Nepali translation','Translate the original article while preserving its layout and images.'],'audio'=>['Nepali newsreader','Natural Nepali neural narration of the approved Nepali edition.'],'audio_en'=>['English newsreader','Natural British English neural narration of the approved English edition.'],'categorise'=>['AI categorisation','Suggest an existing category and tags.'],'seo'=>['AI SEO assistant','Suggest metadata and keywords.'],'duplicate'=>['Duplicate detection','Find similar published stories.'],'factcheck'=>['Fact-checking assistant','Extract claims and verification steps; not verified facts.'],'social'=>['Social media assistant','Draft social captions.'],'embedding'=>['Semantic index','Generate a reusable multilingual article vector.']] as $kind=>[$title,$desc])
@php $out=$outputs->get($kind); @endphp
@php $job=$aiJobs->get($kind); @endphp<section class="ai-tool" id="ai-{{ $kind }}"><div class="tool-title"><h3>{{ $title }}</h3>@if($out && (!$job || !in_array(\App\Editorial\AiGeneration::effectiveStatus($job),['queued','started'],true)))<span class="status {{ $out->approved_at?'published':'draft' }}">{{ $out->approved_at?'Approved':'Generated' }}</span>@endif</div><p>{{ $desc }}</p><div class="ai-tool-result" data-ai-kind="{{ $kind }}" data-ai-automatic="{{ \App\Editorial\AiAutomation::enabled(app(\App\Tenancy\CurrentSite::class)->get(),$kind==='translation'?'translation_'.$article->targetLanguage():$kind)?1:0 }}" data-ai-status-url="{{ route('admin.aiJobs',$article) }}" data-ai-source="{{ $article->sourceHash() }}">
    @include('admin.ai-result')
</div>
</section>@endforeach
@endif</aside>@endif</div>@if($article->exists)<section class="card cms-panel"><h2>Editorial activity</h2><a class="button secondary" href="{{ route('admin.revisions',$article) }}">Revision history</a><div class="table-scroll"><table><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Status</th><th>Revision</th></tr></thead><tbody>@foreach($events as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $event->actor?->name ?? "Scheduler" }}</td><td>{{ $event->action }}</td><td>{{ $event->from_status }} → {{ $event->to_status }}</td><td>{{ $event->revision }}</td></tr>@endforeach</tbody></table></div></section>@endif
@php $editorSupport=public_path('build/admin-editor-support.js'); @endphp
@php $editorBundle=public_path('build/news-editor.js'); @endphp
@if(!is_file($editorSupport) && $canPublish)<script src="/js/editor-media-picker.js?v=2" defer></script>@endif
@if(is_file($editorBundle))<script src="/build/news-editor.js?v={{ substr(hash_file('sha256',$editorBundle),0,16) }}" defer></script>@endif
@if(is_file($editorSupport))
<script src="/build/admin-editor-support.js?v={{ substr(hash_file('sha256',$editorSupport),0,16) }}" defer></script>
@else
<script src="/js/editor-health.js?v=1" defer></script><script src="/js/article-draft.js?v=8" defer></script><script src="/js/ai-job-status.js?v=6" defer></script>
@endif
@endsection
