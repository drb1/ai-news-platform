<?php
namespace App\Editorial;

use App\Models\{Article,Category,Website};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Operator-only PostgreSQL diagnostics. Never runs DDL or writes publisher data. */
final class PublicReadAudit{
 public function queries(bool $english,array $design):array{
  $news=fn()=>Article::visible()->newsOnly()->forEdition($english);
  $latest=fn(Builder $q)=>$q->latest('published_at')->orderByDesc('id');
  $queries=[
   'home_candidates'=>$news()->orderByDesc('featured')->orderByDesc('published_at')->orderByDesc('id')->limit(13)->select('articles.id'),
   'latest_candidates'=>$latest($news())->limit(12)->select('articles.id'),
   'popular_candidates'=>$latest($news()->where('views','>',0)->orderByDesc('views'))->limit(6)->select('articles.id'),
   'shorts_candidates'=>app(ShortsFeed::class)->candidates(4),
   'hero_video'=>config('lnn.homepage_video_selection',true)?app(HomepageVideoSelection::class)->heroQuery()->limit(1):$latest(Article::visible()->whereNotNull('youtube_id'))->limit(100),
  ];
  $sections=array_slice($design['sections']??[],0,8);
  foreach($sections as $i=>$section){
   $cat=Category::find((int)($section['category_id']??0));
   if(!$cat)continue;
   $layout=$section['layout']??'grid';
   if(in_array($cat->slug,['culture','demo-culture'],true)&&$layout==='grid')$layout='rows';
   if($layout==='shorts')continue;
   $q=$news()->where('category_id',$cat->id);
   if($layout==='video')$q->where(fn($v)=>$v->whereNotNull('youtube_id')->when(DemoNews::allowed(),fn($v)=>$v->orWhere(fn($demo)=>$demo->where('is_demo',true)->where('demo_media_type','video'))));
   if($layout==='video_showcase')$q->whereNotNull('youtube_id')->where('is_demo',false);
   $limit=match($layout){'rows','feature','grid4'=>4,'wide'=>5,'video_showcase'=>50,default=>6};
   $queries['section_'.($i+1).'_'.$layout]=$latest($q)->limit($limit);
   if($layout!=='video_showcase')$q->select('articles.id');
   elseif(config('lnn.homepage_video_selection',true))$queries['section_'.($i+1).'_'.$layout]=app(HomepageVideoSelection::class)->candidates($q);
  }
  return $queries;
 }

 public function run(Website $site,bool $english,bool $analyze=false):array{
  $db=DB::connection();
  if($db->getDriverName()!=='pgsql')throw new \RuntimeException('This audit requires PostgreSQL.');
  if($db->transactionLevel()!==0)throw new \RuntimeException('Run the audit outside an existing transaction.');
  return app(CurrentSite::class)->run($site,function()use($db,$site,$english,$analyze){
   return $db->transaction(function()use($db,$site,$english,$analyze){
    $db->statement('SET TRANSACTION READ ONLY');
    $db->statement("SET LOCAL statement_timeout = '3000ms'");
    $db->statement("SET LOCAL lock_timeout = '500ms'");
    $design=array_replace(app(Design::class)->defaults(),app(Design::class)->record()?->published??[]);
    $plans=[];
    foreach($this->queries($english,$design) as $name=>$query){
     $base=$query instanceof Builder?$query->toBase():$query;
     $prefix=$analyze?'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) ':'EXPLAIN (FORMAT JSON) ';
     $row=(array)$db->selectOne($prefix.$base->toSql(),$base->getBindings(),false);
     $json=json_decode((string)reset($row),true,512,JSON_THROW_ON_ERROR);
     $plans[$name]=$json[0];
    }
    // Index inventory is database-wide metadata, not a tenant's article content.
    $indexes=$db->select("SELECT tablename,indexname,indexdef FROM pg_indexes WHERE schemaname = ANY(current_schemas(false)) AND tablename IN ('articles','ai_outputs','categories','reader_comments') ORDER BY tablename,indexname",[],false);
    $settings=$db->select("SELECT name,setting,unit FROM pg_settings WHERE name IN ('shared_buffers','effective_cache_size','work_mem','max_connections','random_page_cost','effective_io_concurrency') ORDER BY name",[],false);
    return ['website_id'=>$site->id,'edition'=>$english?'en':'ne','analyzed'=>$analyze,'statement_timeout_ms'=>3000,'plans'=>$plans,'indexes'=>$indexes,'settings'=>$settings];
   },1);
  });
 }
}
