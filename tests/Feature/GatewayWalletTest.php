<?php
namespace Tests\Feature;
use App\Billing\GatewayWallet;
use App\Models\{Organisation,Website,GlobalAiSetting};
use App\Services\GlobalAi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;
final class GatewayWalletTest extends TestCase{
 use RefreshDatabase;
 public function test_gateway_reserves_money_and_does_not_call_provider_after_cap():void{
  $this->seed();$site=Website::firstOrFail();$org=$site->organisation;$lic=$org->licence;$lic->plan->update(['features'=>['cms','ai.summary']]);$lic->update(['ai_mode'=>'gateway']);$site->update(['active'=>true]);
  GlobalAiSetting::create(['settings'=>['enabled'=>true,'openai_key'=>'fake','openai_model'=>'test','operation_prices_minor'=>['summary'=>7]]]);
  DB::table('publisher_ai_policies')->insert(['organisation_id'=>$org->id,'daily_units'=>10,'monthly_units'=>100,'monthly_budget_minor'=>10,'prepaid_required'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $wallet=app(GatewayWallet::class);$wallet->grant($org->id,20,'test-grant','Test funds');Http::preventStrayRequests();Http::fake(['api.openai.com/v1/responses'=>Http::response(['status'=>'completed','output'=>[]])]);
  $payload=['input'=>'{}','instructions'=>'Summarize','text'=>['format'=>['schema'=>['type'=>'object','properties'=>[]]]]];
  app(GlobalAi::class)->execute($site,'summary',$payload,(string)Str::uuid());$this->assertSame(13,$wallet->balance($org->id));
  try{app(GlobalAi::class)->execute($site,'summary',$payload,(string)Str::uuid());$this->fail('Spending cap bypassed');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(429,$e->getStatusCode());}
  Http::assertSentCount(1);$this->assertSame(13,$wallet->balance($org->id));
 }
}
