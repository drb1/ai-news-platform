<?php
namespace App\Http\Controllers;
use App\Models\{Article,ReaderComment,ReaderCommentReaction};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use App\Editorial\Access;
final class ReaderCommunityController{
 private function reader(){
  $reader=Auth::guard('reader')->user();abort_unless($reader&&(int)$reader->website_id===app(CurrentSite::class)->id(),403);return $reader;
 }
 public function comment(Request $r,Article $article){
  $reader=$this->reader();$article=Article::visible()->findOrFail($article->id);
  $d=$r->validate(['body'=>'required|string|min:2|max:1500','parent_id'=>'nullable|integer']);
  $comment=DB::transaction(function()use($d,$article,$reader){
   if(!empty($d['parent_id'])){
    $parent=ReaderComment::where('article_id',$article->id)->where('status','approved')->lockForUpdate()->findOrFail($d['parent_id']);
    abort_unless($parent->ancestorsApproved()&&$parent->depth()<ReaderComment::MAX_DEPTH,422,'Maximum reply depth reached or thread unavailable.');
   }
   return ReaderComment::create(['article_id'=>$article->id,'reader_account_id'=>$reader->id,'parent_id'=>$d['parent_id']??null,'body'=>trim($d['body']),'status'=>'pending']);
  });
  // Screen before responding to the reader. Never expose the comment until approved.
  app(\App\Editorial\CommentScreening::class)->screen($comment);
  $comment->refresh();
  $target=$article->publicUrl(($r->input('edition')==='en'&&$article->hasEdition(true))||!$article->hasEdition(false));
  if($comment->status==='approved')return redirect($target.'#comment-'.$comment->id);
  return redirect($target.'#comments')->with('reader_notice','Your comment is awaiting editorial review.');
 }
 public function react(Request $r,Article $article,ReaderComment $comment){
  $reader=$this->reader();$article=Article::visible()->findOrFail($article->id);
  $d=$r->validate(['reaction'=>'required|in:like,dislike,none']);
  return DB::transaction(function()use($article,$comment,$reader,$d,$r){
   $c=ReaderComment::where('article_id',$article->id)->where('status','approved')->lockForUpdate()->findOrFail($comment->id);abort_unless($c->ancestorsApproved(),404);
   $query=ReaderCommentReaction::where('reader_comment_id',$c->id)->where('reader_account_id',$reader->id);
   $old=$query->first();$reaction=$d['reaction'];
   if($reaction==='none'||$old?->reaction===$reaction){$old?->delete();$reaction='none';}
   elseif($old)$old->update(['reaction'=>$reaction]);
   else ReaderCommentReaction::create(['reader_comment_id'=>$c->id,'reader_account_id'=>$reader->id,'reaction'=>$reaction]);
   $result=['reaction'=>$reaction,'likes'=>$c->reactions()->where('reaction','like')->count(),'dislikes'=>$c->reactions()->where('reaction','dislike')->count()];
   return $r->expectsJson()?response()->json($result):back();
  });
 }
 public function screen(ReaderComment $comment,Access $access){$access->requirePermission('comments.moderate');$ok=app(\App\Editorial\CommentScreening::class)->screen($comment,true);return back()->with('notice',$ok?'AI screening complete. Clean comments are approved automatically.':'Screening unavailable or already completed.');}
 public function moderate(Request $r,Access $access){
  $access->requirePermission('comments.moderate');$status=$r->query('status','pending');$q=ReaderComment::query();$counts=[];
  foreach(['all','pending','approved','rejected'] as $s)$counts[$s]=(clone $q)->when($s!=='all',fn($b)=>$b->where('status',$s))->count();
  if(in_array($status,['pending','approved','rejected'],true))$q->where('status',$status);
  $search=trim((string)$r->query('q',''));if($search!=='')$q->where(fn($b)=>$b->where('body','like','%'.$search.'%')->orWhereHas('reader',fn($u)=>$u->where('name','like','%'.$search.'%'))->orWhereHas('article',fn($a)=>$a->where('title','like','%'.$search.'%')));
  return view('admin.comments',['comments'=>$q->with(['reader','article'])->withCount(['reactions as likes_count'=>fn($b)=>$b->where('reaction','like'),'reactions as dislikes_count'=>fn($b)=>$b->where('reaction','dislike')])->latest()->paginate(30)->withQueryString(),'counts'=>$counts,'status'=>$status,'search'=>$search]);
 }
 public function decide(Request $r,ReaderComment $comment,Access $access){$access->requirePermission('comments.moderate');$d=$r->validate(['status'=>'required|in:approved,rejected,pending']);DB::transaction(function()use($comment,$d){$fresh=ReaderComment::lockForUpdate()->findOrFail($comment->id);if($d['status']==='approved')abort_unless($fresh->ancestorsApproved(),422,'Approve parent comments first.');$fresh->update($d);});return back()->with('notice','Comment updated.');}
 public static function demoShareCount(Article $article):int{return 50+10*min(288,max(0,(int)floor($article->published_at->diffInMinutes(now(),false)/5)));}
 public function share(Request $r,Article $article){
  $article=Article::visible()->findOrFail($article->id);
  if($article->is_demo&&\App\Editorial\DemoNews::allowed())return response()->json(['count'=>self::demoShareCount($article),'simulated'=>true]);
  $key='share.action.'.app(CurrentSite::class)->id().'.'.$article->id;
  if(!$r->session()->has($key)){$r->session()->put($key,true);Article::whereKey($article->id)->toBase()->increment('share_actions');}
  return response()->json(['count'=>Article::whereKey($article->id)->value('share_actions')]);
 }
 public function interests(Request $r){$service=app(\App\Editorial\ReaderRecommendations::class);$key=$service->key();$r->session()->put($key.'.enabled',$r->boolean('enabled'));if(!$r->boolean('enabled'))$r->session()->forget($key.'.weights');return back();}
}
