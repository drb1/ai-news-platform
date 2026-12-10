<?php
namespace Tests\Feature;

use App\Editorial\{AdImageDelivery,AdOptimisation};
use App\Models\{Advertisement,MediaAsset,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AdImageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_prepared_ad_is_smaller_and_keeps_live_tenant_and_visibility_checks():void
    {
                foreach([['convert','-version'],['gifsicle','--version'],['gif2webp','-version'],['prlimit','--version']] as $args){
            try{$available=(new Process($args))->run()===0;}catch(\Throwable){$available=false;}
            if(!$available)$this->markTestSkipped('Required offline image encoder is not installed: '.$args[0]);
        }
        $this->seed();
        Storage::fake('local');
        $site=Website::firstOrFail();
        $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Another publisher','domain'=>'another-ad.example.test','active'=>true]);
        $ad=app(CurrentSite::class)->run($site,function()use($site){
            $owner=User::create(['name'=>'Ad owner','email'=>'ad-delivery@example.test','password'=>'test-password-12345']);
            $path='sites/'.$site->id.'/library/banner.gif';
            $disk=Storage::disk('local');$disk->makeDirectory(dirname($path));
            $source=$disk->path($path);
            (new Process(['convert','-size','800x100','xc:red','-size','800x100','xc:blue','-set','delay','25','-loop','0',$source]))->mustRun();
            $asset=MediaAsset::create(['user_id'=>$owner->id,'path'=>$path,'name'=>'Animated banner','alt_text'=>'Sponsor']);
            $hash=hash_file('sha256',$source);
            $this->assertSame([800,100],AdImageDelivery::dimensions($path));
            $this->assertSame('Pending',AdOptimisation::status($asset)['status']);
            $this->assertSame('prepared',AdOptimisation::process($asset));
            $this->assertSame('Optimised',AdOptimisation::status($asset)['status']);
            $this->assertSame(filesize($source),AdOptimisation::status($asset)['original_bytes']);
            $this->assertSame('skipped',AdOptimisation::process($asset));
            $this->assertSame('existing',AdOptimisation::retry($asset));
            $this->assertSame('existing',AdImageDelivery::prepare($asset));
            $this->assertSame($hash,hash_file('sha256',$source));
            $variant=AdImageDelivery::variant($asset,'720');
            $this->assertNotNull($variant);
            $this->assertLessThan(filesize($source),filesize($variant));
            $this->assertSame([720,90],array_slice(getimagesize($variant),0,2));
            $this->assertNull(AdImageDelivery::variant($asset,'../720'));
            $this->assertNull(AdImageDelivery::variant($asset,['720']));
            $this->assertSame([800,100],AdImageDelivery::presentation($asset)['dimensions']);
            return Advertisement::create(['media_asset_id'=>$asset->id,'name'=>'Sponsor','placement'=>'home_top','destination'=>'https://example.test','starts_at'=>now()->subMinute(),'ends_at'=>now()->addHour(),'active'=>true]);
        });
        $path='/advertisements/'.$ad->id.'/image?w=720';
        $this->get('http://'.$site->domain.$path)->assertOk()->assertHeader('Content-Type','image/webp');
        $this->get('http://'.$site->domain.'/advertisements/'.$ad->id.'/image?w=999')->assertNotFound();
        $this->get('http://'.$other->domain.$path)->assertNotFound();
        app(CurrentSite::class)->run($site,fn()=>$ad->update(['active'=>false]));
        $this->get('http://'.$site->domain.$path)->assertNotFound();
    }

    public function test_missing_creatives_back_off_and_can_be_requeued_without_encoding_on_upload():void
    {
        $this->seed();
        Storage::fake('local');
        $site=Website::firstOrFail();
        $asset=app(CurrentSite::class)->run($site,function()use($site){
            $owner=User::create(['name'=>'Retry owner','email'=>'ad-retry@example.test','password'=>'test-password-12345']);
            $asset=MediaAsset::create(['user_id'=>$owner->id,'path'=>'sites/'.$site->id.'/library/missing.gif','name'=>'Missing creative']);
            Advertisement::create(['media_asset_id'=>$asset->id,'name'=>'Paused campaign','placement'=>'home_top','destination'=>'https://example.test','starts_at'=>now()->addDay(),'active'=>false]);
            return $asset;
        });
        $this->assertSame(['processed'=>1,'failed'=>1],app(AdOptimisation::class)->run());
        app(CurrentSite::class)->run($site,function()use($asset){
            $this->assertSame('Retry waiting',AdOptimisation::status($asset)['status']);
            $this->assertSame('skipped',AdOptimisation::process($asset));
            $this->assertSame('queued',AdOptimisation::retry($asset));
            $this->assertSame('Pending',AdOptimisation::status($asset)['status']);
        });
        $this->assertSame(['processed'=>1,'failed'=>1],app(AdOptimisation::class)->run());
        $this->assertSame(['processed'=>0,'failed'=>0],app(AdOptimisation::class)->run());
        $this->travel(6)->minutes();
        $this->assertSame(['processed'=>1,'failed'=>1],app(AdOptimisation::class)->run());
        $this->travelBack();
    }
}
