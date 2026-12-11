<?php
namespace Tests\Feature;
use App\Billing\{GatewayPaymentAdjustments,GatewayWallet};
use App\Models\Organisation;
use App\Commercial\StatementPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class GatewayPaymentAdjustmentsTest extends TestCase{
 use RefreshDatabase;
 private function item(string $id,int $amount,string $status):array{return compact('id','amount','status')+['currency'=>'gbp'];}
 public function test_partial_refund_and_dispute_reserve_are_capped():void{
  $r=[$this->item('re_1',400,'succeeded'),$this->item('re_2',100,'failed')];
  $this->assertSame(400,GatewayPaymentAdjustments::target(1000,$r,[]));
  $this->assertSame(1000,GatewayPaymentAdjustments::target(1000,$r,[$this->item('du_1',1000,'needs_response')]));
  $this->assertSame(400,GatewayPaymentAdjustments::target(1000,$r,[$this->item('du_1',1000,'won')]));
  $this->assertSame(1000,GatewayPaymentAdjustments::target(1000,$r,[$this->item('du_1',1000,'lost')]));
 }
 public function test_wallet_adjustment_is_idempotent_and_can_go_negative():void{
  $org=Organisation::create(['name'=>'Refund buyer','slug'=>'refund-buyer']);
  $wallet=app(GatewayWallet::class);
  DB::transaction(function()use($org,$wallet){
   Organisation::lockForUpdate()->findOrFail($org->id);
   $wallet->creditPayment($org->id,1000,'pi_example');
   $wallet->debit($org->id,800,'usage-example');
   $wallet->adjustPayment($org->id,'pi_example',1000,1000);
   $wallet->adjustPayment($org->id,'pi_example',1000,1000);
   $this->assertSame(-800,$wallet->balance($org->id));
   $this->assertSame(3,DB::table('gateway_credit_entries')->where('organisation_id',$org->id)->count());
   $wallet->adjustPayment($org->id,'pi_example',1000,200);
   $this->assertSame(0,$wallet->balance($org->id));
  });
 }
 public function test_existing_invoice_numbers_stay_unchanged():void{
  $this->assertSame('HOST-',StatementPdf::invoicePrefix((object)['kind'=>'shared']));
  $this->assertSame('HOST-',StatementPdf::invoicePrefix((object)['kind'=>'vps']));
  $this->assertSame('AI-',StatementPdf::invoicePrefix((object)['kind'=>'ai']));
 }
}
