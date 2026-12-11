<?php
namespace App\Http\Controllers;
use App\Models\{Article,AiOutput};
use App\Editorial\{Access,TranslationLayout,ArticleText};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class TranslationEditController{
 public static function version(AiOutput $o):string{return hash('sha256',json_encode([$o->payload,$o->pending_payload,$o->approved_at],JSON_THROW_ON_ERROR));}
 private function current(Article $a,AiOutput $o):void{abort_unless($o->article_id===$a->id&&$o->kind==='translation'&&$o->source_hash===$a->sourceHash(),404);}
 public function edit(Article $article,AiOutput $output,Access $access){
  $access->requirePublisher();$this->current($article,$output);$payload=$output->pending_payload??$output->payload;$source=(new TranslationLayout($article))->segments();
  $translated=[];if(isset($payload['body_html'])){$copy=new Article(['body'=>$payload['body_html'],'body_format'=>'html']);$translated=(new TranslationLayout($copy))->segments();}
  return view('admin.translation-edit',['article'=>$article,'output'=>$output,'source'=>$source,'translated'=>$translated,'payload'=>$payload,'version'=>self::version($output)]);
 }
 public function save(Request $r,Article $article,AiOutput $output,Access $access){
  $access->requirePublisher();if($r->filled('segments_json')){try{$segments=json_decode($r->input('segments_json'),true,512,JSON_THROW_ON_ERROR);if(!is_array($segments)||!array_is_list($segments))throw new \RuntimeException();$r->merge(['segments'=>$segments]);}catch(\Throwable){throw \Illuminate\Validation\ValidationException::withMessages(['segments'=>'Invalid translated text.']);}}$d=$r->validate(['version'=>'required|string|size:64','title'=>'required|string|max:250','segments'=>'required|array','segments.*'=>'required|string','summary'=>'nullable|string']);
  DB::transaction(function()use($article,$output,$d){
   $a=Article::lockForUpdate()->findOrFail($article->id);$o=$a->outputs()->lockForUpdate()->findOrFail($output->id);$this->current($a,$o);abort_unless(hash_equals(self::version($o),$d['version']),409,'Translation changed; reopen the editor.');
   try{$html=(new TranslationLayout($a))->render($d['segments']);}catch(\Throwable){throw \Illuminate\Validation\ValidationException::withMessages(['segments'=>'Every source segment needs a translation.']);}
   $payload=['title'=>$d['title'],'body_html'=>$html,'body'=>ArticleText::plain($html,'html'),'language'=>$a->targetLanguage(),'layout_version'=>1,'summary_points'=>array_values(array_filter(array_map('trim',preg_split('/\R/u',$d['summary']??''))))];
   if($o->approved_at)$o->update(['pending_payload'=>$payload,'auto_approval_pending'=>false]);else $o->update(['payload'=>$payload,'auto_approval_pending'=>false]);
  });return redirect()->route('admin.edit',$article)->with('notice','Translation saved for review. The previously approved version remains live.');
 }
}