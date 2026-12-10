<section class="card"><h2>Province news</h2><p class="muted">Map the seven provinces to existing categories in this publisher. Automatic mapping accepts both the standard province slug and the imported province-prefixed slug. For Media Lead in existing template mode, enable the section below. In Dynamic blocks mode, add and reorder the Province news component. The dedicated Nepal HD template continues to use its own province-first layout.</p><label class="checkbox"><input type="checkbox" name="province_news_enabled" value="1" @checked(old('province_news_enabled',$d['province_news_enabled']??false))> Show province news on Media Lead (existing template mode)</label><div class="cms-fields">
@foreach(\App\Themes\NepalHd::PROVINCES as $slug=>$label)
<label>{{ $label }}<select name="province_categories[{{ $slug }}]"><option value="">Automatic ({{ $slug }} / province-{{ $slug }})</option>
@foreach($categories as $cat)
<option value="{{ $cat->id }}" @selected((int)old('province_categories.'.$slug,$d['province_categories'][$slug]??0)===$cat->id)>{{ $cat->name_ne }} / {{ $cat->name_en }}</option>
@endforeach
</select></label>
@endforeach
<label>Live TV URL (optional HTTPS)<input name="nepal_hd_live_url" type="url" maxlength="500" value="{{ old('nepal_hd_live_url',$d['nepal_hd_live_url']??'') }}"></label><label>E-paper URL (optional HTTPS)<input name="nepal_hd_epaper_url" type="url" maxlength="500" value="{{ old('nepal_hd_epaper_url',$d['nepal_hd_epaper_url']??'') }}"></label></div></section>
