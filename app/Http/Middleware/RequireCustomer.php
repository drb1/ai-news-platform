<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
final class RequireCustomer{
 public function handle(Request $r,Closure $next){
  abort_if(config('remote.mode'),404);
  $a=Auth::guard('customer')->user();
  if(!$a||!\App\Commercial\CustomerSecurity::sessionValid($r,$a)){
   Auth::guard('customer')->logout();$r->session()->forget(['customer_id','customer_version','customer_cart','customer_order_nonce','customer_order_quote','customer_mfa','customer_enrollment','customer_promotion','customer_promotion_quote','customer_agreement_quote']);return redirect()->route('platform.customer.login');
  }
  if(!\App\Commercial\CustomerSecurity::mfaValid($r,$a)&&!$r->routeIs('platform.customer.logout'))return redirect()->route('platform.customer.mfa');
  return $next($r);
 }
}
