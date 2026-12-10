<?php
namespace Tests\Feature;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class NewsroomPaginationTest extends TestCase{
 use RefreshDatabase;
 public function test_cursor_navigation_and_filters_keep_article_and_author_scope():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'cursor-owner@example.test','password'=>'test-password-123456']);
  $writer=User::create(['name'=>'Writer','email'=>'cursor-writer@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $site->members()->attach($writer->id,['role'=>'contributor']);
  app(CurrentSite::class)->run($site,function()use($owner,$writer){
   $category=Category::firstOrFail();
   for($i=1;$i<=45;$i++){
    $a=Article::create(['title'=>'Cursor match '.$i,'body'=>'Body','slug'=>'cursor-test-'.$i,'status'=>'draft','source_language'=>'ne','category_id'=>$category->id,'user_id'=>$i<=25?$writer->id:$owner->id]);
    $a->timestamps=false;$a->forceFill(['updated_at'=>'2026-12-01 12:00:00'])->save();
   }
   Article::create(['title'=>'Other language','body'=>'Body','slug'=>'cursor-other-language','status'=>'draft','source_language'=>'en','category_id'=>$category->id,'user_id'=>$writer->id]);
  });
  $url='http://'.$site->domain.'/newsroom?q=Cursor+match&language=ne&status=draft';
  $this->actingAs($owner);
  $first=$this->get($url)->assertOk()->viewData('articles');
  $this->assertInstanceOf(\Illuminate\Pagination\CursorPaginator::class,$first);
  $this->assertCount(20,$first);$this->assertNotNull($first->nextPageUrl());
  $second=$this->get($first->nextPageUrl())->assertOk()->viewData('articles');
  $this->assertCount(20,$second);
  $this->assertEmpty(array_intersect($first->pluck('id')->all(),$second->pluck('id')->all()));
  $back=$this->get($second->previousPageUrl())->assertOk()->viewData('articles');
  $this->assertSame($first->pluck('id')->all(),$back->pluck('id')->all());
  $third=$this->get($second->nextPageUrl())->assertOk()->viewData('articles');$this->assertCount(5,$third);
  $this->assertNull($third->nextPageUrl());
  $this->get($url.'&cursor=bad-token')->assertStatus(422);
  $legacy=$this->get($url.'&page=2')->assertOk()->viewData('articles');
  $this->assertSame($second->pluck('id')->all(),$legacy->pluck('id')->all());
  $this->actingAs($writer);
  $own=$this->get($url)->assertOk()->viewData('articles');
  $this->assertCount(20,$own);$this->assertTrue($own->getCollection()->every(fn($a)=>(int)$a->user_id===(int)$writer->id));
  $remaining=$this->get($own->nextPageUrl())->assertOk()->viewData('articles');
  $this->assertCount(5,$remaining);
  $site->members()->detach($writer->id);
  $this->get($url)->assertForbidden();
 }
 public function test_read_request_reuses_membership_query():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'cursor-role@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  $this->actingAs($owner);DB::enableQueryLog();DB::flushQueryLog();
  try{
   $this->get('http://'.$site->domain.'/newsroom')->assertOk();
   $membership=array_filter(DB::getQueryLog(),fn($entry)=>str_contains(strtolower($entry['query']),'website_members'));
   $this->assertCount(1,$membership);
  }finally{DB::disableQueryLog();DB::flushQueryLog();}
 }
}
