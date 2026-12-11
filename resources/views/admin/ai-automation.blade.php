@extends('admin.layout')
@section('title','AI automation')
@section('content')
<div class="section-heading"><div><span class="eyebrow">AI WORKSPACE</span><h1>AI automation</h1><p class="muted">Choose which features run automatically for this publisher.</p></div><a class="button secondary" href="{{ route('admin.index') }}">Back to articles</a></div>
<section class="card" style="margin-bottom:16px">
<h2>Today's editorial AI usage</h2>
<p class="muted">Allowances are managed by the platform administrator. Gateway units and billing limits may restrict usage independently.</p>
<div class="stats">
@foreach(['daily_attempts'=>'Editorial attempts','daily_tokens'=>'Recorded tokens','translation_daily_limit'=>'Translations','daily_thumbnails'=>'Thumbnails'] as $key=>$label)
<div><small>{{ $label }}</small><strong>{{ number_format($usage[$key]) }} / {{ number_format($limits[$key]) }}</strong></div>
@endforeach
</div>
</section>
<section class="card">
<p class="muted">Automatic jobs use existing AI allowances and may incur provider charges. Automatically generated summaries and translations are approved after publication when their switches remain enabled. Manual generation and other editorial suggestions retain their existing review workflow. Turning a switch off prevents new automatic work, not manual generation or already queued work.</p>
<form method="post" action="{{ route('admin.automation.save') }}" class="form-grid">@csrf
<div class="automation-list" style="display:grid;gap:0">
@foreach($features as $kind=>$label)
<label style="display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 0;border-bottom:1px solid var(--line)">
<span><strong>{{ $label }}</strong><small class="muted cms-block">{{ match($kind){'translation_en'=>'Generate and approve the English edition with a short English summary after publication.','translation_ne'=>'Generate and approve the Nepali edition with a short Nepali summary after publication.','summary'=>'One or two short sentences, at most 30 words; automatically approve after publication.','categorise'=>'Generate a category suggestion for review.','moderation'=>'Screen pending reader comments.','thumbnail'=>'Only articles with no featured image.',default=>'Generate a saved-revision result without applying editorial changes.'} }}</small></span>
<span><input type="hidden" name="automation[{{ $kind }}]" value="0"><input type="checkbox" role="switch" aria-label="{{ $label }}" name="automation[{{ $kind }}]" value="1" @checked(old('automation.'.$kind,\App\Editorial\AiAutomation::enabled($site,$kind))) style="appearance:auto;width:24px;height:24px;accent-color:var(--red)"></span>
</label>
@endforeach
</div><button class="button">Save automation settings</button></form>
</section>
@endsection
