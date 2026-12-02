<?php
namespace App\Http\Controllers;
use App\Models\Article;
use App\Themes\Design;
class SitemapController{
 private function xml(string $body){return response('<?xml version="1.0" encoding="UTF-8"?>'.$body,200,['Content-Type'=>'application/xml; charset=UTF-8','Cache-Control'=>'public, max-age=60']);}
 private function esc(string $s):string{return htmlspecialchars($s,ENT_XML1|ENT_QUOTES,'UTF-8');}
 private function query(){return Article::visible()->where('is_demo',false);}
 public function index(){
  $pages=max(1,(int)ceil($this->query()->count()/5000));$xml='<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  for($i=1;$i<=$pages;$i++)$xml.='<sitemap><loc>'.$this->esc(route('sitemap.articles',$i)).'</loc></sitemap>';
  return $this->xml($xml.'<sitemap><loc>'.$this->esc(route('sitemap.news')).'</loc></sitemap></sitemapindex>');
 }
 public function articles(int $page){
  abort_if($page<1||$page>max(1,(int)ceil($this->query()->count()/5000)),404);
  $xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  if($page===1){foreach(['home','home.en','about','about.en','team','team.en','contact','contact.en'] as $name)$xml.='<url><loc>'.$this->esc(route($name)).'</loc></url>';foreach(\App\Models\Category::where('slug','not like','demo-%')->get() as $cat)foreach(['category','category.en'] as $name)$xml.='<url><loc>'.$this->esc(route($name,$cat->slug)).'</loc></url>';}
  foreach($this->query()->orderBy('id')->forPage($page,5000)->with(['outputs'=>fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')])->get() as $a){
   $xml.='<url><loc>'.$this->esc(route('article',$a->slug)).'</loc><lastmod>'.$a->updated_at->toAtomString().'</lastmod></url>';
   if($a->approved('translation'))$xml.='<url><loc>'.$this->esc(route('article.en',$a->slug)).'</loc><lastmod>'.$a->updated_at->toAtomString().'</lastmod></url>';
  }
  return $this->xml($xml.'</urlset>');
 }
 public function news(){
  $xml='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';$name=$this->esc(app(Design::class)->current()['name']);
  foreach($this->query()->where('published_at','>=',now()->subDays(2))->latest('published_at')->with(['outputs'=>fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')])->limit(500)->get() as $a){
   foreach([false,true] as $en){$tr=$en?$a->approved('translation'):null;if($en&&!$tr)continue;$xml.='<url><loc>'.$this->esc(route($en?'article.en':'article',$a->slug)).'</loc><news:news><news:publication><news:name>'.$name.'</news:name><news:language>'.($en?'en':'ne').'</news:language></news:publication><news:publication_date>'.$a->published_at->toAtomString().'</news:publication_date><news:title>'.$this->esc($en?$tr->payload['title']:$a->title).'</news:title></news:news></url>';}
  }
  return $this->xml($xml.'</urlset>');
 }
}