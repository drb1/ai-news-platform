@extends('admin.layout')
@section('title','AI automation')
@section('content')
<div class="section-heading"><div><span class="eyebrow">AI WORKSPACE</span><h1>AI automation</h1><p class="muted">Choose which features run automatically for this publisher.</p></div><a class="button secondary" href="{{ route('admin.index') }}">Back to articles</a></div>
<section class="card">
<p class="muted">Automatic jobs use existing AI allowances and may incur provider charges. Results still require editorial approval where applicable. Turning a switch off prevents new automatic work, not manual generation or already queued work.</p>
<form method="post" action="{{ route('admin.automation.save') }}" class="form-grid">@csrf
<div class="automation-list" style="display:grid;gap:0">
@foreach($features as $kind=>$label)
<label style="display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-bottom:1px solid var(--line)">
<span><strong>{{ $label }}</strong><small class="muted cms-block">{{ match($kind){'translation_en'=>'Generate the full English edition only after the Nepali article is published.','translation_ne'=>'Generate the full Nepali edition only after the English article is published.','summary'=>'One or two short sentences, at most 30 words.','categorise'=>'Generate a category suggestion for review.','moderation'=>'Screen pending reader comments.','thumbnail'=>'Only articles with no featured image.',default=>'Generate a saved-revision result without applying editorial changes.'} }}</small></span>
<span><input type="hidden" name="automation[{{ $kind }}]" value="0"><input type="checkbox" role="switch" aria-label="{{ $label }}" name="automation[{{ $kind }}]" value="1" @checked(old('automation.'.$kind,\App\Editorial\AiAutomation::enabled($site,$kind))) style="appearance:auto;width:24px;height:24px;accent-color:var(--red)"></span>
</label>
@endforeach
</div><button class="button">Save automation settings</button></form>
</section>
@endsection
