<fieldset data-cms-block style="border:1px solid #d7dfe6;border-radius:10px;padding:16px;margin:15px 0;min-width:0"><legend>Content section</legend>
<div style="display:flex;gap:8px;flex-wrap:wrap"><button class="button secondary" type="button" data-cms-move="up">↑ Move up</button><button class="button secondary" type="button" data-cms-move="down">↓ Move down</button><button class="button secondary" type="button" data-cms-remove>Remove</button></div>
<label>Section type<select name="blocks[{{ $index }}][type]" data-field="type">@foreach(\App\Cms\EntryData::BLOCKS as $type=>$label)<option value="{{ $type }}" @selected(($block['type']??'text')===$type)>{{ $label }}</option>@endforeach</select></label>
<label>Heading<input data-field="heading" name="blocks[{{ $index }}][heading]" maxlength="200" value="{{ $block['heading']??'' }}"></label>
<label>Text<textarea data-field="text" name="blocks[{{ $index }}][text]" maxlength="5000" rows="4">{{ $block['text']??'' }}</textarea></label>
<label>Image (for image sections)<select data-field="asset_id" name="blocks[{{ $index }}][asset_id]"><option value="">Choose image</option>@foreach($assets as $asset)<option value="{{ $asset->id }}" @selected((string)($block['asset_id']??'')===(string)$asset->id)>{{ $asset->name }}</option>@endforeach</select></label>
<label>Link (for call to action sections)<input data-field="link" name="blocks[{{ $index }}][link]" maxlength="500" value="{{ $block['link']??'' }}" placeholder="/site/en/page/contact or https://example.com"></label>
<label>Button label or image alt text<input data-field="label" name="blocks[{{ $index }}][label]" maxlength="100" value="{{ $block['label']??'' }}"></label>
</fieldset>
