<?php
namespace App\Http\Controllers;
use App\Models\BillingOrder;
use Illuminate\Support\Facades\DB;
class PlatformBillingController {
 public function index(){
  return view('platform.orders',['orders'=>BillingOrder::with('organisation')->latest('id')->paginate(30),'totals'=>BillingOrder::where('status','paid')->where('test_mode',true)->select('currency',DB::raw('SUM(amount_minor) as total'))->groupBy('currency')->get(),'liveTotals'=>BillingOrder::where('status','paid')->where('test_mode',false)->where('purpose','<>','software_recurring')->select('currency',DB::raw('SUM(amount_minor) as total'))->groupBy('currency')->get(),'recurringInvoices'=>DB::table('software_billing_invoices')->join('billing_orders','billing_orders.id','=','software_billing_invoices.billing_order_id')->where('billing_orders.test_mode',false)->select('software_billing_invoices.*','billing_orders.reference')->latest('software_billing_invoices.id')->limit(50)->get(),'review'=>BillingOrder::where('status','review')->count()]);
 }
}
