<?php
namespace App\Http\Controllers;
use App\Hosting\{BackblazeProvisioner,PublisherStorage};
use App\Models\{Website,PublisherStorageProfile};
use App\Services\StorageInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class CloudStorageController{
 public function index(Request $r,BackblazeProvisioner $b,StorageInventory $inventory){
  abort_if(config('remote.mode'),404);
  $sites=Website::whereNull('remote_server_id')->when($r->integer('website')>0,fn($q)=>$q->where('id',$r->integer('website')))->orderBy('name')->paginate(30)->withQueryString();
  $profiles=PublisherStorageProfile::whereIn('website_id',$sites->pluck('id'))->where('purpose','media')->get()->groupBy('website_id');
  $snapshots=[];foreach($sites as $site)$snapshots[$site->id]=$inventory->snapshot($site->id);
  $cloud=null;$failure=null;
  if($r->boolean('refresh'))try{$cloud=$b->inventory();}catch(\RuntimeException $e){$failure=$e->getMessage();}
  return response()->view('platform.cloud-storage',compact('sites','profiles','snapshots','cloud','failure'))->header('Cache-Control','private, no-store');
 }
 public function provision(Request $r,int $website,BackblazeProvisioner $b,PublisherStorage $storage){
  abort_if(config('remote.mode'),404);
  $site=Website::whereNull('remote_server_id')->findOrFail($website);
  if(($site->publisher_profile['hosting_storage_policy']['type']??null)==='local')return redirect()->route('platform.cloudStorage.index',['website'=>$site->id])->withErrors(['storage'=>'Local-only hosting terms exclude cloud uploads. Change hosting terms first.']);
  $d=$r->validate(['bucket'=>'required|string|min:6|max:63|regex:/^[a-z0-9][a-z0-9-]*[a-z0-9]$/D','retention_days'=>'nullable|integer|min:7|max:365','confirmed'=>'accepted']);
  try{$b->provision($site,$d['bucket'],isset($d['retention_days'])?(int)$d['retention_days']:null,Auth::guard('platform')->id(),$storage);}
  catch(\RuntimeException $e){return redirect()->route('platform.cloudStorage.index')->withErrors(['storage'=>$e->getMessage()]);}
  return redirect()->route('platform.publisherStorage.show',$site->id)->with('notice','Private Backblaze bucket created, verified and assigned. Existing media remains in its original location.');
 }
}
