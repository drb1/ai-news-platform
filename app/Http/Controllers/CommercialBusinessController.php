<?php
namespace App\Http\Controllers;
use App\Commercial\CommercialReport;
use App\Models\{CustomerAccount,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
final class CommercialBusinessController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,int $id):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'Reseller','subject_id'=>$id,'details'=>[]]);}
 public function admin(CommercialReport $report){
  $this->central();return view('platform.commercial-business',$report->read()+['resellers'=>DB::table('commercial_resellers')->latest('id')->paginate(20,['*'],'resellers'),'notifications'=>DB::table('commercial_notifications')->latest('id')->paginate(20,['*'],'notifications')]);
 }
 public function reseller(Request $r){
  $this->central();$d=$r->validate(['owner_customer_id'=>'required|integer|exists:customer_accounts,id|unique:commercial_resellers,owner_customer_id','brand'=>'required|string|max:100','accent'=>'required|regex:/^#[0-9a-fA-F]{6}$/D','support_email'=>'required|email|max:254']);
  DB::transaction(function()use($d){$owner=CustomerAccount::lockForUpdate()->findOrFail($d['owner_customer_id']);abort_if($owner->commercial_reseller_id,422);$id=DB::table('commercial_resellers')->insertGetId($d+['active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->audit('reseller.created',$id);});return back();
 }
 public function assign(Request $r,int $reseller){
  $this->central();$d=$r->validate(['customer'=>'required|integer|exists:customer_accounts,id','confirmed'=>'accepted']);
  DB::transaction(function()use($d,$reseller){
   $a=CustomerAccount::lockForUpdate()->findOrFail($d['customer']);$r=DB::table('commercial_resellers')->where('id',$reseller)->lockForUpdate()->first();abort_unless($r&&$r->active,404);
   abort_if(DB::table('commercial_resellers')->where('owner_customer_id',$a->id)->exists()||($a->commercial_reseller_id&&(int)$a->commercial_reseller_id!==$reseller),422);
   $a->forceFill(['commercial_reseller_id'=>$reseller])->save();$this->audit('reseller.customer_assigned',$reseller);
  });return back();
 }
 public function brand(Request $r,int $reseller){
  $this->central();$d=$r->validate(['brand'=>'required|string|max:100','accent'=>'required|regex:/^#[0-9a-fA-F]{6}$/D','support_email'=>'required|email|max:254','active'=>'required|boolean','confirmed'=>'accepted']);
  DB::transaction(function()use($d,$reseller){abort_unless(DB::table('commercial_resellers')->where('id',$reseller)->lockForUpdate()->first(),404);unset($d['confirmed']);DB::table('commercial_resellers')->where('id',$reseller)->update($d+['updated_at'=>now()]);$this->audit('reseller.brand_updated',$reseller);});return back();
 }
 public function portal(){
  $id=Auth::guard('customer')->id();$r=DB::table('commercial_resellers')->where('owner_customer_id',$id)->where('active',true)->first();abort_unless($r,404);
  // Only aggregate counts and opaque internal account IDs, no customer credentials, invoices or ticket text.
  $accounts=DB::table('customer_accounts')->where('commercial_reseller_id',$r->id)->select('id','active')->paginate(25);
  return view('customer.reseller',['reseller'=>$r,'accounts'=>$accounts]);
 }
 public function notices(){return view('customer.notices',['notices'=>DB::table('commercial_notifications')->where('customer_account_id',Auth::guard('customer')->id())->where('event_key','not like','operator:%')->latest('id')->paginate(25)]);}
}
