<?php
namespace Tests\Feature;

use App\Editorial\PublicAdvertisements;
use App\Models\{Advertisement,MediaAsset,Organisation,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PublicAdvertisementSelectionTest extends TestCase{
 use RefreshDatabase;

 public function test_bounded_selection_preserves_latest_visible_winner_and_tenant_scope():void{
  $this->seed();
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>Organisation::create(['name'=>'Other ads','slug'=>'other-ads'])->id,'name'=>'Other ads','domain'=>'other-ads.example.test','active'=>true]);
  $user=User::create(['name'=>'Ad editor','email'=>'public-ads@example.test','password'=>'test-password-123456']);
  $now=now()->startOfSecond();
  $this->travelTo($now);
  $create=function($site,$placement,$overrides=[])use($user,$now){
   return app(CurrentSite::class)->run($site,function()use($site,$placement,$overrides,$user,$now){
    $media=MediaAsset::firstOrCreate(['path'=>'sites/'.$site->id.'/library/ad.png'],['user_id'=>$user->id,'name'=>'Creative']);
    return Advertisement::create(array_replace(['media_asset_id'=>$media->id,'name'=>'Campaign','placement'=>$placement,'destination'=>'https://example.test','active'=>true,'starts_at'=>$now->copy()->subHour(),'ends_at'=>null],$overrides));
   });
  };
  $old=$create($site,'home_top');
  $winner=$create($site,'home_top',['starts_at'=>$now]);
  $create($site,'home_top',['active'=>false]);
  $create($site,'home_top',['starts_at'=>$now->copy()->addSecond()]);
  $create($site,'home_top',['ends_at'=>$now]);
  $bottom=$create($site,'article_bottom');
  $create($site,'category_top');
  $foreign=$create($other,'home_top');
  $service=app(PublicAdvertisements::class);
  $design=['slots'=>['home_top','article_bottom'],'category_slots'=>[],'reader_slots'=>[],'square_slots'=>[]];
  $slots=$service->enabledSlots($design);
  app(CurrentSite::class)->run($site,function()use($service,$slots,$design,$winner,$bottom,$old){
   config(['lnn.public_ad_selection'=>false]);
   $baseline=$service->select($slots)->map(fn($ad)=>$ad->id)->sortKeys()->all();
   config(['lnn.public_ad_selection'=>true]);
   $actual=$service->select($slots);
   $this->assertSame($baseline,$actual->map(fn($ad)=>$ad->id)->sortKeys()->all());
   $this->assertCount(2,$actual);
   $this->assertSame($winner->id,$actual->get('home_top')->id);
   $this->assertTrue($actual->get('home_top')->relationLoaded('media'));
   DB::enableQueryLog();DB::flushQueryLog();
   try{
    $this->assertNull($service->banner('category_top',$design));
    $this->assertCount(0,DB::getQueryLog());
    $this->assertSame($winner->id,$service->banner('home_top',$design)->id);
    $this->assertSame($bottom->id,$service->banner('article_bottom',$design)->id);
    $this->assertCount(2,DB::getQueryLog());
   }finally{DB::disableQueryLog();DB::flushQueryLog();}
   $winner->update(['active'=>false]);
   $this->assertSame($old->id,$service->select($slots)->get('home_top')->id);
  });
  app(CurrentSite::class)->run($other,function()use($service,$design,$foreign){
   $this->assertSame($foreign->id,$service->banner('home_top',$design)->id);
  });
  $this->travelBack();
 }
}
