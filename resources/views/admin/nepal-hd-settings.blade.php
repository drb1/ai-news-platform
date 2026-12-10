<section class="card"><h2>Nepal News HD province navigation</h2><p class="muted">Only used by the Nepal News HD template. Map each province to an existing category belonging to this publisher. Automatic mapping uses the province slug. Create categories in the newsroom first. This template uses its own province-first homepage rather than the generic homepage builder.</p><div class="cms-fields">
@foreach(\App\Themes\NepalHd::PROVINCES as $slug=>$label)
<label>{{ $label }}<select name="province_categories[{{ $slug }}]"><option value="">Automatic ({{ $slug }})</option>
@foreach($categories as $cat)
<option value="{{ $cat->id }}" @selected((int)old('province_categories.'.$slug,$d['province_categories'][$slug]??0)===$cat->id)>{{ $cat->name_ne }} / {{ $cat->name_en }}</option>
@endforeach
</select></label>
@endforeach
<label>Live TV URL (optional HTTPS)<input name="nepal_hd_live_url" type="url" maxlength="500" value="{{ old('nepal_hd_live_url',$d['nepal_hd_live_url']??'') }}"></label><label>E-paper URL (optional HTTPS)<input name="nepal_hd_epaper_url" type="url" maxlength="500" value="{{ old('nepal_hd_epaper_url',$d['nepal_hd_epaper_url']??'') }}"></label></div></section>
