<?php
namespace Tests\Feature;
use App\Models\{Website,Organisation,Category,MediaAsset,Article,User,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Editorial\MediaObjects;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
final class TenantBoundaryTest extends TestCase{
 use RefreshDatabase;
 public function test_storage_namespace_is_enforced_for_local_and_remote_paths():void{
  $this->seed();Storage::fake('local');Storage::fake('news_objects');$a=Website::firstOrFail();
  $org=Organisation::create(['name'=>'Other','slug'=>'other-boundary']);
  $b=Website::create(['organisation_id'=>$org->id,'name'=>'Other','domain'=>'other-boundary.example.test','active'=>true]);
  $local='sites/'.$b->id.'/library/private.png';$remote='sites/'.$b->id.'/objects/library/private.png';
  Storage::disk('local')->put($local,'private');Storage::disk('news_objects')->put($remote,'private');
  app(CurrentSite::class)->run($a,function()use($a,$b,$local,$remote){
   $own='sites/'.$a->id.'/library/own.png';MediaObjects::put($own,'own');$this->assertTrue(MediaObjects::exists($own));
   foreach([$local,$remote,'sites/'.$a->id.'/../'.$b->id.'/library/private.png','outside.png'] as $path){
    $this->assertFalse(MediaObjects::exists($path));
    foreach([fn()=>MediaObjects::put($path,'changed'),fn()=>MediaObjects::delete($path),fn()=>MediaObjects::withFile($path,fn($p)=>file_get_contents($p))] as $operation){
     try{$operation();$this->fail('Foreign media operation permitted');}catch(HttpException $e){$this->assertSame(404,$e->getStatusCode());}
    }
   }
  });
  $this->assertSame('private',Storage::disk('local')->get($local));$this->assertSame('private',Storage::disk('news_objects')->get($remote));
 }
 public function test_design_and_menu_cache_are_scoped_even_when_switching_context_in_one_request():void{
  $this->seed();$a=Website::firstOrFail();$b=Website::create(['organisation_id'=>$a->organisation_id,'name'=>'Other','domain'=>'other-cache.example.test','active'=>true]);
  $ctx=app(CurrentSite::class);$design=app(Design::class);
  $ctx->run($a,function()use($design){WebsiteDesign::create(['draft'=>['name'=>'Alpha'],'published'=>['name'=>'Alpha'],'revision'=>1]);});
  $ctx->run($b,function()use($design){WebsiteDesign::create(['draft'=>['name'=>'Beta'],'published'=>['name'=>'Beta'],'revision'=>1]);Category::create(['slug'=>'only-beta','name_ne'=>'Beta','name_en'=>'Beta']);});
  $ctx->run($a,function()use($design,$ctx,$b){
   $this->assertSame('Alpha',$design->current()['name']);$this->assertFalse($design->menu($design->current())->contains('slug','only-beta'));
   $ctx->run($b,function()use($design){$this->assertSame('Beta',$design->current()['name']);$this->assertTrue($design->menu($design->current())->contains('slug','only-beta'));});
   $this->assertSame('Alpha',$design->current()['name']);
  });
 }
}
