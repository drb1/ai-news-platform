@php($cat=\App\Models\Category::find($section['category_id']))
            @if($cat)
                @php($stories=$cat->articles()->visible()->when(in_array($section['layout'],['video','shorts'],true),fn($q)=>$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(\App\Editorial\DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type',$section['layout'])))))->with(['category','user'])->latest('published_at')->limit(in_array($section['layout'],['wide','grid4','shorts'],true)?5:6)->get())
                @if($stories->isNotEmpty())
                    <section class="theme-section block-{{ $section['layout'] }}">
                        <div class="section-heading">
                            <h2>{{ $section['title']?:$cat->name_ne }} <span class="heading-mark" aria-hidden="true"></span></h2>
                            <a class="small-link section-more" href="{{ route('category',$cat->slug) }}" aria-label="All {{ $cat->name_en }} stories">सबै <span aria-hidden="true">→</span></a>
                        </div>
                        <div class="section-grid">
                            @foreach($stories as $item)
                                @include('themes.story',['lead'=>in_array($section['layout'],['feature','spotlight','wide'],true)&&$loop->first,'excerpt'=>false,'programme'=>$section['layout']==='video','short'=>$section['layout']==='shorts'])
                            @endforeach
                        </div>
                    </section>
                    @if($isLead)
                        @include('advertisement',['placement'=>'home_after_'.$position])
                        @include('advertisement',['placement'=>'home_after_'.$position.'_extra'])
                    @endif
                @endif
            @endif
