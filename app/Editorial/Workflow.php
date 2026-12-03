<?php
namespace App\Editorial;
use App\Models\{Article,EditorialEvent};
use Illuminate\Support\Facades\DB;
class Workflow {
 public function record(Article $a,?string $old,?int $actor,string $action):void{
  \App\Models\ArticleRevision::firstOrCreate(['article_id'=>$a->id,'revision'=>$a->revision],['user_id'=>$actor,'snapshot'=>$a->only(\App\Models\ArticleRevision::FIELDS)+['is_short'=>false,'featured'=>false]]);
  EditorialEvent::create(['article_id'=>$a->id,'user_id'=>$actor,'action'=>$action,'from_status'=>$old,'to_status'=>$a->status,'revision'=>$a->revision]);
 }
 public function publishDue():int{
  $total=0;
  foreach(Article::where('status','scheduled')->where('scheduled_at','<=',now())->select('id')->lazyById(100) as $candidate){
   $total+=DB::transaction(function()use($candidate){
    $a=Article::lockForUpdate()->findOrFail($candidate->id);
    if($a->status!=='scheduled'||!$a->scheduled_at||$a->scheduled_at->isFuture())return 0;
    $a->update(['status'=>'published','published_at'=>$a->scheduled_at,'scheduled_at'=>null,'revision'=>$a->revision+1]);
    $this->record($a,'scheduled',null,'scheduled_publication');return 1;
   });
  }
  return $total;
 }
}
