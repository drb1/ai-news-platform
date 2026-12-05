<?php
namespace App\Http\Controllers;
use App\Models\BillingOrder;
use Illuminate\Support\Facades\DB;
class PlatformBillingController {
 public function index(){
  return view('platform.orders',['orders'=>BillingOrder::with('organisation')->latest('id')->paginate(30),'totals'=>BillingOrder::where('status','paid')->where('test_mode',true)->select('currency',DB::raw('SUM(amount_minor) as total'))->groupBy('currency')->get(),'liveTotals'=>BillingOrder::where('status','paid')->where('test_mode',false)->select('currency',DB::raw('SUM(amount_minor) as total'))->groupBy('currency')->get(),'review'=>BillingOrder::where('status','review')->count()]);
 }
}
