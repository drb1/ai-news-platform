<?php
namespace App\Import;

use App\Editorial\{ArticleText,MediaObjects,Workflow};
use App\Models\{Article,MediaAsset,Website,User};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\DB;

/** Explicit operator batches: no automatic publication or paid requests. */
final class ArchiveRelease{
 public function eligible(Article $a):bool{
  $legacy=$a->legacy_data??[];
  if($a->is_demo||!$a->legacy_id||($legacy['source']??null)!=='wordpress'||empty($legacy['source_fingerprint'])||!empty($legacy['migration_issues'])||!$a->published_at||$a->published_at->isFuture()||trim($a->title)===''||trim(str_replace("\xc2\xa0",' ',ArticleText::plain($a->body,$a->body_format??'plain')))==='')return false;
  if($a->image_path&&!MediaObjects::exists($a->image_path))return false;
  foreach($a->inline_media??[] as $row){$asset=MediaAsset::find($row['asset_id']??0);if(!$asset||!MediaObjects::exists($asset->path))return false;}
  return true;
 }
 public function run(Website $site,User $owner,string $action,int $limit,int $after,bool $execute):array{
  if(!in_array($action,['publish','prepare-translation'],true)||$limit<1||$limit>500||$after<0)throw new \RuntimeException('Invalid release options.');
  if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new \RuntimeException('Publisher owner required.');
  if($execute&&(!$site->active||$site->remote_server_id))throw new \RuntimeException('Active local publisher required.');
  return app(CurrentSite::class)->run($site,function()use($owner,$action,$limit,$after,$execute){
   foreach(BulkMigrationMonitor::all() as $run)if(in_array($run['status'],['running','retrying'],true))throw new \RuntimeException('Stop active bulk imports first.');
   $q=Article::whereNotNull('legacy_id')->where('id','>',$after)->where('is_demo',false);
   if($action==='publish')$q->where('status','draft')->where('revision',1);
   else $q->whereIn('status',['draft','review','published'])->where('import_translation',false)->whereDoesntHave('outputs',fn($b)=>$b->where('kind','translation')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->whereNotExists(fn($b)=>$b->selectRaw('1')->from('ai_usages')->whereColumn('ai_usages.website_id','articles.website_id')->whereColumn('ai_usages.article_id','articles.id')->whereColumn('ai_usages.source_hash','articles.current_source_hash')->where('ai_usages.kind','translation'));
   $result=['mode'=>$execute?'execute':'dry-run','action'=>$action,'examined'=>0,'eligible'=>0,'changed'=>0,'skipped'=>0,'next_after'=>$after,'legacy_ids'=>[]];
   foreach($q->orderBy('id')->limit($limit)->get() as $candidate){
    $result['examined']++;$result['next_after']=$candidate->id;
    $out=DB::transaction(function()use($candidate,$owner,$action,$execute){
     $a=Article::lockForUpdate()->find($candidate->id);
     if(!$a||$a->revision!==$candidate->revision||$a->status!==$candidate->status||!$this->eligible($a))return false;
     if($action==='publish'&&($a->status!=='draft'||$a->revision!==1))return false;
     if($action==='prepare-translation'&&($a->import_translation||$a->outputs()->where('kind','translation')->where('source_hash',$a->sourceHash())->exists()||\App\Models\AiUsage::where('article_id',$a->id)->where('kind','translation')->where('source_hash',$a->sourceHash())->exists()))return false;
     if($execute){
      if($action==='publish'){$a->update(['status'=>'published','revision'=>$a->revision+1]);app(Workflow::class)->record($a,'draft',$owner->id,'archive_release');}
      else $a->forceFill(['import_translation'=>true])->save();
     }
     return true;
    });
    if($out){$result['eligible']++;$result['legacy_ids'][]=$candidate->legacy_id;if($execute)$result['changed']++;}
    else $result['skipped']++;
   }
   return $result;
  });
 }
}
