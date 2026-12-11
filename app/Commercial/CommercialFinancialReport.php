<?php
namespace App\Commercial;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Cash receipts report, not accrual accounting. AI top-ups remain separately identified. */
final class CommercialFinancialReport{
 public function monthly(string $month,?int $directCosts):array{
  $start=CarbonImmutable::createFromFormat('!Y-m',$month,'UTC')->startOfMonth();$end=$start->addMonth();
  $paid=DB::table('billing_orders')->where('test_mode',false)->where('status','paid')->where('currency','GBP')->where('paid_at','>=',$start)->where('paid_at','<',$end);
  $packages=(int)(clone $paid)->whereIn('purpose',['publisher_package','publisher_renewal'])->sum('amount_minor');
  $topups=(int)(clone $paid)->where('purpose','gateway_credits')->sum('amount_minor');
  $hosting=DB::table('hosting_invoices as hi')->where('hi.state','paid')->where('hi.paid_at','>=',$start)->where('hi.paid_at','<',$end)
   ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('billing_orders as bo')->whereColumn('bo.stripe_payment','hi.payment_reference')->where('bo.test_mode',false)->where('bo.status','paid')->whereIn('bo.purpose',['publisher_package','publisher_renewal']));
  $shared=(int)$hosting->sum('hi.amount_pence');
  $vps=(int)DB::table('hosting_vps_invoices')->where('state','paid')->where('paid_at','>=',$start)->where('paid_at','<',$end)->sum('amount_pence');
  $credits=DB::table('commercial_invoice_documents')->where('document_sequence','>',0)->where('issued_on','>=',$start->toDateString())->where('issued_on','<',$end->toDateString());
  $issuedCredits=(int)(clone $credits)->where('kind','package')->sum('amount_pence');
  $aiCredits=(int)(clone $credits)->where('kind','ai')->sum('amount_pence');
  $serviceReceipts=$packages+$shared+$vps;
  // Only operator-supplied direct costs; no invented infrastructure/API costs.
  return ['month'=>$month,'packages'=>$packages,'shared'=>$shared,'vps'=>$vps,'ai_topups'=>$topups,'gross_cash_receipts'=>$serviceReceipts+$topups,'service_receipts'=>$serviceReceipts,'issued_service_credits'=>$issuedCredits,'issued_ai_credits'=>$aiCredits,'direct_costs'=>$directCosts,'indicative_contribution'=>$directCosts===null?null:$serviceReceipts-$issuedCredits-$directCosts];
 }
}
