<?php
namespace App\Http\Controllers;
use App\Hosting\HostingPayments;
use Illuminate\Http\Request;
final class HostingPaymentController{
 public function checkout(Request $r,string $kind,int $invoice,HostingPayments $payments){
  abort_if(config('remote.mode'),404);$r->validate(['confirmed'=>'accepted']);
  try{$url=$payments->checkout($kind,$invoice,route('platform.hosting.payment.return'));return back()->with('hosting_checkout_url',$url)->with('notice','Checkout created. Send the secure link to the correct customer. Test payments never settle real statements.');}
  catch(\RuntimeException $e){return back()->withErrors(['payment'=>$e->getMessage()]);}
 }
 public function webhook(Request $r,HostingPayments $payments){$payments->webhook($r);return response()->json(['received'=>true]);}
 public function reconcile(Request $r,int $attempt,HostingPayments $payments){
  abort_if(config('remote.mode'),404);$r->validate(['session'=>'nullable|string|max:255','confirmed'=>'accepted']);
  try{$method=\Illuminate\Support\Facades\DB::table('hosting_payment_attempts')->where('id',$attempt)->value('method');$state=$method==='autopay'?app(\App\Hosting\HostingAutopay::class)->reconcile($attempt,$r->input('session')):$payments->reconcile($attempt,$r->input('session'));return back()->with('notice','Stripe reconciliation: '.$state);}
  catch(\Throwable){return back()->withErrors(['payment'=>'Reconciliation failed. Verify the exact session and current Stripe mode. No retry was made.']);}
 }
 public function returned(){return response('Checkout returned. This does not confirm payment. Contact the hosting operator for your payment status.')->header('Cache-Control','private, no-store');}
}
