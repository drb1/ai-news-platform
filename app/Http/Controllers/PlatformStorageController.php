<?php
namespace App\Http\Controllers;

use App\Models\{Website,PlatformAudit};
use App\Services\{ServerOverview,StorageInventory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};

final class PlatformStorageController{
 public function index(ServerOverview $server,StorageInventory $inventory){
  $sites=Website::whereNull('remote_server_id')->select('id','name','domain','active','organisation_id','publisher_profile')->orderBy('name')->paginate(25);
  $snapshots=[];$requested=[];
  foreach($sites as $site){$snapshots[$site->id]=$inventory->snapshot($site->id);$requested[$site->id]=$inventory->pending($site->id);}
  return view('platform.server-storage',['server'=>$server->read(),'sites'=>$sites,'snapshots'=>$snapshots,'requested'=>$requested]);
 }
 public function status(ServerOverview $server){return response()->json($server->read())->header('Cache-Control','private, no-store');}
 public function inventory(Website $website,StorageInventory $inventory){
  abort_if($website->remote_server_id,422,'Manage storage on the remote installation.');
  $inventory->request($website->id);
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'website.storage_inventory_requested','subject_type'=>'Website','subject_id'=>$website->id,'details'=>[]]);
  return back()->with('notice','Storage inventory requested. The scheduler will process it without blocking this page.');
 }
 public function budget(Request $r,Website $website){
  abort_if($website->remote_server_id,422,'Manage storage on the remote installation.');
  $d=$r->validate(['warning_gib'=>'nullable|integer|min:1|max:100000']);
  DB::transaction(function()use($d,$website){
   $site=Website::lockForUpdate()->findOrFail($website->id);$profile=$site->publisher_profile??[];$old=$profile['storage_warning_gib']??null;
   if(isset($d['warning_gib']))$profile['storage_warning_gib']=(int)$d['warning_gib'];else unset($profile['storage_warning_gib']);
   $site->update(['publisher_profile'=>$profile]);
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'website.storage_warning_updated','subject_type'=>'Website','subject_id'=>$site->id,'details'=>['before'=>$old,'after'=>$profile['storage_warning_gib']??null]]);
  });
  return back()->with('notice','Publisher storage warning threshold saved. It is a monitoring threshold, not a hard upload quota.');
 }
}
