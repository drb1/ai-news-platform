<?php
namespace App\Http\Controllers;
use App\Models\{Article,ReaderComment};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Editorial\Access;
final class ReaderCommunityController{
 public function comment(Request $r,Article $article){
  $reader=Auth::guard('reader')->user();abort_unless($reader,403);$article=Article::visible()->findOrFail($article->id);
  $d=$r->validate(['body'=>'required|string|min:2|max:1500','parent_id'=>'nullable|integer']);
  if(!empty($d['parent_id']))ReaderComment::where('article_id',$article->id)->whereNull('parent_id')->where('status','approved')->findOrFail($d['parent_id']);
  ReaderComment::create(['article_id'=>$article->id,'reader_account_id'=>$reader->id,'parent_id'=>$d['parent_id']??null,'body'=>trim($d['body']),'status'=>'pending']);
  return back()->with('reader_notice','Your comment is awaiting moderation.');
 }
 public function screen(ReaderComment $comment,Access $access){$access->requirePublisher();$ok=app(\App\Editorial\CommentScreening::class)->screen($comment);return back()->with('notice',$ok?'AI screening complete. Review the result.':'Screening unavailable or already completed.');}
 public function moderate(Access $access){$access->requirePublisher();return view('admin.comments',['comments'=>ReaderComment::with(['reader','article'])->latest()->paginate(30)]);}
 public function decide(Request $r,ReaderComment $comment,Access $access){$access->requirePublisher();$d=$r->validate(['status'=>'required|in:approved,rejected']);$comment->update($d);return back()->with('notice','Comment updated.');}
 public function share(Request $r,Article $article){
  $article=Article::visible()->findOrFail($article->id);
  if($article->is_demo)return response()->json(['count'=>100+min(288,max(0,(int)floor($article->published_at->diffInMinutes(now(),false)/5)))]);
  $key='share.action.'.app(CurrentSite::class)->id().'.'.$article->id;
  if(!$r->session()->has($key)){$r->session()->put($key,true);Article::whereKey($article->id)->toBase()->increment('share_actions');}
  return response()->json(['count'=>Article::whereKey($article->id)->value('share_actions')]);
 }
 public function interests(Request $r){$service=app(\App\Editorial\ReaderRecommendations::class);$key=$service->key();$r->session()->put($key.'.enabled',$r->boolean('enabled'));if(!$r->boolean('enabled'))$r->session()->forget($key.'.weights');return back();}
}