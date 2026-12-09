<?php
namespace App\Editorial;
use App\Models\Article;
use App\Tenancy\CurrentSite;
final class ReaderRecommendations{
 public function key():string{return 'reader.interests.'.app(CurrentSite::class)->id();}
 public function enabled():bool{return (bool)session($this->key().'.enabled',false);}
 private function tokens(string $s):array{return array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u',mb_strtolower($s))?:[],fn($w)=>mb_strlen($w)>2)));}
 public function choose(Article $article,bool $english){
  $weights=$this->enabled()?session($this->key().'.weights',[]):[];$terms=$this->tokens($article->editionTitle($english));
  $candidates=Article::visible()->newsOnly()->forEdition($english)->whereKeyNot($article->id)->when(!$this->enabled(),fn($q)=>$q->orderByRaw('CASE WHEN category_id = ? THEN 0 ELSE 1 END',[$article->category_id]))->latest('published_at')->limit(60)->get();
  $semantic=app(\App\Services\SemanticNews::class);$v=$semantic->vector($article);$scores=$v?$semantic->rank($v,$english,$article->id):[];if($scores){$extra=Article::visible()->newsOnly()->forEdition($english)->whereIn('id',array_slice(array_keys($scores),0,30))->get();$candidates=$candidates->merge($extra)->unique('id');}
  $result=$candidates->sortByDesc(function($a)use($article,$terms,$weights,$scores,$english){$t=$this->tokens($a->editionTitle($english));$similar=count(array_intersect($terms,$t))/max(1,count(array_unique(array_merge($terms,$t))));return 10*max(0,$scores[$a->id]??0)+($a->category_id===$article->category_id?3:0)+3*$similar+min(8,(float)($weights[$a->category_id]??0))+max(0,2-$a->published_at->diffInDays(now())/7);})->take(3)->values();
  // Only the three displayed cards need authors and categories. Ranking still
  // uses the same live candidates, translations, semantic scores and weights.
  $result->load(['category','user']);
  if($this->enabled()&&request()->isMethod('GET')){foreach($weights as $id=>$w)$weights[$id]=round($w*.95,2);$weights[$article->category_id]=min(8,($weights[$article->category_id]??0)+1);arsort($weights);session([$this->key().'.weights'=>array_slice($weights,0,12,true)]);}return $result;
 }
}