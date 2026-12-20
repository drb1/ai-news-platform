<section class="card ad-form-panel">
    <h2>Campaign details</h2>
    <div class="ad-form-grid">
        <label>Campaign name<input name="name" maxlength="200" value="{{ old('name',$ad?->name) }}" required></label>
        <label>Advertiser / sponsor<input name="advertiser" maxlength="200" value="{{ old('advertiser',$ad?->advertiser) }}"></label>
        <label>Destination (HTTPS)<input type="url" name="destination" value="{{ old('destination',$ad?->destination) }}" required></label>
    </div>
    @php
        $selectedPlacements=old('placements',$ad?->placementKeys()??[]);
        $selectedPlacements=is_array($selectedPlacements)?$selectedPlacements:[];
        $campaignChoices=$placements;
        foreach($ad?->placementKeys()??[] as $slot)$campaignChoices[$slot]??='Retired placement — '.$slot;
    @endphp
    <fieldset class="ad-placement-picker">
        <legend>Advertisement placements</legend>
        <p class="muted">Select one or more positions. The same campaign appears in every selected, published placement.</p>
        <div class="ad-placement-grid">
            @foreach($campaignChoices as $slot=>$label)
                <label class="checkbox ad-placement-option"><input type="checkbox" name="placements[]" value="{{ $slot }}" @checked(in_array($slot,$selectedPlacements,true))><span><strong>{{ $label }}</strong><small>{{ \App\Themes\Design::adSize($slot) }}{{ in_array($slot,$enabled,true)?'':' · Not published' }}</small></span></label>
            @endforeach
        </div>
        @error('placements')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
</section>
<section class="card ad-form-panel" data-ad-media-picker data-url="{{ route('editorial.ads.media',[],false) }}">
    <h2>Advertisement creative</h2>
    <p class="muted">Choose an image or video creative from the library, or upload a new one. Recommended artwork for images and videos: 1200 × 100 horizontal, 300 × 300 square, 300 × 600 vertical. All creatives keep their original proportions and grow to their natural responsive height. These dimensions are artwork recommendations, not size restrictions. GIF animation is retained; videos play muted when visible and keep their original format.</p>
    <label>Selected media<select name="media_asset_id" data-media-selected><option value="">No creative selected</option>@if($selected)<option value="{{ $selected->id }}" selected>{{ $selected->name }}</option>@endif</select></label>
    <details data-creative-preview @unless($selected) hidden @endunless><summary>Preview selected creative</summary>
    <div data-preview-container>@if($selected)
        @if($selected->videoMime())<video class="ad-edit-preview" data-current-preview data-src="{{ route('editorial.ads.creative',$selected) }}" controls muted playsinline preload="none"></video>
        @else<img class="ad-edit-preview" data-current-preview data-src="{{ route('editorial.ads.creative',$selected) }}" alt="{{ $selected->name }}">@endif
    @endif</div></details>
    <div class="ad-form-grid">
        <label>Search media library<input data-media-search type="search" maxlength="100" placeholder="Search by filename or name"></label>
        <button type="button" class="button secondary" data-media-find>Find creatives</button>
    </div>
    <div data-media-results hidden>
        <label>Search results<select data-media-options></select></label>
        <div class="ad-form-actions"><button type="button" class="button secondary" data-media-use>Use selected creative</button><button type="button" class="button secondary" data-media-next disabled>More results</button></div>
    </div>
    <p data-media-status role="status" class="muted"></p>
    <label>Upload new creative<input type="file" name="creative_upload" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm"><small>Images up to 10 MB; MP4 or WebM video up to 20 MB. Upload takes priority over selected media.</small></label>
</section>
<section class="card ad-form-panel">
    <h2>Schedule and visibility</h2>
    <div class="ad-form-grid">
        <label>Start (UTC)<input type="datetime-local" name="starts_at" value="{{ old('starts_at',$ad?->starts_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i')) }}" required></label>
        <label>End (UTC, optional)<input type="datetime-local" name="ends_at" value="{{ old('ends_at',$ad?->ends_at?->format('Y-m-d\TH:i')) }}"></label>
    </div>
    <input type="hidden" name="active" value="0"><label class="checkbox"><input type="checkbox" name="active" value="1" @checked(old('active',$ad?->active??false))> Enable campaign</label>
</section>
<section class="card ad-form-panel">
    <h2>Contract information</h2>
    <div class="ad-form-grid">
        <label>Contract currency<select name="contract_currency"><option value="">None</option>@foreach(['GBP','NPR','USD','EUR','AUD'] as $currency)<option value="{{ $currency }}" @selected(old('contract_currency',$ad?->contract_currency)===$currency)>{{ $currency }}</option>@endforeach</select></label>
        <label>Agreed amount (minor units)<input type="number" name="contract_minor" min="0" max="1000000000" value="{{ old('contract_minor',$ad?->contract_minor) }}"><small>10000 = £100 when currency is GBP. Not payment received.</small></label>
        <label>Contract reference<input name="contract_reference" maxlength="100" value="{{ old('contract_reference',$ad?->contract_reference) }}"></label>
    </div>
</section>
<div class="ad-form-actions"><button class="button">Save campaign</button><a class="button secondary" href="{{ route('editorial.ads') }}">Cancel</a></div>
