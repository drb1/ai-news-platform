<div class="category-listing{{ $shortsListing?' shorts-listing':'' }}">
    <div class="section-heading category-heading">
        <h1>{{ ($search??'')!==''?'Search: '.$search:($category?->name_ne??'थप समाचार') }}</h1>
    </div>
    @if($category)
        @include('advertisement',['placement'=>'category_top'])
    @endif
    @php
        $items=$articles->getCollection();
        $split=$items->count()>3?min($items->count(),(int)ceil($items->count()/6)*3):$items->count();
    @endphp
    @if($items->isEmpty())
        <div class="empty"><h2>समाचार भेटिएन</h2><p>No published stories found.</p></div>
    @else
        <div class="category-card-grid">
            @foreach($items->take($split) as $item)
                @include('themes.story',['lead'=>false,'excerpt'=>false,'short'=>$shortsListing,'listing'=>true])
            @endforeach
        </div>
    @endif
    @if($category)
        @include('advertisement',['placement'=>'category_middle'])
    @endif
    @if($items->count()>$split)
        <div class="category-card-grid">
            @foreach($items->skip($split) as $item)
                @include('themes.story',['lead'=>false,'excerpt'=>false,'short'=>$shortsListing,'listing'=>true])
            @endforeach
        </div>
    @endif
    @if($category)
        @if($articles->hasPages())
            <nav class="pagination category-pagination" aria-label="News pages">
                @if($articles->previousPageUrl())
                    <a class="button secondary" href="{{ $articles->previousPageUrl() }}">← Previous</a>
                @endif
                <span>Page {{ $articles->currentPage() }} of {{ $articles->lastPage() }}</span>
                @if($articles->nextPageUrl())
                    <a class="button secondary" href="{{ $articles->nextPageUrl() }}">Next →</a>
                @endif
            </nav>
        @endif
        <div class="category-bottom-ads">
            @foreach(['category_bottom_1','category_bottom_2','category_bottom_3'] as $slot)
                @include('advertisement',['placement'=>$slot])
            @endforeach
        </div>
    @endif
</div>
