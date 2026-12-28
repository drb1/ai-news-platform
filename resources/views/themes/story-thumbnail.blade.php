@php
    $thumbnail=\App\Themes\StoryMedia::thumbnail($item,$preferVideo??false,$thumbnailEnglish??null);
    $responsiveSources=(!$thumbnail['is_logo'] && (str_starts_with($thumbnail['src'],'/news/')||\App\Editorial\CentralMedia::isCentralUrl($thumbnail['src'])))?\App\Editorial\NewsImage::srcset($thumbnail['src']):'';
    $priorityDimensions=!empty($priorityImage)?\App\Editorial\AdImageDelivery::dimensions($item->editionImage($thumbnailEnglish??\App\Themes\Edition::english())):null;
    $priorityDimensions=$priorityDimensions??[3,2];
    $responsiveSizes=$thumbnailSizes??(!empty($latestImage)?'(max-width: 480px) 74vw, (max-width: 700px) 46vw, (max-width: 950px) 30vw, 300px':(!empty($priorityImage)?'(max-width: 767px) 94vw, (max-width: 1240px) 96vw, 1208px':(!empty($lead)?'(max-width: 767px) 94vw, (max-width: 1200px) 60vw, 760px':'(max-width: 600px) 46vw, (max-width: 1000px) 45vw, 360px')));
@endphp
<img @if(!empty($priorityImage)) width="{{ $priorityDimensions[0] }}" height="{{ $priorityDimensions[1] }}" style="--thumbnail-ratio:{{ $priorityDimensions[0] }}/{{ $priorityDimensions[1] }}" @endif @if($responsiveSources) srcset="{{ $responsiveSources }}" sizes="{{ $responsiveSizes }}" @endif src="{{ $thumbnail['src'] }}" data-news-thumbnail data-thumbnail-fallbacks="{{ json_encode($thumbnail['fallbacks'],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR) }}" data-thumbnail-logo="{{ $thumbnail['logo'] }}" @class(['news-thumbnail','is-logo-fallback'=>$thumbnail['is_logo']]) alt="" loading="{{ !empty($priorityImage)?'eager':'lazy' }}" decoding="async" @if(!empty($priorityImage)) fetchpriority="high" @endif>

@if($item->sponsor_name)<span class="sponsored-story-label">{{ \App\Themes\Edition::say('प्रायोजित सामग्री','Sponsored content') }}</span>@endif
