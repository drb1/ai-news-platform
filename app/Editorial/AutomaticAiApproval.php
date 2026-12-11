<?php
namespace App\Editorial;
use App\Models\{Article,AiOutput,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\DB;
final class AutomaticAiApproval{
 // Explicit publisher switches constitute opt-in; legacy defaults do not.
 public static function enabled(Website $site,Article $article,string $kind):bool{
  $switch=match($kind){'summary'=>'summary','translation'=>'translation_'.$article->targetLanguage(),default=>null};
  return $switch!==null&&($site->ai_automation[$switch]??false)===true;
 }
 public static function validPayload(Article $a,AiOutput $o):bool{
  $p=$o->payload??[];
  if($o->kind==='summary')return ShortSummary::valid($p['points']??null);
  return $o->kind==='translation'&&($p['language']??null)===$a->targetLanguage()
   &&is_string($p['title']??null)&&trim($p['title'])!==''
   &&is_string($p['body_html']??null)&&trim(ArticleText::plain($p['body_html'],'html'))!==''
   &&ShortSummary::valid($p['summary_points']??null);
 }
 public function run():int{
  $site=app(CurrentSite::class)->get();
  if(!($site->ai_automation['summary']??false)&&!($site->ai_automation['translation_en']??false)&&!($site->ai_automation['translation_ne']??false))return 0;
  $total=0;
  $candidates=AiOutput::where('auto_approval_pending',true)->whereNull('approved_at')->whereNull('pending_payload')
   ->whereIn('kind',['summary','translation'])->whereHas('article',fn($q)=>$q->where('is_demo',false)->where('status','published')->where('published_at','<=',now())->whereColumn('articles.current_source_hash','ai_outputs.source_hash'))
   ->where(function($q)use($site){
    $q->whereRaw('1=0');
    if($site->ai_automation['summary']??false)$q->orWhere('kind','summary');
    if($site->ai_automation['translation_en']??false)$q->orWhere(fn($b)=>$b->where('kind','translation')->whereHas('article',fn($a)=>$a->where('source_language','ne')));
    if($site->ai_automation['translation_ne']??false)$q->orWhere(fn($b)=>$b->where('kind','translation')->whereHas('article',fn($a)=>$a->where('source_language','en')));
   })->orderBy('id')->limit(100)->get(['id','article_id']);
  foreach($candidates as $candidate){
   $total+=DB::transaction(function()use($site,$candidate){
    $current=Website::lockForUpdate()->findOrFail($site->id);
    $a=Article::lockForUpdate()->find($candidate->article_id);
    if(!$a||$a->is_demo||$a->status!=='published'||!$a->published_at||$a->published_at->isFuture())return 0;
    $o=$a->outputs()->lockForUpdate()->find($candidate->id);
    if(!$o||!$o->auto_approval_pending||$o->approved_at||$o->pending_payload!==null||$o->source_hash!==$a->sourceHash())return 0;
    if(!self::enabled($current,$a,$o->kind))return 0;
    if(!empty($a->legacy_data['migration_issues'])&&empty($a->legacy_data['migration_reviewed_at'])){$o->update(['auto_approval_pending'=>false]);return 0;}
    if(!self::validPayload($a,$o)){$o->update(['auto_approval_pending'=>false]);return 0;}
    $o->update(['approved_at'=>now(),'auto_approval_pending'=>false]);
    if($o->kind==='translation'){
     if($a->retained_translation!==null)$a->update(['retained_translation'=>null]);
     $a->outputs()->where('kind',$a->targetLanguage()==='en'?'audio_en':'audio')->where('source_hash',$a->sourceHash())->delete();
    }
    app(Workflow::class)->record($a,$a->status,null,'ai_'.$o->kind.'_auto_approved');
    return 1;
   });
  }
  return $total;
 }
}
