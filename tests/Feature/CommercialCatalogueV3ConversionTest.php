<?php
namespace Tests\Feature;

use App\Commercial\{FoundingLicenceConversion,LaunchCatalogue};
use App\Models\{Licence,Organisation,Plan,PlanPrice,Website};
use Database\Seeders\CommercialCatalogueV2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialCatalogueV3ConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_three_publishers_convert_without_modifying_hosting_or_wallet_and_cleanup_keeps_history():void
    {
        config(['remote.mode'=>false]);
        $old=Plan::create(['code'=>'old-founding','name'=>'Old founding','features'=>['cms','ai.translation'],'website_limit'=>1,'editor_limit'=>10,'active'=>true]);
        $unused=Plan::create(['code'=>'old-unused','name'=>'Unused','features'=>['cms'],'website_limit'=>1,'editor_limit'=>3,'active'=>true]);
        PlanPrice::create(['plan_id'=>$unused->id,'currency'=>'GBP','period'=>'monthly','amount_minor'=>999]);
        $domains=[];$licences=[];
        foreach(['platform','byok','gateway'] as $i=>$mode){
            $org=Organisation::create(['name'=>'Publisher '.$i,'slug'=>'publisher-'.$i]);
            $domain='publisher-'.$i.'.example.test';$domains[]=$domain;
            $site=Website::create(['organisation_id'=>$org->id,'name'=>$org->name,'domain'=>$domain,'active'=>true]);
            $licences[]=Licence::create(['organisation_id'=>$org->id,'plan_id'=>$old->id,'kind'=>$mode==='platform'?'complimentary':'subscription','status'=>'active','starts_at'=>now()->subDay(),'ends_at'=>$mode==='platform'?null:now()->addMonth(),'ai_mode'=>$mode]);
            if($mode==='gateway')app(\App\Billing\GatewayWallet::class)->grant($org->id,1000,'founder-fixture','Fixture');
        }
        // A historical website offer retains its old plan ID.
        Website::where('domain',$domains[0])->firstOrFail()->update(['publisher_profile'=>['onboarding_offer'=>['plan_id'=>$old->id]]]);
        app(CommercialCatalogueV2Seeder::class)->run(true);
        $service=app(FoundingLicenceConversion::class);
        try{$service->convert([$domains[0]]);$this->fail('Partial conversion accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('three',$e->getMessage());}
        $this->assertSame('complimentary',$licences[0]->fresh()->kind);
        $this->assertCount(3,$service->convert($domains));
        $target=Plan::where('code',LaunchCatalogue::PREFIX.'software-professional')->firstOrFail();
        foreach($licences as $lic){
            $fresh=$lic->fresh();
            $this->assertSame($target->id,$fresh->plan_id);
            $this->assertSame('lifetime',$fresh->kind);
            $this->assertNull($fresh->ends_at);
            $this->assertSame($lic->ai_mode,$fresh->ai_mode);
            $this->assertTrue($fresh->isActive());
        }
        $this->assertTrue($licences[0]->fresh()->allowsPlatformAi());
        $this->assertFalse($licences[1]->fresh()->allowsPlatformAi());
        $this->assertSame(1000,app(\App\Billing\GatewayWallet::class)->balance($licences[2]->organisation_id));
        $this->assertDatabaseCount('gateway_credit_entries',1);
        $this->assertCount(3,$service->convert($domains));
        $service->cleanup(true);
        $this->assertNull(Plan::find($unused->id));
        $this->assertFalse($old->fresh()->active);
        $this->assertDatabaseMissing('plan_prices',['plan_id'=>$unused->id]);
        $this->assertSame(3,Website::where('active',true)->count());
        $this->assertFalse((new Licence(['kind'=>'lifetime','ai_mode'=>'platform']))->allowsPlatformAi());
    }
}
