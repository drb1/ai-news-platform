<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
final class RequireCustomer{
 public function handle(Request $r,Closure $next){
  abort_if(config('remote.mode'),404);
  $a=Auth::guard('customer')->user();
  if(!$a||!$a->active||$a->setup_hash!==null||(int)$r->session()->get('customer_id',-1)!==(int)$a->id||(int)$r->session()->get('customer_version',-1)!==$a->session_version){
   Auth::guard('customer')->logout();$r->session()->forget(['customer_id','customer_version','customer_cart','customer_order_nonce','customer_order_quote']);return redirect()->route('platform.customer.login');
  }
  return $next($r);
 }
}
