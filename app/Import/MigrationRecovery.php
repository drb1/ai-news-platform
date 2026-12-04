<?php
namespace App\Import;
use App\Editorial\{ArticleText,MediaObjects,Workflow};
use App\Models\{Article,MediaAsset};
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;

final class MigrationRecovery{
 public function held():iterable{
  foreach(Article::where('status','draft')->whereNotNull('legacy_id')->lazyById(200) as $a)if($this->issues($a))yield $a;
 }
 public function issues(Article $a):array{
  $l=$a->legacy_data??[];
  return $a->status==='draft'&&empty($l['migration_reviewed_at'])&&is_array($l['migration_issues']??null)?$l['migration_issues']:[];
 }
 public function eligible(Article $a):bool{
  $issues=$this->issues($a);
  if(!$issues||!$a->published_at||$a->published_at->isFuture()||trim($a->title)===''||trim(str_replace("\xc2\xa0",' ',ArticleText::plain($a->body,$a->body_format??'plain')))==='')return false;
  foreach($issues as $i)if(!is_string($i)||!preg_match('/^(?:Missing or unsupported media: |Verified attachment derivative: |Original format converted \(|Recovered original media: )/D',$i))return false;
  return true;
 }
 public function approve(int $id,int $revision,int $actor,bool $publish):bool{
  return DB::transaction(function()use($id,$revision,$actor,$publish){
   $a=Article::lockForUpdate()->find($id);
   if(!$a||$a->revision!==$revision||!$this->eligible($a))return false;
   if($a->image_path&&!MediaObjects::exists($a->image_path))return false;
   foreach($a->inline_media??[] as $row){$asset=MediaAsset::find($row['asset_id']??0);if(!$asset||!MediaObjects::exists($asset->path))return false;}
   $l=$a->legacy_data;$l['migration_reviewed_at']=now()->toIso8601String();$l['migration_reviewed_by']=$actor;$l['migration_resolution']='editor_accepted_media_limitations';
   $a->forceFill(['legacy_data'=>$l,'import_translation'=>true,'revision'=>$a->revision+1,'status'=>$publish?'published':'draft'])->save();
   app(Workflow::class)->record($a,'draft',$actor,'migration_bulk_review_resolved');return true;
  });
 }
 private function missing(Article $a):array{
  $paths=[];$prefix='Missing or unsupported media: ';
  foreach($this->issues($a) as $issue)if(is_string($issue)&&str_starts_with($issue,$prefix)){
   foreach(explode('; ',substr($issue,strlen($prefix))) as $p)if(preg_match('~^[0-9]{4}/(?:0[1-9]|1[0-2])/[^\\x00-\\x1f\\\\]+\\.(?:jpe?g|png|webp|gif|bmp)$~iD',$p)&&!preg_match('~(?:^|/)\\.\\.?(?:/|$)~',$p))$paths[$p]=true;
  }
  return array_keys($paths);
 }
 /** Restore only exact referenced originals. Never replace editorial changes. */
 public function recover(int $id,int $actor,string $root,bool $execute,int $minFreeMb=15360):array{
  $root=realpath($root);if(!$root||!is_dir($root))throw new \RuntimeException('Source uploads directory unavailable.');
  $written=[];
  try{return DB::transaction(function()use($id,$actor,$root,$execute,$minFreeMb,&$written){
   $a=Article::lockForUpdate()->find($id);if(!$a||!$this->issues($a))return [];
   $l=$a->legacy_data;
   if($a->revision!==1&&($l['migration_recovery_revision']??null)!==$a->revision)return [];
   $missing=$this->missing($a);$recovered=$l['migration_recovered_paths']??[];
   $featured=$a->image_path;$inline=$a->inline_media??[];$found=[];$refs=[];
   if(!$featured&&is_string($l['image_path']??null))$refs[]=['path'=>$l['image_path'],'featured'=>true];
   foreach($l['inline_images']??[] as $i=>$row)if(is_string($row['path']??null))$refs[]=['path'=>$row['path'],'featured'=>false,'after'=>$i+1,'alt'=>$row['alt']??''];
   foreach($refs as $ref){
    $p=$ref['path'];$key=($ref['featured']?'featured:':'inline:'.$ref['after'].':').$p;
    if(!in_array($p,$missing,true)||isset($recovered[$key]))continue;
    if(!$ref['featured']){
     // Ambiguous basename matches are left for an editor rather than duplicated.
     $exists=false;foreach($inline as $row){$asset=MediaAsset::find($row['asset_id']??0);if($asset&&$asset->name===mb_substr(basename($p),0,150)){$exists=true;break;}}if($exists)continue;
    }
    $resolved=LegacyMedia::resolve($root,$p);if(!$resolved||$resolved['converted'])continue;
    $found[]=$key;if(!$execute)continue;
    $bytes=file_get_contents($resolved['file']);if(!is_string($bytes))throw new \RuntimeException('Cannot read source image.');
    $free=disk_free_space(Storage::disk('local')->path(''));if($free===false||$free<$minFreeMb*1048576+strlen($bytes)*3)throw new \RuntimeException('Insufficient free space.');
    $info=getimagesizefromstring($bytes);$ext=match($info[2]??null){IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp',default=>throw new \RuntimeException('Unsupported recovered image.')};
    $dest=MediaObjects::newPath('articles','wp-'.Str::uuid().'.'.$ext);$written[]=$dest;MediaObjects::put($dest,$bytes);
    if($ref['featured'])$featured=$dest;else{
     $asset=MediaAsset::create(['user_id'=>$actor,'name'=>mb_substr(basename($p),0,150),'path'=>$dest,'alt_text'=>mb_substr((string)$ref['alt'],0,255)]);
     $inline[]=['asset_id'=>$asset->id,'after'=>$ref['after'],'alt_text'=>$ref['alt']];
    }
    $recovered[$key]=$dest;
   }
   if($execute&&$found){
    $l['migration_recovered_paths']=$recovered;$l['migration_recovery_revision']=$a->revision+1;
    $l['migration_issues']=array_values(array_unique(array_merge($this->issues($a),['Recovered original media: verify placement and remaining references.'])));
    $a->forceFill(['legacy_data'=>$l,'image_path'=>$featured,'inline_media'=>$inline,'revision'=>$a->revision+1])->save();
    app(Workflow::class)->record($a,'draft',$actor,'migration_media_recovered');
   }return $found;
  });}catch(\Throwable $e){foreach($written as $p){try{MediaObjects::delete($p);}catch(\Throwable){}}throw $e;}
 }
}
