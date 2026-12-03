@php($popular=\App\Models\Article::visible()->newsOnly()->forEdition(\App\Themes\Edition::english())->where('views','>',0)->with(['category','user'])->orderByDesc('views')->limit(6)->get())
@if($popular->isNotEmpty())
<section class="theme-section"><div class="section-heading"><h2>{{ \App\Themes\Edition::say('धेरै पढिएका','Most read') }}</h2></div><div class="section-grid">
@foreach($popular as $item)
@include('themes.story',['lead'=>false,'excerpt'=>false])
@endforeach
</div></section>
@endif