<?php
namespace Tests\Feature;

use App\Editorial\ArticleBlocks;
use App\Models\{Advertisement,Article,Category,MediaAsset,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ArticleInlineAdvertisementTest extends TestCase{
 use RefreshDatabase;

 private function publisher():array{
  $this->seed();
  $site=Website::firstOrFail();
  $owner=User::create(['name'=>'Photo editor','email'=>'photo-inline-ads@example.test','password'=>'testing-password-123']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function(){
   $settings=app(Design::class)->defaults();
   $settings['reader_slots']=['article_inline_1','article_inline_2'];
   WebsiteDesign::updateOrCreate([],['draft'=>$settings,'published'=>$settings,'revision'=>1,'published_at'=>now()]);
  });
  return [$site,$owner,'http://'.$site->domain];
 }

 private function asset(User $owner,string $name,string $extension='jpg'):MediaAsset{
  return MediaAsset::create(['user_id'=>$owner->id,'name'=>$name,'path'=>'sites/'.app(CurrentSite::class)->id().'/library/'.$name.'.'.$extension]);
 }
 private function campaign(MediaAsset $asset,string $slot,bool $active=true):Advertisement{
  return Advertisement::create(['media_asset_id'=>$asset->id,'name'=>'Photo story advertiser '.$slot,'placement'=>$slot,'destination'=>'https://example.test','active'=>$active,'starts_at'=>now()->subMinute()]);
 }
 private function gallery(User $owner,array $photos,string $slug='inline-photo-story',string $body='Photo story introduction'):Article{
  $media=[];
  foreach($photos as $i=>$asset)$media[]=['asset_id'=>$asset->id,'after'=>1,'caption'=>'Photo caption '.($i+1),'caption_en'=>'English photo caption '.($i+1)];
  return Article::create(['category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'source_language'=>'ne','slug'=>$slug,'title'=>'Photo story','body'=>$body,'body_format'=>'plain','inline_media'=>$media,'status'=>'published','published_at'=>now()->subMinute()]);
 }

 public function test_image_and_video_campaigns_appear_between_consecutive_photos_in_both_editions():void{
  [$site,$owner,$url]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($owner){
   $photos=[$this->asset($owner,'photo-one'),$this->asset($owner,'photo-two'),$this->asset($owner,'photo-three')];
   $article=$this->gallery($owner,$photos);
   $article->outputs()->create(['kind'=>'translation','source_hash'=>$article->sourceHash(),'payload'=>['title'=>'English gallery story','body'=>'English introduction','language'=>'en'],'approved_at'=>now()]);
   $this->campaign($this->asset($owner,'sponsor-gif','gif'),'article_inline_1');
   $this->campaign($this->asset($owner,'sponsor-video','mp4'),'article_inline_2');
  });
  foreach([[false,'Photo caption '],[true,'English photo caption ']] as [$english,$caption]){
   $response=$this->get($url.($english?'/en':'').'/news/inline-photo-story')->assertOk();
   $response->assertSeeInOrder([$caption.'1','data-ad-slot="article_inline_1"',$caption.'2','data-ad-slot="article_inline_2"',$caption.'3'],false);
   $this->assertSame(1,substr_count($response->getContent(),'data-ad-slot="article_inline_1"'));
   $this->assertSame(1,substr_count($response->getContent(),'data-ad-slot="article_inline_2"'));
   $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());
   $xpath=new \DOMXPath($dom);
   $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="article_inline_1"]//img')->length);
   $this->assertSame(1,$xpath->query('//aside[@data-ad-slot="article_inline_2"]//video')->length);
  }
 }

 public function test_only_running_inline_placement_uses_photo_gap_and_unpublished_slots_stay_hidden():void{
  [$site,$owner,$url]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($owner){
   $this->gallery($owner,[$this->asset($owner,'first-photo'),$this->asset($owner,'second-photo')]);
   $this->campaign($this->asset($owner,'paused-banner'),'article_inline_1',false);
   $this->campaign($this->asset($owner,'live-banner'),'article_inline_2');
  });
  $this->get($url.'/news/inline-photo-story')->assertOk()
   ->assertSeeInOrder(['Photo caption 1','data-ad-slot="article_inline_2"','Photo caption 2'],false)
   ->assertDontSee('data-ad-slot="article_inline_1"',false);
  app(CurrentSite::class)->run($site,function(){
   $row=WebsiteDesign::firstOrFail();$settings=$row->published;$settings['reader_slots']=['article_inline_1'];$row->update(['published'=>$settings]);
  });
  $this->get($url.'/news/inline-photo-story')->assertOk()
   ->assertSeeInOrder(['Photo caption 1','Photo caption 2'],false)
   ->assertDontSee('data-ad-slot="article_inline_1"',false)->assertDontSee('data-ad-slot="article_inline_2"',false);
 }

 public function test_photo_only_content_ignores_missing_and_foreign_media_and_never_adds_extra_or_trailing_slots():void{
  [$site,$owner]=$this->publisher();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other photo publisher','domain'=>'other-inline-photos.example.test','active'=>true]);
  $foreign=app(CurrentSite::class)->run($other,fn()=>$this->asset($owner,'foreign-photo'));
  app(CurrentSite::class)->run($site,function()use($owner,$foreign){
   $local=[$this->asset($owner,'local-one'),$this->asset($owner,'local-two'),$this->asset($owner,'local-three')];
   $article=new Article(['source_language'=>'ne','body_format'=>'plain','inline_media'=>[
    ['asset_id'=>$local[0]->id,'after'=>0,'caption'=>'First'],
    ['asset_id'=>$foreign->id,'after'=>0,'caption'=>'Foreign'],
    ['asset_id'=>99999999,'after'=>0,'caption'=>'Missing'],
    ['asset_id'=>$local[1]->id,'after'=>0,'caption'=>'Second'],
    ['asset_id'=>$local[2]->id,'after'=>0,'caption'=>'Third'],
   ]]);
   $blocks=app(ArticleBlocks::class)->build($article,'',false);
   $this->assertSame(['image','ad','image','ad','image'],array_column($blocks,'type'));
   $this->assertSame(['First','Second','Third'],array_column(array_values(array_filter($blocks,fn($b)=>$b['type']==='image')),'caption'));
   $this->assertSame(['article_inline_1','article_inline_2'],array_column(array_values(array_filter($blocks,fn($b)=>$b['type']==='ad')),'slot'));
   $single=new Article(['source_language'=>'ne','body_format'=>'plain','inline_media'=>[['asset_id'=>$local[0]->id,'after'=>0]]]);
   $this->assertSame(['image'],array_column(app(ArticleBlocks::class)->build($single,'',false),'type'));
   $pair=new Article(['source_language'=>'ne','body_format'=>'plain','inline_media'=>[
    ['asset_id'=>$local[0]->id,'after'=>0],['asset_id'=>$local[1]->id,'after'=>0],
   ]]);
   $this->assertSame(['image','ad','image'],array_column(app(ArticleBlocks::class)->build($pair,'',false),'type'));
   $local[]=$this->asset($owner,'local-four');
   $local[]=$this->asset($owner,'local-five');
   $many=new Article(['source_language'=>'ne','body_format'=>'plain','inline_media'=>array_map(fn($asset)=>['asset_id'=>$asset->id,'after'=>0],$local)]);
   $manyBlocks=app(ArticleBlocks::class)->build($many,'',false);
   $this->assertSame(2,count(array_filter($manyBlocks,fn($block)=>$block['type']==='ad')));
   $this->assertSame(array_map(fn($asset)=>$asset->id,$local),array_map(fn($block)=>$block['asset']->id,array_values(array_filter($manyBlocks,fn($block)=>$block['type']==='image'))));
   $this->assertSame('image',$manyBlocks[0]['type']);
   $this->assertSame('image',$manyBlocks[count($manyBlocks)-1]['type']);

  });
 }

 public function test_text_only_positions_are_preserved_and_separated_photos_keep_editorial_order():void{
  [$site,$owner]=$this->publisher();
  app(CurrentSite::class)->run($site,function()use($owner){
   $builder=app(ArticleBlocks::class);
   $article=new Article(['source_language'=>'ne','body_format'=>'plain']);
   $blocks=$builder->build($article,"One\n\nTwo\n\nThree\n\nFour",false);
   $this->assertSame(['text','ad','text','ad','text','text'],array_column($blocks,'type'));
   $photos=[$this->asset($owner,'mixed-one'),$this->asset($owner,'mixed-two'),$this->asset($owner,'mixed-three')];
   $article->inline_media=array_map(fn($i)=>['asset_id'=>$photos[$i]->id,'after'=>$i+1,'caption'=>'Image '.($i+1)],[0,1,2]);
   $blocks=$builder->build($article,"One\n\nTwo\n\nThree",false);
   $this->assertSame(['text','image','ad','text','image','ad','text','image'],array_column($blocks,'type'));
   $this->assertSame(['Image 1','Image 2','Image 3'],array_column(array_values(array_filter($blocks,fn($b)=>$b['type']==='image')),'caption'));
  });
 }
}
