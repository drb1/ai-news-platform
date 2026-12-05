<?php
namespace App\Console;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use App\Editorial\ArticleText;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Support\Str;

final class LegacyNewsImport{
 public function run(Website $site,User $owner,string $manifest,string $mediaRoot,bool $execute,bool $publish,callable $report):void{
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Import author must be an owner of the target website.');
  if($publish&&config('lnn.deployment_role')!=='staging')throw new \RuntimeException('Published pilot imports require DEPLOYMENT_ROLE=staging. Import drafts in other environments.');
  $file=realpath($manifest);$root=realpath($mediaRoot);
  if(!$file||!is_file($file)||filesize($file)>50*1024*1024||!$root||!is_dir($root))throw new \RuntimeException('Invalid manifest or media directory (50 MB manifest limit).');
  $data=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
  if(!is_array($data)||($data['version']??null)!==1||!is_array($data['articles']??null)||!array_is_list($data['articles'])||count($data['articles'])>1000||!count($data['articles']))throw new \RuntimeException('Expected version 1 manifest with 1–1000 articles.');
  app(CurrentSite::class)->run($site,function()use($site,$owner,$data,$root,$execute,$publish,$report){
   $seen=[];$slugs=[];$categories=[];$rows=[];$skip=0;$written=[];
   foreach($data['articles'] as $i=>$row){
    if(!is_array($row))throw new \RuntimeException('Invalid row '.($i+1));
    $v=Validator::make($row,[
     'legacy_id'=>'required|integer|min:1','slug'=>'required|string|max:220|regex:/^[a-zA-Z0-9_-]+$/D','title'=>'required|string|max:250','body'=>'required|string|max:500000','body_format'=>'required|in:plain,html,markdown','source_language'=>'required|in:ne,en',
     'category_slug'=>'required|string|max:100|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D','category_ne'=>'required|string|max:255','category_en'=>'required|string|max:255',
     'author_name'=>'nullable|string|max:255','published_at'=>'required|date_format:Y-m-d\TH:i:sP','image'=>'nullable|string|max:500','image_credit'=>'nullable|string|max:255','seo_description'=>'nullable|string|max:320','youtube_id'=>'nullable|regex:/^[A-Za-z0-9_-]{11}$/D','is_short'=>'nullable|boolean','views'=>'nullable|integer|min:0|max:2147483647','share_actions'=>'nullable|integer|min:0|max:2147483647',
     'translation'=>'nullable|array','translation.title'=>'required_with:translation|string|max:250','translation.body'=>'required_with:translation|string|max:500000','translation.body_format'=>'required_with:translation|in:plain,html,markdown'
    ]);
    if($v->fails())throw new \RuntimeException('Row '.($i+1).': '.implode(', ',$v->errors()->keys()));
    $d=$v->validated();$id=(int)$d['legacy_id'];$slug=$d['slug'];
    if(isset($seen[$id])||isset($slugs[$slug]))throw new \RuntimeException('Duplicate legacy ID or slug in manifest at row '.($i+1));
    $seen[$id]=true;$slugs[$slug]=true;
    $cat=$d['category_slug'];$names=[$d['category_ne'],$d['category_en']];
    if(isset($categories[$cat])&&$categories[$cat]!==$names)throw new \RuntimeException('Conflicting category labels: '.$cat);$categories[$cat]=$names;
    $existing=Article::where('legacy_id',$id)->first();
    if($existing){if($existing->slug!==$slug)throw new \RuntimeException('Legacy ID conflict: '.$id);$skip++;continue;}
    if(Article::where('slug',$slug)->exists())throw new \RuntimeException('Slug already belongs to another article: '.$slug);
    $d['body']=ArticleText::html($d['body'],$d['body_format']);
    if(trim(ArticleText::plain($d['body'],'html'))==='')throw new \RuntimeException('Empty sanitized content: '.$slug);
    $d['published_at']=\Illuminate\Support\Carbon::parse($d['published_at'])->utc();
    if($d['published_at']->isFuture())throw new \RuntimeException('Future publication date: '.$slug);
    $d['_image']=null;
    if(!empty($d['image'])){
     $path=realpath($root.DIRECTORY_SEPARATOR.$d['image']);
     if(!$path||!str_starts_with($path,$root.DIRECTORY_SEPARATOR)||!is_file($path)||filesize($path)>10*1024*1024)throw new \RuntimeException('Missing or unsafe image: '.$slug);
     $info=@getimagesize($path);$ext=match($info[2]??null){IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp',default=>null};
     if(!$ext||$info[0]>12000||$info[1]>12000||$info[0]*$info[1]>30000000)throw new \RuntimeException('Unsupported image: '.$slug);
     $d['_image']=[$path,$ext,hash_file('sha256',$path)];
    }
    $rows[]=$d;
   }
   $report('Preflight: '.count($rows).' new, '.$skip.' existing skipped; '.count($categories).' category mappings. '.($publish?'Published pilot':'Draft import').'.');
   if(!$execute)return;
   try{DB::transaction(function()use($site,$owner,$rows,$publish,&$written){
    Website::lockForUpdate()->findOrFail($site->id);
    foreach($rows as $d){
     if(Article::where('legacy_id',$d['legacy_id'])->orWhere('slug',$d['slug'])->exists())throw new \RuntimeException('Target changed since preflight; rerun.');
     $cat=Category::firstOrCreate(['slug'=>$d['category_slug']],['name_ne'=>$d['category_ne'],'name_en'=>$d['category_en']]);
     $path=null;if($d['_image']){[$src,$ext,$hash]=$d['_image'];$bytes=file_get_contents($src);if(hash('sha256',$bytes)!==$hash)throw new \RuntimeException('Source image changed during import.');$path='sites/'.$site->id.'/articles/import-'.Str::uuid().'.'.$ext;$written[]=$path;\App\Editorial\MediaObjects::put($path,$bytes);}
     $a=Article::create(['legacy_id'=>$d['legacy_id'],'slug'=>$d['slug'],'title'=>$d['title'],'body'=>$d['body'],'body_format'=>'html','source_language'=>$d['source_language'],'category_id'=>$cat->id,'user_id'=>$owner->id,'author_name'=>$d['author_name']??null,'status'=>$publish?'published':'draft','published_at'=>$d['published_at'],'image_path'=>$path,'image_credit'=>$d['image_credit']??null,'seo_description'=>$d['seo_description']??null,'youtube_id'=>$d['youtube_id']??null,'is_short'=>$d['is_short']??false,'revision'=>1]);
     $a->forceFill(['views'=>$d['views']??0,'share_actions'=>$d['share_actions']??0])->save();app(\App\Editorial\Workflow::class)->record($a,null,$owner->id,'legacy_import');
     if(!empty($d['translation'])){$t=$d['translation'];$html=ArticleText::html($t['body'],$t['body_format']);$a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>$t['title'],'body_html'=>$html,'body'=>ArticleText::plain($html,'html'),'language'=>$a->targetLanguage(),'summary_points'=>[]]]);}
    }
   });}catch(\Throwable $e){foreach($written as $path)Storage::disk('local')->delete($path);throw $e;}
   $report('Committed '.count($rows).' articles; existing records unchanged. Imported translations require approval.');
  });
 }
}
