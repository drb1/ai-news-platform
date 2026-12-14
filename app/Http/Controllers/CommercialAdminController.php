<?php
namespace App\Http\Controllers;
use App\Models\{CustomerAccount,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
final class CommercialAdminController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,int $id,array $details=[]):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'Commercial','subject_id'=>$id,'details'=>$details]);}
 public function index(Request $r){
  $this->central();$d=$r->validate(['report_month'=>'nullable|date_format:Y-m','direct_cost_pence'=>'nullable|integer|min:0|max:1000000000']);
  $financial=app(\App\Commercial\CommercialFinancialReport::class)->monthly($d['report_month']??now('UTC')->format('Y-m'),isset($d['direct_cost_pence'])?(int)$d['direct_cost_pence']:null);
  $accounts=CustomerAccount::orderBy('name')->paginate(25,['*'],'accounts');
  $customerSites=DB::table('customer_organisations')->join('organisations','organisations.id','=','customer_organisations.organisation_id')
   ->leftJoin('websites','websites.organisation_id','=','organisations.id')->whereIn('customer_account_id',$accounts->pluck('id'))
   ->select('customer_organisations.customer_account_id','organisations.id as organisation_id','organisations.name as publisher_name','websites.domain','websites.active')
   ->orderBy('organisations.name')->get()->groupBy('customer_account_id');
  return view('platform.commercial-customers',['customerSites'=>$customerSites,'financial'=>$financial,'accounts'=>$accounts,'products'=>DB::table('commercial_products')->orderBy('name')->paginate(25,['*'],'products'),'orders'=>DB::table('commercial_orders')->join('customer_accounts','customer_accounts.id','=','commercial_orders.customer_account_id')->select('commercial_orders.*','customer_accounts.name')->latest('commercial_orders.id')->paginate(25,['*'],'orders'),'tickets'=>DB::table('customer_tickets')->join('customer_accounts','customer_accounts.id','=','customer_tickets.customer_account_id')->select('customer_tickets.*','customer_accounts.name')->latest('customer_tickets.id')->paginate(25,['*'],'tickets')]);
 }
 public function account(Request $r){
  $this->central();$r->merge(['email'=>strtolower((string)$r->input('email'))]);$d=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:254|unique:customer_accounts,email']);
  $code=bin2hex(random_bytes(32));DB::transaction(function()use($d,$code){$a=CustomerAccount::create($d+['password'=>Str::random(64),'setup_hash'=>hash('sha256',$code),'setup_until'=>now()->addHours(24)]);$this->audit('customer.created',$a->id);});
  return back()->with('customer_setup_code',$code);
 }
 public function reset(Request $r,int $account){
  $this->central();$r->validate(['confirmed'=>'accepted']);$code=bin2hex(random_bytes(32));
  DB::transaction(function()use($account,$code){$a=CustomerAccount::lockForUpdate()->findOrFail($account);$a->update(['setup_hash'=>hash('sha256',$code),'setup_until'=>now()->addHours(24),'session_version'=>$a->session_version+1]);\App\Hosting\HostingAutopay::invalidateCustomer($account);DB::table('customer_security_tokens')->where('customer_account_id',$account)->delete();$this->audit('customer.setup_rotated',$account);});
  return back()->with('customer_setup_code',$code)->with('notice','Existing sessions and automatic payment authorisations revoked.');
 }
 public function recoverMfa(Request $r,int $account){
  $this->central();$d=$r->validate(['confirmed'=>'accepted','reason'=>'required|string|max:500','password'=>'required|string|max:1024']);
  abort_unless(\Illuminate\Support\Facades\Hash::check($d['password'],Auth::guard('platform')->user()->password),403);
  DB::transaction(function()use($account,$d){
   $a=CustomerAccount::lockForUpdate()->findOrFail($account);$a->forceFill(['totp_secret'=>null,'totp_step'=>null,'session_version'=>$a->session_version+1])->save();
   \App\Hosting\HostingAutopay::invalidateCustomer($account);DB::table('customer_security_tokens')->where('customer_account_id',$account)->delete();
   $this->audit('customer.mfa_recovered',$account,['reason'=>$d['reason']]);
  });return back()->with('notice','Authenticator reset after operator identity verification; prior sessions and recurring authorisations revoked.');
 }
 public function status(Request $r,int $account){
  $this->central();$d=$r->validate(['active'=>'required|boolean','confirmed'=>'accepted']);
  DB::transaction(function()use($account,$d){$a=CustomerAccount::lockForUpdate()->findOrFail($account);$a->update(['active'=>(bool)$d['active'],'session_version'=>$a->session_version+1]);if(!$d['active']){\App\Hosting\HostingAutopay::invalidateCustomer($account);DB::table('customer_security_tokens')->where('customer_account_id',$account)->delete();}$this->audit('customer.status',$account,['active'=>(bool)$d['active']]);});return back();
 }
 public function link(Request $r,int $account){
  $this->central();$d=$r->validate(['kind'=>'required|in:organisation,allocation','target'=>'required|integer|min:1','confirmed'=>'accepted']);
  DB::transaction(function()use($account,$d){
   CustomerAccount::lockForUpdate()->findOrFail($account);
   [$table,$field,$source]=$d['kind']==='organisation'?['customer_organisations','organisation_id','organisations']:['customer_allocations','hosting_allocation_id','hosting_allocations'];
   $q=DB::table($source)->where('id',$d['target']);if($source==='hosting_allocations')$q->where('kind','resale')->where('state','confirmed');abort_unless($q->lockForUpdate()->first(),404);
   $old=DB::table($table)->where($field,$d['target'])->first();if($old){abort_unless((int)$old->customer_account_id===$account,409,'Already assigned to another customer.');return;}
   DB::table($table)->insert(['customer_account_id'=>$account,$field=>$d['target']]);$this->audit('customer.service_linked',$account,$d);
  });return back()->with('notice','Verified service linked to the customer.');
 }
 public function product(Request $r){
  $this->central();$d=$r->validate(['name'=>'required|string|max:120|unique:commercial_products,name','kind'=>'required|in:cms,vps,managed,ai','description'=>'required|string|max:2000','amount_pence'=>'required|integer|min:0|max:100000000','interval'=>'required|in:monthly,annual,once']);
  DB::transaction(function()use($d){$id=DB::table('commercial_products')->insertGetId($d+['active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->audit('customer.product_created',$id);});return back();
 }
 public function productStatus(Request $r,int $product){
  $this->central();$d=$r->validate(['active'=>'required|boolean']);
  DB::transaction(function()use($product,$d){abort_unless(DB::table('commercial_products')->where('id',$product)->lockForUpdate()->first(),404);DB::table('commercial_products')->where('id',$product)->update(['active'=>(bool)$d['active'],'updated_at'=>now()]);$this->audit('customer.product_status',$product,$d);});return back();
 }
 public function order(Request $r,int $order){
  $this->central();$d=$r->validate(['status'=>'required|in:approved,declined,fulfilled,cancelled','note'=>'required|string|max:2000','confirmed'=>'accepted']);
  DB::transaction(function()use($d,$order){$o=DB::table('commercial_orders')->where('id',$order)->lockForUpdate()->first();abort_unless($o,404);
   $allowed=match($o->status){'requested'=>['approved','declined','cancelled'],'approved'=>['fulfilled','cancelled'],default=>[]};
   abort_unless(in_array($d['status'],$allowed,true),409,'Invalid order transition.');
   if($o->package_quote){
    $quote=json_decode($o->package_quote,true,512,JSON_THROW_ON_ERROR);
    if($d['status']==='approved')abort_unless(\App\Commercial\PublisherPackageQuote::refresh($quote,true)==$quote,409,'Catalogue changed; request a new package quote.');
    if($d['status']==='cancelled')abort_if($o->provisioned_organisation_id,409,'Provisioned services require a separate cancellation review.');
    if($d['status']==='fulfilled'){
     abort_unless($o->provisioned_organisation_id&&DB::table('customer_organisations')->where('customer_account_id',$o->customer_account_id)->where('organisation_id',$o->provisioned_organisation_id)->exists(),409,'Provision the approved package first.');
     $lic=\App\Models\Licence::where('organisation_id',$o->provisioned_organisation_id)->first();
     abort_unless($lic&&$lic->isActive()&&(int)$lic->plan_id===$quote['plan_id'],409,'Matching active licence required.');
     $sites=\App\Models\Website::where('organisation_id',$o->provisioned_organisation_id)->where('active',true)->get();
     abort_unless($sites->isNotEmpty(),409,'Activate the publisher website after setup.');
     if($quote['hosting'])abort_unless(DB::table('hosting_contracts')->whereIn('publisher_site_id',$sites->pluck('id'))->where('hosting_package_id',$quote['hosting']['id'])->where('monthly_price_pence',$quote['hosting']['monthly_pence'])->where('billing_interval',$quote['hosting']['interval'])->exists(),409,'Matching hosting contract required.');
     if($quote['included_ai_daily']!==null)abort_unless($lic->ai_mode==='gateway'&&DB::table('publisher_ai_policies')->where('organisation_id',$o->provisioned_organisation_id)->where('daily_units','>',0)->where('monthly_units','>',0)->exists(),409,'Managed AI policy required.');
    }
   }
   DB::table('commercial_orders')->where('id',$order)->update(['status'=>$d['status'],'operator_note'=>$d['note'],'updated_at'=>now()]);$this->audit('customer.order_status',$order,['status'=>$d['status']]);app(\App\Commercial\CustomerNotices::class)->queue($o->customer_account_id,'order:'.$order.':'.$d['status'],'Order update','Order #'.$order.' is now '.$d['status'].'.');
  });return back()->with('notice','Order state recorded. No external action was executed.');
 }
 public function showOrder(int $order){$this->central();$o=DB::table('commercial_orders')->where('id',$order)->first();abort_unless($o,404);return view('platform.commercial-order',['order'=>$o,'packageQuote'=>$o->package_quote?json_decode($o->package_quote,true,512,JSON_THROW_ON_ERROR):null,'packageDetails'=>json_decode($o->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR),'packagePayment'=>\App\Models\BillingOrder::where('commercial_order_id',$o->id)->latest('id')->first(),'items'=>DB::table('commercial_order_items')->where('commercial_order_id',$order)->get()]);}
 public function showTicket(int $ticket){$this->central();$t=DB::table('customer_tickets')->where('id',$ticket)->first();abort_unless($t,404);return view('platform.commercial-ticket',['ticket'=>$t,'messages'=>DB::table('customer_ticket_messages')->where('customer_ticket_id',$ticket)->orderBy('id')->paginate(50)]);}
 public function reply(Request $r,int $ticket){
  $this->central();$d=$r->validate(['body'=>'required|string|max:5000','status'=>'required|in:open,answered,closed']);
  DB::transaction(function()use($ticket,$d){$t=DB::table('customer_tickets')->where('id',$ticket)->lockForUpdate()->first();abort_unless($t,404);
    $message=DB::table('customer_ticket_messages')->insertGetId(['customer_ticket_id'=>$ticket,'author'=>'operator','body'=>$d['body'],'created_at'=>now(),'updated_at'=>now()]);DB::table('customer_tickets')->where('id',$ticket)->update(['status'=>$d['status'],'updated_at'=>now()]);$this->audit('customer.ticket_response',$ticket,['status'=>$d['status']]);app(\App\Commercial\CustomerNotices::class)->queue($t->customer_account_id,'ticket-message:'.$message,'Support update','There is an update to support request #'.$ticket.'.');
  });return back();
 }
}
