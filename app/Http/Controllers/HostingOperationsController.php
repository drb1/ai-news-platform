<?php
namespace App\Http\Controllers;
use App\Models\PlatformAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;
final class HostingOperationsController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,int $id,array $data):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'HostingAllocation','subject_id'=>$id,'details'=>$data]);}
 public function index(){
  $this->central();
  return view('platform.hosting-operations',['allocations'=>DB::table('hosting_allocations')->where('kind','resale')->where('state','confirmed')->orderBy('label')->paginate(25,['*'],'allocations'),'invoices'=>DB::table('hosting_vps_invoices')->join('hosting_allocations','hosting_allocations.id','=','hosting_vps_invoices.hosting_allocation_id')->select('hosting_vps_invoices.*','hosting_allocations.label')->latest('hosting_vps_invoices.id')->paginate(25,['*'],'vps_invoices'),'samples'=>DB::table('hosting_health_samples')->where('scope','central')->latest('sampled_at')->limit(96)->get()->reverse()->values(),'backups'=>DB::table('hosting_backup_runs')->latest('captured_at')->paginate(15,['*'],'backups'),'attempts'=>DB::table('hosting_payment_attempts')->latest('id')->paginate(25,['*'],'payments'),'alerts'=>DB::table('hosting_alerts')->whereNull('resolved_at')->latest('last_seen_at')->paginate(25,['*'],'alerts')]);
 }
 public function schedule(Request $r,int $allocation){
  $this->central();$d=$r->validate(['billing_interval'=>'required|in:monthly,annual','next_bill_on'=>'nullable|date_format:Y-m-d|after_or_equal:today']);
  DB::transaction(function()use($d,$allocation){
   $pool=DB::table('hosting_allocations')->where('id',$allocation)->value('hosting_pool_id');abort_unless($pool,404);
   DB::table('hosting_pools')->where('id',$pool)->lockForUpdate()->first();
   $a=DB::table('hosting_allocations')->where('id',$allocation)->lockForUpdate()->first();abort_unless($a&&$a->kind==='resale'&&$a->state==='confirmed',422);
   $last=DB::table('hosting_vps_invoices')->where('hosting_allocation_id',$allocation)->max('period_end');
   if($last&&isset($d['next_bill_on'])&&$d['next_bill_on']<$last)throw ValidationException::withMessages(['next_bill_on'=>'Existing statement period overlaps.']);
   if($a->billing_interval!==$d['billing_interval']||$a->next_bill_on!==($d['next_bill_on']??null))\App\Hosting\HostingAutopay::invalidateService('vps',$allocation);
   DB::table('hosting_allocations')->where('id',$allocation)->update(['billing_interval'=>$d['billing_interval'],'next_bill_on'=>$d['next_bill_on']??null,'updated_at'=>now()]);
   $this->audit('hosting.vps_schedule_saved',$allocation,$d);
  },3);return back()->with('notice','Dedicated VPS statement schedule saved.');
 }
 public function paid(Request $r,int $invoice){
  $this->central();$d=$r->validate(['reference'=>'required|string|max:150','confirmed'=>'accepted']);
  DB::transaction(function()use($invoice,$d){
   $i=DB::table('hosting_vps_invoices')->where('id',$invoice)->lockForUpdate()->first();abort_unless($i,404);
   try{\App\Hosting\HostingPayments::assertManualAllowed('vps',$invoice);}catch(\RuntimeException $e){throw ValidationException::withMessages(['reference'=>$e->getMessage()]);}
   if($i->state!=='open')throw ValidationException::withMessages(['reference'=>'Statement is not open.']);
   DB::table('hosting_vps_invoices')->where('id',$invoice)->update(['state'=>'paid','payment_reference'=>$d['reference'],'paid_at'=>now(),'updated_at'=>now()]);
   $this->audit('hosting.vps_payment_recorded',$i->hosting_allocation_id,['invoice_id'=>$invoice,'amount_pence'=>$i->amount_pence]);
  });return back()->with('notice','External payment reconciled. No funds collected.');
 }
}
