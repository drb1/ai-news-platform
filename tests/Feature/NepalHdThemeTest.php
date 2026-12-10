<?php
namespace Tests\Feature;

use App\Models\{Article,Category,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\{Design,NepalHd};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NepalHdThemeTest extends TestCase{
 use RefreshDatabase;
 public function test_custom_theme_preserves_publisher_and_edition_boundaries():void{
  $this->seed();
  config(['lnn.deployment_role'=>'production','lnn.homepage_microcache'=>true,'lnn.public_feed_cache_store'=>'redis','cache.stores.redis'=>['driver'=>'array','serialize'=>false]]);
  app('cache')->forgetDriver('redis');
  $original=Website::firstOrFail();
  $site=Website::create(['organisation_id'=>$original->organisation_id,'name'=>'Nepal HD test','domain'=>'nepal-hd.example.test','active'=>true]);
  $user=User::create(['name'=>'Theme editor','email'=>'nnh-theme@example.test','password'=>'test-password-123']);
  foreach([$original,$site] as $publisher){
   app(CurrentSite::class)->run($publisher,function()use($publisher,$site,$user){
    $category=Category::create(['slug'=>'koshi','name_ne'=>'कोशी प्रदेश','name_en'=>'Koshi']);
    $other=Category::create(['slug'=>'province-bagmati','name_ne'=>'बागमती प्रदेश','name_en'=>'Bagmati']);
    foreach([['ne',$category,'Koshi'],['en',$category,'English'],['ne',$other,'Bagmati']] as [$lang,$cat,$suffix]){
     $title=($publisher->id===$site->id?'NepalHD':'Original').$suffix;
     Article::create(['category_id'=>$cat->id,'user_id'=>$user->id,'slug'=>strtolower($title),'title'=>$title,'body'=>'Published content','source_language'=>$lang,'status'=>'published','published_at'=>now()->subMinute()]);
    }
    if($publisher->id===$site->id){
     $settings=array_replace(app(Design::class)->defaults(),['template'=>'nepal-hd','province_categories'=>['koshi'=>$category->id]]);
     WebsiteDesign::create(['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
    }
   });
  }
  $url='http://'.$site->domain;
  $this->get($url.'/')->assertOk()->assertSee('theme-nepal-hd')->assertSee('NepalHDKoshi')->assertDontSee('OriginalKoshi')->assertDontSee('NepalHDEnglish');
  $this->get($url.'/')->assertOk()->assertSee('nnh-province-layout')->assertDontSee('OriginalKoshi');
  $this->get($url.'/en')->assertOk()->assertSee('NepalHDEnglish')->assertDontSee('NepalHDKoshi');
  $this->get($url.'/?province=koshi')->assertOk()->assertSee('NepalHDKoshi');
  app(CurrentSite::class)->run($site,function(){
   request()->query->set('province','koshi');
   $feeds=app(NepalHd::class)->feeds(app(Design::class)->current(),false);
   $this->assertSame(['NepalHDKoshi'],$feeds['regionStories']->pluck('title')->all());
   $this->assertSame('province-bagmati',$feeds['provinces']['bagmati']->slug);
   $shared=app(\App\Themes\ProvinceNews::class)->feed(app(Design::class)->current(),false);
   $this->assertSame('province-bagmati',$shared['provinces']['bagmati']->slug);
  });
  $this->get('http://'.$original->domain.'/')->assertOk()->assertDontSee('theme-nepal-hd')->assertSee('OriginalKoshi')->assertDontSee('NepalHDKoshi');
  $this->get($url.'/news/nepalhdkoshi')->assertOk()->assertSee('nnh-article-layout');
 }
}
