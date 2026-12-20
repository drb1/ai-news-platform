<div class="design-sort-row" data-block-row>
    <div class="design-sort-toolbar">
        <strong><span data-block-number>{{ $i+1 }}</span>. <span data-block-label>{{ \App\Themes\HomepageBuilder::TYPES[$block['type']??'category']??'Section' }}</span></strong>
        <button type="button" data-block-drag draggable="true" aria-label="Drag block">⠿ Drag</button>
        <button type="button" data-block-up aria-label="Move block up">↑</button>
        <button type="button" data-block-down aria-label="Move block down">↓</button>
        <button type="button" data-block-remove aria-label="Remove block">Remove</button>
    </div>
    <input type="hidden" data-block-id name="homepage_blocks[{{ $i }}][id]" value="{{ $block['id']??'' }}">
    <div class="cms-fields">
        <label>Component<select data-block-type name="homepage_blocks[{{ $i }}][type]">@foreach(\App\Themes\HomepageBuilder::TYPES as $type=>$label)<option value="{{ $type }}" @selected(($block['type']??'category')===$type)>{{ $label }}</option>@endforeach</select></label>
        <label>Nepali heading / placement name<input name="homepage_blocks[{{ $i }}][title]" maxlength="100" value="{{ $block['title']??'' }}"></label>
        <label>English heading / placement name<input name="homepage_blocks[{{ $i }}][title_en]" maxlength="100" value="{{ $block['title_en']??'' }}"></label>
        <label data-block-category>Category<select name="homepage_blocks[{{ $i }}][category_id]"><option value="">Choose category</option>@foreach($categories as $cat)<option value="{{ $cat->id }}" @selected((int)($block['category_id']??0)===$cat->id)>{{ $cat->name_ne }} / {{ $cat->name_en }}</option>@endforeach</select></label>
        <label data-block-category>Layout<select name="homepage_blocks[{{ $i }}][layout]">@foreach(\App\Themes\Design::LAYOUTS as $key=>$label)@if($key!=='shorts')<option value="{{ $key }}" @selected(($block['layout']??'grid')===$key)>{{ $label }}</option>@endif @endforeach</select></label>
        <label data-block-category>Video autoplay<select name="homepage_blocks[{{ $i }}][video_autoplay]"><option value="1" @selected((bool)($block['video_autoplay']??true))>Muted autoplay when visible</option><option value="0" @selected(!(bool)($block['video_autoplay']??true))>Click to play</option></select></label>
        <label data-block-category>Featured video article ID (optional)<input type="number" min="1" name="homepage_blocks[{{ $i }}][video_featured_id]" value="{{ $block['video_featured_id']??'' }}"></label>
        <label data-block-ad>Placement<select name="homepage_blocks[{{ $i }}][placement]">
            <option value="custom" @selected(!in_array($block['placement']??'',\App\Themes\HomepageBuilder::legacyPlacements(),true))>Custom placement (stable for this block)</option>
            @foreach(\App\Themes\HomepageBuilder::legacyPlacements() as $slot)<option value="{{ $slot }}" @selected(($block['placement']??'')===$slot)>{{ ucfirst(str_replace('_',' ',$slot)) }} · {{ \App\Themes\Design::adSize($slot) }}</option>@endforeach
        </select><small>All active campaigns in this placement display, newest first. Save the draft before assigning campaigns in Advertisement management.</small></label>
    </div>
</div>
