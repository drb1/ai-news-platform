<?php
namespace App\Http\Controllers;

use App\Hosting\HostingCapacity;
use App\Models\{Website,PlatformAudit,RemoteServer};
use App\Services\StorageInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;

final class HostingManagementController {
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $action,string $type,int $id,array $details):void{
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>$type,'subject_id'=>$id,'details'=>$details]);
 }
 private function dimensions():array{return ['cpu'=>'required|integer|min:1|max:10000','ram_mib'=>'required|integer|min:512|max:16777216','disk_gib'=>'required|integer|min:1|max:10000000','ipv4'=>'required|integer|min:0|max:100000'];}
 public function index(Request $r,HostingCapacity $capacity,StorageInventory $inventory){
  $this->central();
  $filters=$r->validate(['website'=>'nullable|integer|min:1','pool'=>'nullable|integer|min:1','pools'=>'nullable|integer|min:1|max:100000','allocations'=>'nullable|integer|min:1|max:100000','page'=>'nullable|integer|min:1|max:100000']);
  $poolId=(int)($filters['pool']??0);
  $pools=DB::table('hosting_pools')->orderBy('name')->orderBy('id')->simplePaginate(10,['*'],'pools')->withQueryString();
  $allocations=DB::table('hosting_allocations')->join('hosting_pools','hosting_pools.id','=','hosting_allocations.hosting_pool_id')
   ->where('hosting_allocations.state','!=','released')->when($poolId>0,fn($q)=>$q->where('hosting_allocations.hosting_pool_id',$poolId))
   ->select('hosting_allocations.*','hosting_pools.name as pool_name')->orderBy('hosting_allocations.id')->simplePaginate(20,['*'],'allocations')->withQueryString();
  $used=$capacity->usedForPools($pools->pluck('id')->all());
  $sites=Website::when(isset($filters['website']),fn($q)=>$q->where('id',$filters['website']))->select('id','name','domain','active','remote_server_id','publisher_profile')->orderBy('name')->orderBy('id')->paginate(30)->withQueryString();
  $contracts=DB::table('hosting_contracts')->whereIn('publisher_site_id',$sites->pluck('id'))->get()->keyBy('publisher_site_id');
  $dedicated=DB::table('hosting_allocations')->whereIn('remote_server_id',$sites->pluck('remote_server_id')->filter()->values())->where('kind','resale')->where('state','!=','released')->get()->keyBy('remote_server_id');
  $snapshots=$inventory->snapshots($sites->whereNull('remote_server_id')->pluck('id')->all());
  return view('platform.hosting',['pools'=>$pools,'allocations'=>$allocations,'used'=>$used,'sites'=>$sites,'contracts'=>$contracts,'dedicated'=>$dedicated,'snapshots'=>$snapshots,'servers'=>RemoteServer::orderBy('name')->get(['id','name']),'poolCost'=>(int)DB::table('hosting_pools')->sum('monthly_cost_pence'),'sharedRevenue'=>(int)DB::table('hosting_contracts')->join('websites','websites.id','=','hosting_contracts.publisher_site_id')->whereNull('websites.remote_server_id')->sum('monthly_price_pence'),'resaleRevenue'=>(int)DB::table('hosting_allocations')->where('kind','resale')->where('state','confirmed')->sum('monthly_price_pence'),'selectedPool'=>$poolId]);
 }
 public function pool(Request $r,HostingCapacity $capacity,?int $pool=null){
  $this->central();
  $d=$r->validate($this->dimensions()+['name'=>'required|string|max:120|unique:hosting_pools,name,'.($pool??'NULL').',id','provider'=>'required|string|max:100','monthly_cost_pence'=>'required|integer|min:0|max:100000000']);
  DB::transaction(function()use($pool,$d,$capacity){
   if($pool!==null){
    $old=DB::table('hosting_pools')->where('id',$pool)->lockForUpdate()->first();abort_unless($old,404);
    $used=$capacity->used($pool);
    foreach(HostingCapacity::DIMENSIONS as $key)if($used[$key]>(int)$d[$key])throw ValidationException::withMessages([$key=>'Cannot reduce pool below existing reservations.']);
    DB::table('hosting_pools')->where('id',$pool)->update($d+['updated_at'=>now()]);$id=$pool;
   }else $id=DB::table('hosting_pools')->insertGetId($d+['created_at'=>now(),'updated_at'=>now()]);
   $this->audit('hosting.pool_saved','HostingPool',$id,$d);
  });
  return back()->with('notice','Hosting pool saved. This records capacity only; no provider purchase was made.');
 }
 public function allocation(Request $r,HostingCapacity $capacity,int $pool,?int $allocation=null){
  $this->central();
  $d=$r->validate($this->dimensions()+['label'=>'required|string|max:120','kind'=>'required|in:central,resale','state'=>'required|in:reserved,confirmed','remote_server_id'=>'nullable|integer|exists:remote_servers,id','provider_reference'=>'nullable|required_if:state,confirmed|string|max:150','monthly_price_pence'=>'required|integer|min:0|max:100000000']);
  if($d['kind']==='central'&&(!empty($d['remote_server_id'])||(int)$d['monthly_price_pence']!==0))throw ValidationException::withMessages(['kind'=>'The central server cannot have a remote assignment or retail charge.']);
  $d['remote_server_id']=$d['remote_server_id']??null;$d['provider_reference']=$d['provider_reference']??null;
  DB::transaction(function()use($pool,$allocation,$d,$capacity){
   $p=DB::table('hosting_pools')->where('id',$pool)->lockForUpdate()->first();abort_unless($p,404);
   if($allocation!==null){
    $old=DB::table('hosting_allocations')->where('hosting_pool_id',$pool)->where('id',$allocation)->lockForUpdate()->first();
    abort_unless($old&&$old->state!=='released',404);
    if(DB::table('hosting_provision_requests')->where('hosting_allocation_id',$allocation)->exists())throw ValidationException::withMessages(['state'=>'A provider provisioning request exists. Reconcile the infrastructure before modifying this reservation.']);
    if($old->kind!==$d['kind']||$old->state==='confirmed'&&$d['state']!=='confirmed'||$old->state==='confirmed'&&(string)$old->provider_reference!==(string)$d['provider_reference'])
     throw ValidationException::withMessages(['state'=>'Confirmed server identity and allocation kind cannot be changed. Reconcile with the provider first.']);
    if($old->remote_server_id!==null&&(int)$old->remote_server_id!==(int)$d['remote_server_id'])throw ValidationException::withMessages(['remote_server_id'=>'Existing publisher server assignment cannot be changed.']);
   }
   if($d['remote_server_id']!==null){
    RemoteServer::whereKey($d['remote_server_id'])->lockForUpdate()->firstOrFail();
    $q=DB::table('hosting_allocations')->where('remote_server_id',$d['remote_server_id']);
    if($allocation!==null)$q->where('id','!=',$allocation);
    if($q->exists())throw ValidationException::withMessages(['remote_server_id'=>'This remote installation is already allocated.']);
   }
   $capacity->assertFits($p,$d,$allocation);
   if($allocation!==null&&$old->kind==='resale'&&((int)$old->monthly_price_pence!==(int)$d['monthly_price_pence']||$old->state!==$d['state']||(int)$old->remote_server_id!==(int)$d['remote_server_id']||(int)$old->cpu!==(int)$d['cpu']||(int)$old->ram_mib!==(int)$d['ram_mib']||(int)$old->disk_gib!==(int)$d['disk_gib']||(int)$old->ipv4!==(int)$d['ipv4']))\App\Hosting\HostingAutopay::invalidateService('vps',$allocation);
   if($allocation!==null){DB::table('hosting_allocations')->where('id',$allocation)->update($d+['updated_at'=>now()]);$id=$allocation;}
   else $id=DB::table('hosting_allocations')->insertGetId($d+['hosting_pool_id'=>$pool,'created_at'=>now(),'updated_at'=>now()]);
   $this->audit('hosting.allocation_saved','HostingAllocation',$id,$d);
  });
  return back()->with('notice','Allocation recorded. Confirm actual VPS creation or resizing separately in the provider portal.');
 }
 public function release(Request $r,int $pool,int $allocation){
  $this->central();$r->validate(['provider_reconciled'=>'accepted']);
  DB::transaction(function()use($pool,$allocation){
   abort_unless(DB::table('hosting_pools')->where('id',$pool)->lockForUpdate()->first(),404);
   $a=DB::table('hosting_allocations')->where('hosting_pool_id',$pool)->where('id',$allocation)->lockForUpdate()->first();
   abort_unless($a&&$a->state!=='released',404);
   if(DB::table('hosting_provision_requests')->where('hosting_allocation_id',$allocation)->exists())throw ValidationException::withMessages(['provider_reconciled'=>'Provider request requires explicit infrastructure reconciliation before release.']);
   if($a->remote_server_id&&Website::where('remote_server_id',$a->remote_server_id)->exists())throw ValidationException::withMessages(['provider_reconciled'=>'Detach or migrate the publisher safely before releasing this allocation.']);
   \App\Hosting\HostingAutopay::invalidateService('vps',$allocation);
   DB::table('hosting_allocations')->where('id',$allocation)->update(['state'=>'released','remote_server_id'=>null,'next_bill_on'=>null,'updated_at'=>now()]);
   $this->audit('hosting.allocation_released','HostingAllocation',$allocation,['provider_reference'=>$a->provider_reference,'remote_server_id'=>$a->remote_server_id]);
  });
  return back()->with('notice','Reservation released in the ledger. No VPS was terminated.');
 }
 public function hardQuota(Request $r,Website $website){
  $this->central();$d=$r->validate(['storage_hard_gib'=>'nullable|integer|min:1|max:100000','managed_ledger'=>'nullable|boolean','quiesced'=>'accepted']);
  DB::transaction(function()use($d,$website){
   $site=Website::lockForUpdate()->findOrFail($website->id);abort_if($site->active||$site->remote_server_id,422,'Deactivate the integrated publisher and stop all media writers before changing its hard quota.');
   $p=$site->publisher_profile??[];if(isset($d['storage_hard_gib']))$p['storage_hard_gib']=(int)$d['storage_hard_gib'];else unset($p['storage_hard_gib']);
   $p['storage_managed_ledger']=isset($p['storage_hard_gib'])&&!empty($d['managed_ledger']);\Illuminate\Support\Facades\Storage::disk('local')->delete('quota-locks/'.$site->id.'.json');$site->update(['publisher_profile'=>$p]);$this->audit('hosting.media_quota_saved','Website',$site->id,['storage_hard_gib'=>$p['storage_hard_gib']??null]);
  });
  return back()->with('notice','Original media quota saved. Resume writers only after verifying inventory and configuration.');
 }
 public function contract(Request $r,Website $website){
  $this->central();
  $d=$r->validate(['monthly_price_pence'=>'required|integer|min:0|max:100000000','storage_warning_gib'=>'nullable|integer|min:1|max:100000','paid_through'=>'nullable|date_format:Y-m-d']);
  DB::transaction(function()use($website,$d){
   $site=Website::lockForUpdate()->findOrFail($website->id);
   abort_if($site->remote_server_id,422,'Dedicated hosting is priced in its VPS allocation; client-owned hosting has no central hosting charge.');
   $existing=DB::table('hosting_contracts')->where('publisher_site_id',$site->id)->first();
   if($existing&&($existing->hosting_package_id!==null||$existing->next_bill_on!==null)&&((int)$existing->monthly_price_pence!==(int)$d['monthly_price_pence']||(int)$existing->storage_warning_gib!==(int)($d['storage_warning_gib']??0)))throw ValidationException::withMessages(['monthly_price_pence'=>'Use Hosting packages & billing to change scheduled or package-linked terms.']);
   if($existing&&(int)$existing->monthly_price_pence!==(int)$d['monthly_price_pence'])\App\Hosting\HostingAutopay::invalidateService('shared',$existing->id);
   $values=['monthly_price_pence'=>(int)$d['monthly_price_pence'],'storage_warning_gib'=>$d['storage_warning_gib']??null,'paid_through'=>$d['paid_through']??null];
   DB::table('hosting_contracts')->upsert([$values+['publisher_site_id'=>$site->id,'created_at'=>now(),'updated_at'=>now()]],['publisher_site_id'],['monthly_price_pence','storage_warning_gib','paid_through','updated_at']);
   $profile=$site->publisher_profile??[];
   if($values['storage_warning_gib']!==null)$profile['storage_warning_gib']=(int)$values['storage_warning_gib'];else unset($profile['storage_warning_gib']);
   $site->update(['publisher_profile'=>$profile]);
   $this->audit('hosting.contract_saved','Website',$site->id,$values);
  });
  return back()->with('notice','Hosting terms saved. This is a manual billing record, not a payment or hard storage quota.');
 }
}
