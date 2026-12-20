<div class="category-listing{{ $shortsListing?' shorts-listing':'' }}">
    <div class="section-heading category-heading">
        <h1>{{ ($search??'')!==''?\App\Themes\Edition::say('खोजी: ','Search: ').$search:($category?\App\Themes\Edition::category($category):\App\Themes\Edition::say('थप समाचार','More news')) }}</h1>
    </div>
    @if($category)
        @include('advertisement',['placement'=>'category_top'])
    @endif
    @php
        $items=$articles->getCollection();
        $split=$items->count()>3?min($items->count(),(int)ceil($items->count()/6)*3):$items->count();
    @endphp
    @if($items->isEmpty())
        <div class="empty reader-empty"><h2>{{ \App\Themes\Edition::say('समाचार भेटिएन','No stories found') }}</h2><p>{{ \App\Themes\Edition::say('प्रकाशित समाचार भेटिएन।','No stories match your selection. Try another search or browse the latest news.') }}</p><a class="button secondary" href="{{ \App\Themes\Edition::route('home') }}">{{ \App\Themes\Edition::say('गृहपृष्ठ','Browse latest news') }}</a></div>
    @else
        <div class="category-card-grid">
            @foreach($items->take($split) as $item)
                @include('themes.story',['lead'=>false,'excerpt'=>false,'short'=>$shortsListing,'listing'=>true])
            @endforeach
        </div>
    @endif
    @if($category)
        @include('advertisement',['placement'=>'category_middle'])
        @include('advertisement',['placement'=>'category_vertical'])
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
                    <a class="button secondary" href="{{ $articles->previousPageUrl() }}">{{ \App\Themes\Edition::say('← अघिल्लो','← Previous') }}</a>
                @endif
                <span>{{ \App\Themes\Edition::say('पृष्ठ','Page') }} {{ $articles->currentPage() }} / {{ $articles->lastPage() }}</span>
                @if($articles->nextPageUrl())
                    <a class="button secondary" href="{{ $articles->nextPageUrl() }}">{{ \App\Themes\Edition::say('अर्को →','Next →') }}</a>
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
