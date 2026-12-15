@php
    $builderRows=old('homepage_blocks',\App\Themes\HomepageBuilder::suggested($d,$categories));
    $builderRows=is_array($builderRows)?array_values(array_filter($builderRows,'is_array')):[];
    $builderMode=old('homepage_mode',$d['homepage_mode']??'legacy');
@endphp
<section class="card" id="homepage-builder">
    <div class="section-heading"><div><span class="eyebrow">HOMEPAGE STRUCTURE</span><h2>Dynamic website builder</h2><p class="muted">Arrange header news, banners, featured video, shorts, and category sections in any order on every theme. Your published layout stays unchanged until you publish the saved draft.</p></div></div>
    <label>Homepage mode<select name="homepage_mode" data-builder-mode><option value="legacy" @selected($builderMode==='legacy')>Existing template (fixed layout)</option><option value="blocks" @selected($builderMode==='blocks')>Dynamic blocks (all themes)</option></select></label>
    <div data-builder-panel @if($builderMode!=='blocks') hidden @endif>
        <p class="muted">Add up to {{ \App\Themes\HomepageBuilder::MAX_BLOCKS }} content and advertising blocks. Built-in components can appear once; category sections and advertising blocks can be repeated. Add, remove or reorder header news, featured video, shorts, banners, latest news and category sections independently. The site logo, navigation and footer remain theme-specific/shared as before. Nepal News HD supports the same dynamic blocks; its existing province-first layout remains available in fixed mode. The combined Daily Briefing is available in existing template mode.</p>
        <div class="design-sort-toolbar"><label>New component<select data-block-new-type>@foreach(\App\Themes\HomepageBuilder::TYPES as $type=>$label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></label><button type="button" data-block-add>Add section</button><span data-block-count></span></div>
        <p class="muted" data-builder-status role="status"></p>
        <div data-builder-list data-max-blocks="{{ \App\Themes\HomepageBuilder::MAX_BLOCKS }}">
            @foreach($builderRows as $i=>$block)
                @if(is_array($block))@include('admin.homepage-block-row',['i'=>$i,'block'=>$block])@endif
            @endforeach
        </div>
        <template data-block-template>@include('admin.homepage-block-row',['i'=>0,'block'=>[]])</template>
    </div>
</section>
<script src="/js/homepage-builder.js?v=1" defer></script>
