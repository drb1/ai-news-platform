<?php
namespace App\Editorial;
use App\Models\Article;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Auth;
final class Access {
 public function role():?string{
  if(!Auth::id())return null;
  return app(CurrentSite::class)->get()->members()->where('users.id',Auth::id())->first()?->pivot->role;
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
