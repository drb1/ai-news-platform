<?php
namespace Tests\Feature;

use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicArticleOptimisationTest extends TestCase{
 use RefreshDatabase;
 public function test_source_hash_memoization_tracks_unsaved_source_changes():void{
  $a=new Article(['title'=>'First','body'=>'Text','body_format'=>'plain','source_language'=>'ne']);
  $expected=fn(array $parts)=>hash('sha256',json_encode($parts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
  $this->assertSame($expected(['First','Text']),$a->sourceHash());
  $this->assertSame($a->sourceHash(),$a->sourceHash());
  $a->title='Second';$this->assertSame($expected(['Second','Text']),$a->sourceHash());
  $a->body='Edited';$a->body_format='html';
  $this->assertSame($expected(['Second','Edited','html']),$a->sourceHash());
  $a->source_language='en';$this->assertSame($expected(['Second','Edited','html','source:en']),$a->sourceHash());
 }
 public function test_public_article_preserves_approved_editions_related_cards_and_category_pages():void{
  $this->seed();$site=Website::firstOrFail();
  $author=User::create(['name'=>'Optimisation author','email'=>'public-opt@example.test','password'=>'testing-password-123']);
  [$article,$category]=app(CurrentSite::class)->run($site,function()use($author){
   $category=Category::firstOrFail();
   $data=['category_id'=>$category->id,'user_id'=>$author->id,'body'=>'Original article body','status'=>'published','source_language'=>'ne','published_at'=>now()->subMinute()];
   $a=Article::create($data+['slug'=>'public-opt-original','title'=>'Original marker']);
   $a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'Approved English marker','body'=>'English body'],'approved_at'=>now()]);
   $a->outputs()->create(['kind'=>'summary','source_hash'=>$a->sourceHash(),'payload'=>['points'=>['Unapproved secret marker']]]);
   for($i=1;$i<=25;$i++)Article::create(array_replace($data,['published_at'=>now()->subMinutes($i+2),'slug'=>'public-opt-related-'.$i,'title'=>'Related marker '.$i]));
   return [$a,$category];
  });
  $root='http://'.$site->domain;
  $this->get($root.'/news/'.$article->slug)->assertOk()->assertSee('id="reader-page-loading"',false)->assertSee('समाचार खुल्दैछ…')->assertSee('Original marker')->assertSee('Related marker')->assertSee('Optimisation author')->assertDontSee('Unapproved secret marker');
  $this->get($root.'/en/news/'.$article->slug)->assertOk()->assertSee('Loading article…')->assertSee('Approved English marker')->assertDontSee('Unapproved secret marker');
  $this->assertDatabaseHas('articles',['id'=>$article->id,'views'=>2]);
  $this->get($root.'/category/'.$category->slug)->assertOk()->assertViewHas('articles',fn($p)=>$p instanceof \Illuminate\Pagination\LengthAwarePaginator&&$p->count()===24&&$p->lastPage()>=2&&$p->getCollection()->every(fn($a)=>$a->relationLoaded('category')&&(int)$a->category->id===(int)$category->id));
  $this->get($root.'/category/'.$category->slug.'?page=2')->assertOk()->assertViewHas('articles',fn($p)=>$p->currentPage()===2&&$p->count()>0);
  app(CurrentSite::class)->run($site,fn()=>Article::whereKey($article->id)->toBase()->update(['status'=>'draft']));
  $this->get($root.'/news/'.$article->slug)->assertNotFound();
  $this->get($root.'/en/news/'.$article->slug)->assertNotFound();
 }
}
