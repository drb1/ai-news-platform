<?php
namespace App\Editorial;
use App\Models\{ReaderComment,AiUsage,Article,Website};
use App\Billing\{Entitlements,Credits};
use App\Services\SemanticNews;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Cache,Http,Log,DB,Mail};
final class CommentScreening{
 public function screen(ReaderComment $comment,bool $manual=false):bool{
  $site=app(CurrentSite::class)->get();
  $lock=Cache::lock('comment-screen:'.$site->id.':'.$comment->id,120);if(!$lock->get())return false;
  $usage=null;
  try{
   $comment->refresh();
   if($comment->status!=='pending')return false;
   if($comment->ai_screen!==null&&!$manual){$this->notify($comment);return false;}
   if(!$manual&&($comment->screen_attempts>=3||($comment->screen_attempted_at&&$comment->screen_attempted_at->gt(now()->subMinutes(5))))){$this->notify($comment);return false;}
   $comment->update(['screen_attempts'=>$comment->screen_attempts+1,'screen_attempted_at'=>now()]);
   try{
    $lic=app(Entitlements::class)->requireAi('moderation');
    $key=$lic->ai_mode==='gateway'?null:app(SemanticNews::class)->key($lic);
    $usage=DB::transaction(function()use($site,$comment,$lic){
     Website::lockForUpdate()->findOrFail($site->id);
     if(AiUsage::where('kind','moderation')->where('created_at','>=',now()->startOfDay())->count()>=max(1,(int)config('lnn.comment_daily_limit',200)))throw new \RuntimeException('Daily screening limit reached');
     return AiUsage::create(['article_id'=>$comment->article_id,'kind'=>'moderation','source_hash'=>hash('sha256',$comment->body),'status'=>'started','input_chars'=>mb_strlen($comment->body),'billing_mode'=>$lic->ai_mode]);
    });
    if($lic->ai_mode==='prepaid')app(Credits::class)->reserve($lic->organisation_id,'moderation','usage:'.$usage->id);
    $payload=['model'=>'omni-moderation-latest','input'=>$comment->body];$r=$lic->ai_mode==='gateway'?app(\App\Services\GlobalAi::class)->request($lic,'moderation',$payload):Http::withToken($key)->connectTimeout(4)->timeout(15)->post('https://api.openai.com/v1/moderations',$payload)->throw()->json();
    $result=$r['results'][0]??null;if(!is_array($result)||!is_bool($result['flagged']??null))throw new \RuntimeException('Invalid moderation response');
    $categories=array_keys(array_filter($result['categories']??[],fn($v)=>$v===true));
    $spam=preg_match('~https?://|www\\.~i',$comment->body)===1;
    $screen=['flagged'=>$result['flagged'],'categories'=>$categories,'possible_link_spam'=>$spam,'screened_at'=>now()->toIso8601String()];
    DB::transaction(function()use($comment,$screen,$site){
     $fresh=ReaderComment::lockForUpdate()->findOrFail($comment->id);
     if($fresh->status!=='pending')return;
     $clean=!$screen['flagged']&&!$screen['possible_link_spam']&&Article::visible()->whereKey($fresh->article_id)->exists()&&$fresh->ancestorsApproved();
     $fresh->update(['ai_screen'=>$screen,'status'=>$clean?'approved':'pending']);
    });
    $usage->update(['status'=>'generated']);
    $comment->refresh();if($comment->status==='pending')$this->notify($comment);
    return true;
   }catch(\Throwable $e){
    $usage?->update(['status'=>'failed']);Log::warning('Comment screening failed',['website_id'=>$site->id,'comment_id'=>$comment->id,'exception'=>get_class($e)]);
    $comment->refresh();if($comment->status==='pending')$this->notify($comment);
    return false;
   }
  }finally{$lock->release();}
 }
 private function notify(ReaderComment $comment):void{
  if($comment->review_notified_at||$comment->status!=='pending')return;
  $site=app(CurrentSite::class)->get();
  $emails=$site->members()->wherePivotIn('role',['owner','editor'])->whereNull('users.suspended_at')->pluck('users.email')->filter()->unique()->values();
  if($emails->isEmpty()||in_array(config('mail.default'),['log','array',null],true))return;
  try{
   // No comment text or reader identity in email. Staff must authenticate to review.
   $url='https://'.$site->domain.'/newsroom/comments?status=pending';
   foreach($emails as $email)Mail::raw("A comment needs editorial review on ".$site->name.".\nOpen the newsroom moderation queue: ".$url,fn($m)=>$m->to($email)->subject('Comment review required'));
   $comment->update(['review_notified_at'=>now()]);
  }catch(\Throwable $e){Log::warning('Comment moderation notification failed',['website_id'=>$site->id,'comment_id'=>$comment->id,'exception'=>get_class($e)]);}
 }
}
