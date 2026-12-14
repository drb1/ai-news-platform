<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Billing\Entitlements;
use App\Editorial\Access;
use App\Models\Article;

class RequireEditor {
 public function handle(Request $request,Closure $next){
  $access=app(Access::class);
  abort_unless($request->user()&&$access->member()&&$access->permitsCustomRoute($request->route()?->getName()),403);
  app(Entitlements::class)->require('cms');
  if($access->custom()&&!$request->routeIs('editorial.sponsorship.article.save')&&($article=$request->route('article'))!==null){
   if(!$article instanceof Article)$article=Article::findOrFail($article);
   $access->article($article);
  }
  return $next($request);
 }
}
