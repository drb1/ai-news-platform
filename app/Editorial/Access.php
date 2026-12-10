<?php
namespace App\Editorial;
use App\Models\Article;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Auth;
final class Access {
 public function role():?string{
  $id=Auth::id();if(!$id)return null;
  $site=app(CurrentSite::class)->get();
  $request=request();$key='editorial.role.'.$site->id.'.'.$id;
  // Reuse only within a read request, never across requests or mutation operations.
  $read=$request->isMethod('GET')||$request->isMethod('HEAD');
  if($read&&$request->attributes->has($key))return $request->attributes->get($key);
  $role=$site->members()->where('users.id',$id)->value('website_members.role');
  if($read)$request->attributes->set($key,$role);
  return $role;
 }
 public function publisher():bool{return in_array($this->role(),['owner','editor'],true);}
 public function requirePublisher():void{abort_unless($this->publisher(),403);}
 public function requireOwner():void{abort_unless($this->role()==='owner',403);}
 public function article(Article $article):void{abort_unless((int)$article->website_id===app(CurrentSite::class)->id(),404);abort_unless($this->publisher()||($this->role()==='contributor'&&(int)$article->user_id===(int)Auth::id()),404);}
 public function editable(Article $article):void{
  $this->article($article);
  abort_unless($this->publisher()||in_array($article->status,['draft','review'],true),403);
 }
}
