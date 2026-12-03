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
  <div class="briefing-kicker"><span class="briefing-marker"></span>{{ \App\Themes\Edition::say('प्रमुख समाचार','Top story') }} <span class="briefing-category">{{ \App\Themes\Edition::category($lead->category) }}</span></div>
  @if($lead->editionImage($en))
  <a class="briefing-image" href="{{ \App\Themes\Edition::route('article',$lead->slug) }}" aria-label="{{ \App\Themes\Edition::title($lead) }}"><img src="{{ route('article.image',['article'=>$lead->slug,'edition'=>$en?'en':'ne']) }}" alt="" fetchpriority="high" decoding="async"></a>
  @endif
  <h1><a href="{{ \App\Themes\Edition::route('article',$lead->slug) }}">{{ \App\Themes\Edition::title($lead) }}</a></h1>
  <div class="story-meta briefing-meta"><time datetime="{{ $lead->published_at->toAtomString() }}">{{ \App\Themes\Edition::date($lead->published_at,false,true) }}</time><span>{{ $lead->byline() }}</span></div>
  <p class="briefing-intro">{{ \Illuminate\Support\Str::limit(\App\Themes\Edition::body($lead),240) }}</p>
  <a class="briefing-read" href="{{ \App\Themes\Edition::route('article',$lead->slug) }}">{{ \App\Themes\Edition::say('पूरा समाचार','Read the story') }} <span aria-hidden="true">→</span></a>
 </article>
 @endif
 <div class="briefing-side">
 @if($hero['id'])
  <section class="briefing-watch" aria-label="{{ \App\Themes\Edition::say('भिडियो','Video') }}">
   <div class="briefing-kicker"><span class="briefing-marker"></span>{{ \App\Themes\Edition::say('हेर्नुहोस्','Watch') }}</div>
   @include('advertisement',['placement'=>'home_before_video'])
   @include('themes.hero-video',['videoId'=>$hero['id']])
   <h2>{{ $videoTitle }}</h2>
   @if($videoArticle)<div class="story-meta">{{ \App\Themes\Edition::date($videoArticle->published_at,false,true) }}</div>@endif
   @include('advertisement',['placement'=>'home_after_video'])
  </section>
 @endif
 @if($digest->isNotEmpty())
  <section class="briefing-digest" aria-label="{{ \App\Themes\Edition::say('थप मुख्य समाचार','The news digest') }}">
   <div class="briefing-kicker">{{ \App\Themes\Edition::say('छुटाउन नहुने समाचार','The news digest') }}</div>
   @foreach($digest as $item)
   <article class="briefing-digest-row"><span class="briefing-number" aria-hidden="true">{{ str_pad((string)$loop->iteration,2,'0',STR_PAD_LEFT) }}</span><div><div class="story-meta">{{ \App\Themes\Edition::category($item->category) }} · {{ \App\Themes\Edition::date($item->published_at,false,true) }}</div><h2><a href="{{ \App\Themes\Edition::route('article',$item->slug) }}">{{ \App\Themes\Edition::title($item) }}</a></h2></div></article>
   @endforeach
  </section>
 @endif
 </div>
 </div>
</section>
