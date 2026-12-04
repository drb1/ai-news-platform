<?php
namespace App\Import;
use App\Editorial\MediaObjects;
use App\Models\MediaAsset;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;

/** Only remove missing local library records; never remove physical objects. */
final class MissingMediaCleanup{
 public function run(bool $execute,callable $report):array{
  $site=app(CurrentSite::class)->get();$id=$site->id;$disk=Storage::disk('local');
  foreach(BulkMigrationMonitor::all() as $run)if(in_array($run['status'],['running','retrying'],true))throw new \RuntimeException('Stop active migrations first.');
  if(DB::table('editor_recoveries')->where('website_id',$id)->exists()||DB::table('wordpress_imports')->where('website_id',$id)->whereIn('status',['ready','running'])->exists())throw new \RuntimeException('Resolve pending editor recoveries and import jobs first.');
  $missing=[];foreach(MediaAsset::lazyById(500) as $m){
   if(!MediaObjects::remote($m->path)&&str_starts_with($m->path,'sites/'.$id.'/')&&!$disk->exists($m->path))$missing[$m->id]=$m;
  }
  // Collect all references from current articles, retained editions, revisions,
  // ads, website settings and design. Treat unknown keys conservatively.
  $protected=[];$paths=[];foreach($missing as $m)$paths[$m->path]=$m->id;
  $scan=function(mixed $v,?string $key=null)use(&$scan,&$protected,$missing,$paths){
   if(is_array($v)){foreach($v as $k=>$value)$scan($value,is_string($k)?$k:$key);return;}
   if(is_string($v)){if(isset($paths[$v]))$protected[$paths[$v]]=true;
    foreach($paths as $p=>$asset)if(str_contains($v,$p))$protected[$asset]=true;}
   if((is_int($v)||(is_string($v)&&ctype_digit($v)))&&$key&&preg_match('/(?:asset|logo|image|media|placeholder).*id/i',$key)&&isset($missing[(int)$v]))$protected[(int)$v]=true;
  };
  $json=function($value)use($scan){if($value!==null){$data=json_decode((string)$value,true,512,JSON_THROW_ON_ERROR);$scan($data);}};
  $scan($site->publisher_profile??[]);
  foreach(DB::table('website_designs')->where('website_id',$id)->get(['draft','published']) as $r){$json($r->draft);$json($r->published);}
  foreach(DB::table('advertisements')->where('website_id',$id)->pluck('media_asset_id') as $asset)$protected[$asset]=true;
  foreach(DB::table('articles')->where('website_id',$id)->select('id','image_path','inline_media','retained_translation','body','legacy_data')->lazyById(300) as $r){$scan($r->image_path);$scan($r->body);$json($r->inline_media);$json($r->retained_translation);$json($r->legacy_data);}
  foreach(DB::table('article_revisions')->where('website_id',$id)->select('id','snapshot')->lazyById(300) as $r)$json($r->snapshot);
  foreach(DB::table('ai_outputs')->where('website_id',$id)->select('id','payload','pending_payload')->lazyById(300) as $r){$json($r->payload);$json($r->pending_payload);}
  $safe=array_diff_key($missing,$protected);$report(count($missing).' missing local records; '.count($safe).' unreferenced; '.(count($missing)-count($safe)).' retained for review.');
  foreach($safe as $m)$report('Candidate '.$m->id.' '.$m->path);
  if($execute&&$safe){
   // Save all candidate rows privately before any deletion. Operators must
   // quiesce editing and imports; foreign keys remain enabled.
   $backup='sites/'.$id.'/imports/missing-media-cleanup-'.Str::uuid().'.json';
   if(!$disk->put($backup,json_encode(array_values(array_map(fn($m)=>$m->getAttributes(),$safe)),JSON_THROW_ON_ERROR)))throw new \RuntimeException('Unable to archive candidate records.');
   DB::transaction(function()use($safe,$disk){foreach($safe as $m){
    $fresh=MediaAsset::lockForUpdate()->findOrFail($m->id);if($fresh->path!==$m->path||$disk->exists($m->path))throw new \RuntimeException('Media changed; rerun preview.');
    $fresh->delete();
   }});
   $report('Archived deleted records at '.$backup);
  }
  return ['missing'=>count($missing),'unreferenced'=>count($safe),'deleted'=>$execute?count($safe):0];
 }
}
