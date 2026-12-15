@php
    $value=old($field,$p[$field]??'');
    $value=is_string($value)?$value:'';
    $format=old('profile_formats.'.$field,\App\Editorial\PublisherPageContent::format($p,$field))==='html'?'html':'plain';
    $initial=\App\Editorial\PublisherPageContent::html([$field=>$value,'profile_formats'=>[$field=>$format]],$field);
@endphp
<div class="publisher-rich-field{{ $compact?' publisher-rich-compact':'' }}" data-publisher-rich-field="{{ $field }}" data-language="{{ $language }}" data-label="{{ $label }}">
    <label id="{{ $field }}-label" for="{{ $field }}">{{ $label }}</label>
    <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $compact?3:6 }}" maxlength="{{ $limit }}" data-rich-source>{{ $value }}</textarea>
    <input type="hidden" name="profile_formats[{{ $field }}]" value="{{ $format }}" data-rich-format>
    <template data-rich-initial>{!! $initial !!}</template>
    <div class="publisher-rich-toolbar" data-rich-toolbar role="toolbar" aria-label="{{ $label }} formatting" hidden>
        <select data-rich-block aria-label="Text style"><option value="p">Paragraph</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option><option value="h4">Heading 4</option></select>
        <button type="button" data-rich-command="bold" aria-label="Bold" title="Bold"><strong>B</strong></button>
        <button type="button" data-rich-command="italic" aria-label="Italic" title="Italic"><em>I</em></button>
        <button type="button" data-rich-command="underline" aria-label="Underline" title="Underline"><u>U</u></button>
        <button type="button" data-rich-command="strike" aria-label="Strikethrough" title="Strikethrough"><s>S</s></button>
        <button type="button" data-rich-command="bulletList" aria-label="Bulleted list">• List</button>
        <button type="button" data-rich-command="orderedList" aria-label="Numbered list">1. List</button>
        <button type="button" data-rich-command="blockquote" aria-label="Quote">Quote</button>
        <button type="button" data-rich-command="link" aria-label="Insert or edit link">Link</button>
        <button type="button" data-rich-command="unlink" aria-label="Remove link">Unlink</button>
        <button type="button" data-rich-command="horizontalRule" aria-label="Insert divider">—</button>
        <button type="button" data-rich-command="undo" aria-label="Undo">↶</button>
        <button type="button" data-rich-command="redo" aria-label="Redo">↷</button>
        <button type="button" data-rich-command="clear" aria-label="Clear formatting">Clear</button>
    </div>
    <div class="publisher-rich-host" data-rich-host hidden></div>
    <small data-rich-status aria-live="polite"></small>
    @error($field)<p class="error">{{ $message }}</p>@enderror
</div>
