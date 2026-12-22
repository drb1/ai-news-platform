@php
 $lead=$articles->first();
 $digest=$articles->skip(1)->take(3);
 $videoArticle=$hero['article'];
 $videoTitle=$videoArticle?($videoArticle->hasEdition($en)?$videoArticle->editionTitle($en):$videoArticle->title):\App\Themes\Edition::say('विशेष भिडियो','Featured video');
@endphp
<section class="daily-briefing" aria-labelledby="briefing-title">
 <div class="briefing-edition"><span id="briefing-title">{{ \App\Themes\Edition::say('आजको समाचार सार','The Daily Briefing') }}</span><time datetime="{{ now()->toDateString() }}">{{ \App\Themes\Edition::date(now(),true) }}</time></div>
 <div class="briefing-grid{{ !$lead?' briefing-video-only':'' }}{{ !$hero['id']?' briefing-no-video':'' }}">
 @if($lead)
 <article class="briefing-lead">
  <div class="briefing-kicker"><span class="briefing-marker"></span>{{ \App\Themes\Edition::say('प्रमुख समाचार','Top story') }} @if(\App\Themes\Design::showCard('category'))<span data-card-meta="category" class="briefing-category">{{ \App\Themes\Edition::category($lead->category) }}</span>@endif</div>
  <a class="briefing-image" href="{{ \App\Themes\Edition::route('article',$lead) }}" aria-label="{{ \App\Themes\Edition::title($lead) }}">@include('themes.story-thumbnail',['item'=>$lead,'priorityImage'=>true])</a>
  <h1><a href="{{ \App\Themes\Edition::route('article',$lead) }}">{{ \App\Themes\Edition::title($lead) }}</a></h1>
  @if(\App\Themes\Design::showCard('date')||\App\Themes\Design::showCard('author'))<div class="story-meta briefing-meta">@if(\App\Themes\Design::showCard('date'))<time data-card-meta="date" datetime="{{ $lead->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($lead->published_at,false,true) }}</time>@endif
@if(\App\Themes\Design::showCard('author'))<span data-card-meta="author">{{ $lead->byline() }}</span>@endif</div>@endif
  <p class="briefing-intro">{{ \Illuminate\Support\Str::limit(\App\Themes\Edition::body($lead),240) }}</p>
  <a class="briefing-read" href="{{ \App\Themes\Edition::route('article',$lead) }}">{{ \App\Themes\Edition::say('पूरा समाचार','Read the story') }} <span aria-hidden="true">→</span></a>
 </article>
 @endif
 <div class="briefing-side">
 @if($hero['id'])
  <section class="briefing-watch" aria-label="{{ \App\Themes\Edition::say('भिडियो','Video') }}">
   <div class="briefing-kicker"><span class="briefing-marker"></span>{{ \App\Themes\Edition::say('हेर्नुहोस्','Watch') }}</div>
   @include('advertisement',['placement'=>'home_before_video'])
   @include('themes.hero-video',['videoId'=>$hero['id']])
   <h2>{{ $videoTitle }}</h2>
   @if($videoArticle&&\App\Themes\Design::showCard('date'))<div class="story-meta" data-card-meta="date">{{ \App\Themes\Edition::date($videoArticle->published_at,false,true) }}</div>@endif
   @include('advertisement',['placement'=>'home_after_video'])
  </section>
 @endif
 @if($digest->isNotEmpty())
  <section class="briefing-digest" aria-label="{{ \App\Themes\Edition::say('थप मुख्य समाचार','The news digest') }}">
   <div class="briefing-kicker">{{ \App\Themes\Edition::say('छुटाउन नहुने समाचार','The news digest') }}</div>
   @foreach($digest as $item)
   <article class="briefing-digest-row"><span class="briefing-number" aria-hidden="true">{{ str_pad((string)$loop->iteration,2,'0',STR_PAD_LEFT) }}</span><div>@if(\App\Themes\Design::showCard('category')||\App\Themes\Design::showCard('date'))<div class="story-meta">@if(\App\Themes\Design::showCard('category'))<span data-card-meta="category">{{ \App\Themes\Edition::category($item->category) }}</span>@endif @if(\App\Themes\Design::showCard('category')&&\App\Themes\Design::showCard('date')) · @endif @if(\App\Themes\Design::showCard('date'))<span data-card-meta="date">{{ \App\Themes\Edition::date($item->published_at,false,true) }}</span>@endif</div>@endif<h2><a href="{{ \App\Themes\Edition::route('article',$item) }}">{{ \App\Themes\Edition::title($item) }}</a></h2></div></article>
   @endforeach
  </section>
 @endif
 </div>
 </div>
</section>
