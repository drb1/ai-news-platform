<?php
namespace App\Http\Controllers;
use App\Models\{Article,Category};use App\Themes\Edition;use Illuminate\Support\Facades\Storage;
class NewsController {
 // Always reload through the live tenant-scoped public query. Select only
 // the relations needed by this endpoint, never editorial AI output.
 private function getPublic(Article $article,array $relations=['category','user'],array $kinds=['translation','summary','audio','audio_en']): Article{
  $q=Article::visible()->with($relations);
  if($kinds)$q->with(['outputs'=>fn($o)=>$o->whereIn('kind',$kinds)->whereNotNull('approved_at')]);
  return $q->findOrFail($article->id);
 }
 public function home(){if(\App\Cms\WebsiteTypes::enabled(app(\App\Tenancy\CurrentSite::class)->get()))return app(UniversalWebsiteController::class)->home('en');return app(\App\Editorial\HomepageFragmentCache::class)->handle(fn()=>$this->homeLive());}
 private function homeLive(){
  $english=Edition::english();
  $query=Article::visible()->newsOnly()->forEdition($english)->with(['category','user'])->orderByDesc('featured')->orderByDesc('published_at')->orderByDesc('id');
  // The magazine's first page never displays an archive total. Keep the
  // existing ranked, visibility-checked feed cache and fetch one extra row
  // for pagination metadata instead of counting every eligible article.
  if(\Illuminate\Pagination\Paginator::resolveCurrentPage()===1){
   $batch=config('lnn.homepage_batch_relations',true);
   if($batch)$query->setEagerLoads([]);
   $rows=app(\App\Editorial\PublicFeed::class)->rows($query,'home',13,$english);
   $articles=new \Illuminate\Pagination\Paginator($rows,12,1,['path'=>\Illuminate\Pagination\Paginator::resolveCurrentPath()]);
   if($batch){
    $design=app(\App\Themes\Design::class)->current();
    if($design['template']==='nepal-hd'&&!\App\Themes\HomepageBuilder::enabled($design)){
     $articles->getCollection()->load(['category','user','outputs'=>fn($q)=>$q->where('kind','translation')->whereNotNull('approved_at')]);
     return view('home',['articles'=>$articles,'category'=>null]);
    }
    $feeds=app(\App\Editorial\HomepageFeeds::class)->build($articles->getCollection(),$design,$english);
    return view('home',['articles'=>$articles,'category'=>null,'homepageFeeds'=>$feeds]);
   }
  }else{$articles=$query->paginate(12);}
  return view('home',['articles'=>$articles,'category'=>null]);
 }
 public function search(\Illuminate\Http\Request $r){
  $d=$r->validate(['q'=>'required|string|max:100']);$q=trim($d['q']);$en=Edition::english();
  $ids=app(\App\Services\SemanticNews::class)->search($q,$en);
  $query=Article::visible()->newsOnly()->forEdition($en)->with(['category','user'])->where(function($a)use($q,$en,$ids){
   $language=$en?'en':'ne';$a->where(fn($b)=>$b->where('source_language',$language)->where('title','like','%'.$q.'%'))->orWhere(fn($b)=>$b->where('source_language','<>',$language)->whereHas('outputs',fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')->whereColumn('ai_outputs.source_hash','articles.current_source_hash')->where('payload->title','like','%'.$q.'%')))->orWhere(fn($b)=>$b->where('source_language','<>',$language)->where('retained_translation->payload->title','like','%'.$q.'%'));
   if($ids)$a->orWhereIn('articles.id',$ids);
  });
  if($ids){$case='CASE articles.id ';foreach($ids as $i=>$id)$case.='WHEN '.(int)$id.' THEN '.(int)$i.' ';$query->orderByRaw($case.'ELSE 1001 END');}
  return view('home',['articles'=>$query->latest('published_at')->orderByDesc('id')->paginate(12)->withQueryString(),'category'=>null,'search'=>$q]);
 }
 public function category(Category $category){abort_if(str_starts_with($category->slug,'demo-')&&!\App\Editorial\DemoNews::allowed(),404);if(in_array($category->slug,['shorts','demo-shorts'],true))return redirect(Edition::route('shorts'));$articles=Article::inCategory($category->id)->visible()->newsOnly()->with('category')->forEdition(Edition::english())->with('user')->latest('published_at')->orderByDesc('id')->paginate(24);
  // The scoped relationship already guarantees this category for every row.
  foreach($articles->getCollection() as $item)$item->setRelation('category',$category);
  return view('home',['articles'=>$articles,'category'=>$category]);}
 public function shorts(){return view('shorts',['shorts'=>Article::visible()->shorts()->with(['category','user','outputs'])->latest('published_at')->orderByDesc('id')->paginate(24)]);}
 public function show(Article $article){if($article->archivePermalink()){$a=$this->getPublic($article,[],['translation']);abort_unless($a->hasEdition(false),404);return redirect($a->publicUrl(false),301);}return $this->detail($article,false);}
 public function english(Article $article){if($article->archivePermalink()){$a=$this->getPublic($article,[],['translation']);abort_unless($a->hasEdition(true),404);return redirect($a->publicUrl(true),301);}return $this->detail($article,true);}
 private function detail(Article $article,bool $english){
  $article=$this->getPublic($article);request()->route()->setParameter('article',$article);if($article->isShortFormat()){$before=Article::visible()->shorts()->where(fn($q)=>$q->where('published_at','>',$article->published_at)->orWhere(fn($b)=>$b->where('published_at',$article->published_at)->where('id','>',$article->id)))->count();return redirect(route($english?'shorts.en':'shorts',['page'=>intdiv($before,24)+1]).'#short-'.$article->id);}$translation=$article->publicTranslation();abort_unless($article->hasEdition($english),404);
  if(request()->isMethod('GET')&&!$article->is_demo)Article::whereKey($article->id)->toBase()->increment('views');
  $related=app(\App\Editorial\ReaderRecommendations::class)->choose($article,$english);
  $reader=auth('reader')->user();
  $all=\App\Models\ReaderComment::where('article_id',$article->id)->where('status','approved')->with('reader')->withCount(['reactions as likes_count'=>fn($q)=>$q->where('reaction','like'),'reactions as dislikes_count'=>fn($q)=>$q->where('reaction','dislike')])->when($reader,fn($q)=>$q->with(['reactions'=>fn($b)=>$b->where('reader_account_id',$reader->id)]))->orderBy('id')->limit(500)->get();
  $groups=$all->groupBy(fn($c)=>$c->parent_id??0);
  $tree=function($parent,$depth)use(&$tree,$groups){return ($groups->get($parent)??collect())->map(function($c)use(&$tree,$depth){$c->setRelation('replies',$depth<\App\Models\ReaderComment::MAX_DEPTH?$tree($c->id,$depth+1):collect());return $c;});};
  $comments=$tree(0,1)->reverse()->values();
  return view('article',compact('article','english','translation','related','comments'));
 }
 public function inlineImage(Article $article,int $asset){$article=$this->getPublic($article,[],[]);abort_unless(in_array($asset,array_map('intval',array_column(array_merge($article->inline_media??[],$article->retained_translation['inline_media']??[]),'asset_id')),true),404);$media=\App\Models\MediaAsset::findOrFail($asset);return $this->publicImageResponse($media->path);}
 public function image(Article $article){$edition=request('edition');$article=$this->getPublic($article,[],in_array($edition,['en','ne'],true)?['translation']:[]);$path=request('edition')==='en'?$article->editionImage(true):(request('edition')==='ne'?$article->editionImage(false):$article->image_path);abort_unless($path,404);return $this->publicImageResponse($path);}
 public function shareImage(Article $article,string $edition){
  $english=$edition==='en';$article=$this->getPublic($article,[],['translation']);
  abort_unless($article->hasEdition($english),404);
  try{return app(\App\Editorial\ArticleSocialPreview::class)->response($article,$english);}
  catch(\League\Flysystem\FilesystemException|\Aws\Exception\AwsException $e){
   \Illuminate\Support\Facades\Log::warning('Social image storage temporarily unavailable',['website_id'=>app(\App\Tenancy\CurrentSite::class)->id(),'exception'=>$e::class]);
   return response('Image temporarily unavailable.',503,['Cache-Control'=>'private, no-store','Retry-After'=>'30','Content-Type'=>'text/plain']);
  }
 }
 private function publicImageResponse(string $path){
  $width=\App\Editorial\NewsImage::requestedWidth();
  try{$target=app(\App\Editorial\NewsImage::class)->path($path,$width);}
  catch(\League\Flysystem\FilesystemException|\Aws\Exception\AwsException $e){
   \Illuminate\Support\Facades\Log::warning('Public image storage temporarily unavailable',['website_id'=>app(\App\Tenancy\CurrentSite::class)->id(),'exception'=>$e::class]);
   return response('Image temporarily unavailable.',503,['Cache-Control'=>'private, no-store','Retry-After'=>'30','Content-Type'=>'text/plain']);
  }
  $response=response()->file(Storage::disk('local')->path($target),['Content-Type'=>'image/webp','Cache-Control'=>'public, no-cache','X-Content-Type-Options'=>'nosniff']);
  // The derivative filename binds the source and logo contents, renderer version and width.
  // Revalidate through the live public route before returning 304.
  if((int)config('lnn.news_image_cdn_ttl',0)>0&&!\App\Editorial\DemoNews::allowed()&&!app(\App\Themes\Design::class)->preview()&&!auth('web')->check()&&!auth('reader')->check()){
   request()->attributes->set('news.image.cdn_eligible',true);
  }
  $response->headers->set('X-News-Image-Cache',request()->attributes->get('news.image.cache','MISS'));
  $response->setEtag(pathinfo($target,PATHINFO_FILENAME),true);
  $response->isNotModified(request());return $response;
 }
 public function audio(Article $article){$kind=request('edition')==='en'?'audio_en':'audio';$article=$this->getPublic($article,[],['translation',$kind]);$output=$article->approved($kind);abort_unless($output&&\App\Editorial\Narration::matches($article,$kind,$output->payload),404);$path=$output->payload['path'];abort_unless(\App\Editorial\MediaObjects::exists($path),404);return \App\Editorial\MediaObjects::response($path,['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-cache']);}
 public function legacy(int $legacy){
  $article=Article::visible()->where('legacy_id',$legacy)->firstOrFail();
  if(!$article->archivePermalink())return redirect($article->publicUrl($article->sourceLanguage()==='en'),301);
  request()->route()->setParameter('article',$article);
  return $this->detail($article,$article->sourceLanguage()==='en');
 }
 public function legacyTranslation(int $legacy){
  $article=Article::visible()->where('legacy_id',$legacy)->firstOrFail();
  abort_unless($article->archivePermalink(),404);
  $english=request()->routeIs('legacy.en');
  abort_unless($article->hasEdition($english),404);
  if($english===($article->sourceLanguage()==='en'))return redirect($article->publicUrl($english),301);
  request()->route()->setParameter('article',$article);
  return $this->detail($article,$english);
 }
}
