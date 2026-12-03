<?php
namespace App\Editorial;
use App\Models\{ReaderComment,AiUsage};
use App\Billing\{Entitlements,Credits};
use App\Services\SemanticNews;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,Http,Log};
final class CommentScreening{
 public function screen(ReaderComment $comment):bool{
  if($comment->ai_screen!==null||$comment->status!=='pending')return false;
  $lic=app(Entitlements::class)->requireAi('moderation');
  $lock=Cache::lock('comment-screen:'.app(CurrentSite::class)->id().':'.$comment->id,45);if(!$lock->get())return false;$usage=null;
  try{
   $comment->refresh();if($comment->ai_screen!==null||$comment->status!=='pending')return false;
   $usage=AiUsage::create(['article_id'=>$comment->article_id,'kind'=>'moderation','source_hash'=>hash('sha256',$comment->body),'status'=>'started','input_chars'=>mb_strlen($comment->body),'billing_mode'=>$lic->ai_mode]);
   if($lic->ai_mode==='prepaid')app(Credits::class)->reserve($lic->organisation_id,'moderation','usage:'.$usage->id);
   $r=Http::withToken(app(SemanticNews::class)->key($lic))->connectTimeout(4)->timeout(15)->post('https://api.openai.com/v1/moderations',['model'=>'omni-moderation-latest','input'=>$comment->body])->throw()->json();
   $result=$r['results'][0]??null;if(!is_array($result)||!is_bool($result['flagged']??null))throw new \RuntimeException('Invalid moderation response');
   $categories=array_keys(array_filter($result['categories']??[],fn($v)=>$v===true));$spam=preg_match('~https?://|www\.~i',$comment->body)===1;
   $comment->update(['ai_screen'=>['flagged'=>$result['flagged'],'categories'=>$categories,'possible_link_spam'=>$spam,'screened_at'=>now()->toIso8601String()]]);
   $usage->update(['status'=>'generated']);return true;
  }catch(\Throwable $e){$usage?->update(['status'=>'failed']);Log::warning('Comment screening failed',['comment_id'=>$comment->id,'exception'=>get_class($e)]);return false;}finally{$lock->release();}
 }
}