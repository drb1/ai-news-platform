<?php
namespace App\Http\Controllers;
use App\Hosting\{HostingBilling,HostingUsage,StoragePolicy};
use App\Models\{Website,PlatformAudit};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

final class HostingCommercialController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,int $id,array $details):void{
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'Hosting','subject_id'=>$id,'details'=>$details]);
 }
 public function index(Request $r){
  $this->central();
  return view('platform.hosting-commercial',['packages'=>DB::table('hosting_packages')->orderByDesc('active')->orderBy('price_pence')->orderBy('name')->get(),'contracts'=>DB::table('websites')->leftJoin('hosting_contracts','websites.id','=','hosting_contracts.publisher_site_id')->whereNull('websites.remote_server_id')->when($r->integer('website')>0,fn($q)=>$q->where('websites.id',$r->integer('website')))->select('websites.id as publisher_site_id','websites.name','websites.domain','hosting_contracts.id as contract_id','hosting_contracts.hosting_package_id','hosting_contracts.monthly_price_pence','hosting_contracts.storage_warning_gib','hosting_contracts.storage_policy','hosting_contracts.billing_interval','hosting_contracts.next_bill_on')->orderBy('websites.name')->orderBy('websites.id')->paginate(25,['*'],'contracts')->withQueryString(),'invoices'=>DB::table('hosting_invoices')->join('hosting_contracts','hosting_contracts.id','=','hosting_invoices.hosting_contract_id')->join('websites','websites.id','=','hosting_contracts.publisher_site_id')->when($r->integer('website')>0,fn($q)=>$q->where('websites.id',$r->integer('website')))->select('hosting_invoices.*','websites.domain')->latest('hosting_invoices.id')->paginate(25,['*'],'invoices')->withQueryString()]);
 }
 private function priceInPence(Request $r):void{
  // Retain the existing integer-pence API; the browser uses ordinary GBP decimal input.
  if(!$r->exists('price_gbp'))return;
  $value=$r->input('price_gbp');
  if($value===null||$value===''){$r->merge(['price_pence'=>null]);return;}
  $r->validate(['price_gbp'=>'required|string|regex:/^[0-9]{1,6}(?:\.[0-9]{1,2})?$/D']);
  [$whole,$fraction]=array_pad(explode('.',$value,2),2,'');
  $r->merge(['price_pence'=>(int)$whole*100+(int)str_pad($fraction,2,'0')]);
 }
 public function package(Request $r){
  $this->central();$this->priceInPence($r);$d=$r->validate(['name'=>'required|string|max:120|unique:hosting_packages,name','price_pence'=>'required|integer|min:0|max:10000000','storage_warning_gib'=>'nullable|integer|min:1|max:100000']+StoragePolicy::rules());
  $d['storage_policy']=StoragePolicy::encode($d);$d=array_diff_key($d,array_flip(StoragePolicy::fields()));
  DB::transaction(function()use($d){$id=DB::table('hosting_packages')->insertGetId($d+['active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->audit('hosting.package_created',$id,$d);});
  return back()->with('notice','Package created. Existing contracts are unchanged.');
 }
 public function updatePackage(Request $r,int $package){
  $this->central();$this->priceInPence($r);
  $d=$r->validate(['name'=>['required','string','max:120',Rule::unique('hosting_packages','name')->ignore($package)],'price_pence'=>'required|integer|min:0|max:10000000','storage_warning_gib'=>'nullable|integer|min:1|max:100000','active'=>'required|boolean']+StoragePolicy::rules());
  DB::transaction(function()use($d,$package){
   $p=DB::table('hosting_packages')->where('id',$package)->lockForUpdate()->first();abort_unless($p,404);
   $values=['storage_policy'=>array_key_exists('storage_type',$d)?StoragePolicy::encode($d):$p->storage_policy,'name'=>$d['name'],'price_pence'=>(int)$d['price_pence'],'storage_warning_gib'=>$d['storage_warning_gib']??null,'active'=>(bool)$d['active']];
   DB::table('hosting_packages')->where('id',$package)->update($values+['updated_at'=>now()]);
   $this->audit('hosting.package_updated',$package,['before'=>['name'=>$p->name,'price_pence'=>$p->price_pence,'storage_warning_gib'=>$p->storage_warning_gib,'active'=>$p->active],'after'=>$values]);
  },3);
  return back()->with('notice','Hosting package updated. Existing publisher prices, storage warnings and billing dates are unchanged.');
 }
 public function assign(Request $r,Website $website){
  $this->central();
  $keep=$r->input('package_id')==='keep';if($keep)$r->merge(['package_id'=>null,'price_pence'=>null,'price_gbp'=>null,'storage_warning_gib'=>null]);
  $this->priceInPence($r);$d=$r->validate(['package_id'=>'nullable|integer|exists:hosting_packages,id','price_pence'=>[$keep?'nullable':'required_without:package_id','nullable','integer','min:0','max:10000000'],'storage_warning_gib'=>'nullable|integer|min:1|max:100000','billing_interval'=>'required|in:monthly,annual','next_bill_on'=>'nullable|date_format:Y-m-d|after_or_equal:today']+StoragePolicy::rules());
  DB::transaction(function()use($d,$website,$keep){
   $s=Website::lockForUpdate()->findOrFail($website->id);abort_if($s->remote_server_id,422);
   $p=isset($d['package_id'])?DB::table('hosting_packages')->where('id',$d['package_id'])->where('active',true)->first():null;
   if(isset($d['package_id'])&&!$p)throw ValidationException::withMessages(['package_id'=>'Package is unavailable.']);
   $existing=DB::table('hosting_contracts')->where('publisher_site_id',$s->id)->lockForUpdate()->first();
   if($keep&&!$existing)throw ValidationException::withMessages(['package_id'=>'No existing terms to retain. Choose a package or custom price.']);
   $last=$existing?DB::table('hosting_invoices')->where('hosting_contract_id',$existing->id)->max('period_end'):null;
   if($last&&isset($d['next_bill_on'])&&$d['next_bill_on']<$last)throw ValidationException::withMessages(['next_bill_on'=>'Cannot overlap an existing invoice period.']);
   $encoded=$keep?$existing->storage_policy:($p?$p->storage_policy:StoragePolicy::encode($d));
   $profile=$s->publisher_profile??[];
   if(!$keep&&StoragePolicy::decode($encoded)!==($profile['hosting_storage_policy']??null)&&$s->active)throw ValidationException::withMessages(['package_id'=>'Deactivate the publisher and stop media writers before changing storage terms.']);
   $values=['storage_policy'=>$encoded,'hosting_package_id'=>$keep?$existing->hosting_package_id:$p?->id,'monthly_price_pence'=>$keep?(int)$existing->monthly_price_pence:($p?(int)$p->price_pence:(int)$d['price_pence']),'storage_warning_gib'=>$keep?$existing->storage_warning_gib:($p?$p->storage_warning_gib:($d['storage_warning_gib']??null)),'billing_interval'=>$d['billing_interval'],'next_bill_on'=>$d['next_bill_on']??null];
   if($existing&&((int)$existing->monthly_price_pence!==$values['monthly_price_pence']||$existing->billing_interval!==$values['billing_interval']||$existing->next_bill_on!==$values['next_bill_on']))\App\Hosting\HostingAutopay::invalidateService('shared',$existing->id);
   DB::table('hosting_contracts')->upsert([$values+['publisher_site_id'=>$s->id,'created_at'=>now(),'updated_at'=>now()]],['publisher_site_id'],array_merge(array_keys($values),['updated_at']));
   $profile=$keep?($s->publisher_profile??[]):StoragePolicy::apply($s->publisher_profile??[],$encoded);if($values['storage_warning_gib']===null)unset($profile['storage_warning_gib']);else $profile['storage_warning_gib']=(int)$values['storage_warning_gib'];$s->update(['publisher_profile'=>$profile]);
   $this->audit('hosting.billing_schedule_saved',$s->id,$values);
  },3);
  return back()->with('notice','Hosting schedule saved. No automatic payment or suspension.');
 }
 public function paid(Request $r,int $invoice){
  $this->central();$d=$r->validate(['reference'=>'required|string|max:150','confirmed'=>'accepted']);
  DB::transaction(function()use($invoice,$d){
   $i=DB::table('hosting_invoices')->where('id',$invoice)->lockForUpdate()->first();abort_unless($i,404);
   try{\App\Hosting\HostingPayments::assertManualAllowed('shared',$invoice);}catch(\RuntimeException $e){throw ValidationException::withMessages(['reference'=>$e->getMessage()]);}
   if($i->state!=='open')throw ValidationException::withMessages(['reference'=>'Statement is not open.']);
   DB::table('hosting_invoices')->where('id',$invoice)->update(['state'=>'paid','payment_reference'=>$d['reference'],'paid_at'=>now(),'updated_at'=>now()]);
   $this->audit('hosting.payment_recorded',$invoice,['amount_pence'=>$i->amount_pence]);
  });
  return back()->with('notice','Manual payment recorded. No funds were collected.');
 }
 public function dashboard(HostingBilling $billing,HostingUsage $usage){
  $site=app(CurrentSite::class)->get();
  $statement=config('remote.mode')?['contract'=>null,'invoices'=>collect()]:$billing->statement($site->id);
  return view('admin.hosting-usage',$statement+['usage'=>$usage->read($site),'site'=>$site,'remoteMode'=>config('remote.mode')]);
 }
}
