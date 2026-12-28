<details data-editor-media-picker data-select-id="{{ $selectId }}" @if($open ?? false) open @endif>
    <summary>Browse media library</summary>
    <div class="editor-media-search">
        <label>Search images <input type="search" data-editor-media-search maxlength="100"></label>
        <button type="button" class="button secondary" data-editor-media-find>Search</button>
    </div>
    <p data-editor-media-status role="status" class="muted"></p>
    <div class="editor-media-grid" data-editor-media-results></div>
    <button type="button" data-editor-media-next class="button secondary" hidden>Load more images</button>
</details>
