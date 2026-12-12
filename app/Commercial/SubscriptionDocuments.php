<?php
namespace App\Commercial;

use App\Billing\StripeCheckout;
use App\Models\{BillingOrder,Organisation};
use Illuminate\Support\Facades\{DB,Http};

/** Reuse the immutable non-VAT invoice document ledger; no new document table. */
final class SubscriptionDocuments{
 public function packageStatement(int $customer,int $id):object{
  $order=BillingOrder::where('id',$id)->whereIn('organisation_id',app(CustomerAccess::class)->organisations($customer))->whereIn('purpose',['publisher_package','publisher_renewal'])->where('test_mode',false)->where('status','paid')->where('currency','GBP')->lockForUpdate()->first();
  abort_unless($order&&$order->paid_at&&$order->amount_minor>0&&$order->stripe_payment,404);
  $terms=$order->renewal_terms;
  $hosting=DB::table('hosting_invoices as hi')->join('hosting_contracts as hc','hc.id','=','hi.hosting_contract_id')->join('websites as w','w.id','=','hc.publisher_site_id')->where('w.organisation_id',$order->organisation_id)->where('hi.payment_reference',$order->stripe_payment)->where('hi.state','paid')->select('hi.*')->first();
  if($hosting){
   abort_if(DB::table('commercial_invoice_documents')->where('kind','shared')->where('statement_id',$hosting->id)->exists(),409,'A hosting invoice was already issued for this payment; accounting review required.');
  }
  if($order->purpose==='publisher_package')abort_unless($hosting,409);
  else abort_unless(is_array($terms)&&($terms['total']??null)===$order->amount_minor&&((int)$terms['hosting']===0&&!$hosting||$hosting&&(int)$hosting->amount_pence===(int)$terms['hosting']),409);
  return (object)['id'=>$order->id,'amount_pence'=>$order->amount_minor,'period_start'=>$terms['start']??$hosting->period_start,'period_end'=>$terms['end']??$hosting->period_end];
 }
 public function assertIndependentHosting(object $statement):void{
  if($statement->payment_reference)abort_if(BillingOrder::where('stripe_payment',$statement->payment_reference)->whereIn('purpose',['publisher_package','publisher_renewal'])->where('test_mode',false)->where('status','paid')->exists(),409,'Issue a combined subscription invoice instead.');
 }
 public function credit(int $customer,int $document,string $refundRef):int{
  abort_unless(app(StripeCheckout::class)->gatewaySettlementEnabled()&&preg_match('/^re_[A-Za-z0-9_]{1,100}$/D',$refundRef),422);
  $original=DB::table('commercial_invoice_documents')->where('id',$document)->where('customer_account_id',$customer)->where('document_sequence',0)->whereIn('kind',['ai','package'])->lockForUpdate()->first();
  abort_unless($original,404);
  $order=BillingOrder::where('id',$original->statement_id)->whereIn('organisation_id',app(CustomerAccess::class)->organisations($customer))->where('test_mode',false)->where('currency','GBP')->where('status','paid')->whereIn('purpose',$original->kind==='ai'?['gateway_credits']:['publisher_package','publisher_renewal'])->lockForUpdate()->first();
  abort_unless($order&&$order->stripe_payment&&$order->amount_minor===(int)$original->amount_pence,409);
  $refund=Http::withToken(config('billing.stripe_secret'))->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects'=>false])->get('https://api.stripe.com/v1/refunds/'.$refundRef)->throw()->json();
  abort_unless(is_array($refund)&&($refund['id']??null)===$refundRef&&($refund['payment_intent']??null)===$order->stripe_payment&&($refund['currency']??null)==='gbp'&&($refund['status']??null)==='succeeded'&&is_int($refund['amount']??null)&&$refund['amount']>0,409,'Only a verified completed refund can be credited.');
  abort_if(DB::table('commercial_invoice_documents')->where('refund_reference',$refundRef)->exists(),409,'Credit note already issued for this refund.');
  $q=DB::table('commercial_invoice_documents')->where('kind',$original->kind)->where('statement_id',$original->statement_id);
  $credited=(int)(clone $q)->where('document_sequence','>',0)->sum('amount_pence');
  abort_if($credited+$refund['amount']>(int)$original->amount_pence,409,'Refund exceeds remaining invoice balance.');
  $snapshot=array_intersect_key((array)$original,array_flip(['kind','statement_id','customer_account_id','supplier_name','supplier_address','supplier_email','customer_name','customer_address','period_start','period_end']));
  $snapshot['original_invoice_number']=StatementPdf::invoicePrefix($original).str_pad((string)$original->id,8,'0',STR_PAD_LEFT);
  $snapshot['document_sequence']=(int)(clone $q)->max('document_sequence')+1;$snapshot['refund_reference']=$refundRef;
  $snapshot['issued_on']=now('UTC')->toDateString();$snapshot['amount_pence']=$refund['amount'];$snapshot['created_at']=now();
  return DB::table('commercial_invoice_documents')->insertGetId($snapshot);
 }
}
