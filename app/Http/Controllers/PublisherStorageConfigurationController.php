<?php
namespace App\Http\Controllers;
use App\Hosting\PublisherStorage;
use App\Models\{Website,PublisherStorageProfile,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Validator};
use Illuminate\Support\Str;
final class PublisherStorageConfigurationController{
 private function site(int $website):Website{
  $site=Website::whereNull('remote_server_id')->findOrFail($website);
  return $site;
 }
 public function show(int $website,PublisherStorage $storage){
  $site=$this->site($website);
  return response()->view('platform.publisher-storage',['site'=>$site,'profiles'=>PublisherStorageProfile::where('website_id',$site->id)->latest('id')->get(),'backups'=>DB::table('publisher_backup_records')->where('website_id',$site->id)->latest('id')->limit(20)->get()])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function save(Request $r,int $website,PublisherStorage $storage){
  $site=$this->site($website);$purpose=$r->input('purpose');abort_unless(in_array($purpose,['media','backup'],true),422);
  if($purpose==='media'&&($site->publisher_profile['hosting_storage_policy']['type']??null)==='local')return redirect()->route('platform.publisherStorage.show',$site->id)->withErrors(['storage'=>'Local-only hosting terms exclude cloud uploads. Change hosting terms first.']);
  $v=Validator::make($r->only(array_keys(PublisherStorage::rules())),PublisherStorage::rules());
  if($v->fails())return redirect()->route('platform.publisherStorage.show',$site->id)->withErrors($v);
  $d=$v->validated();$p=new PublisherStorageProfile(['website_id'=>$site->id,'uuid'=>(string)Str::uuid(),'purpose'=>$purpose,'provider'=>$d['provider'],'bucket'=>$d['bucket'],'region'=>$d['region'],'account'=>$d['account']??null,'credentials'=>['key'=>$d['access_key'],'secret'=>$d['secret_key']]]);
  try{$storage->test($p);}catch(\Throwable){return redirect()->route('platform.publisherStorage.show',$site->id)->withErrors(['storage'=>'Connection verification failed. Check provider, bucket, region, access and read/write/list permissions.']);}
  DB::transaction(function()use($site,$purpose,$p){
   $s=Website::lockForUpdate()->findOrFail($site->id);abort_if($s->remote_server_id,422);
   if($purpose==='media'&&($s->publisher_profile['hosting_storage_policy']['type']??null)==='local')throw \Illuminate\Validation\ValidationException::withMessages(['storage'=>'Local-only hosting terms exclude cloud uploads.']);
   $p->save();$settings=$s->publisher_profile??[];$settings[$purpose.'_storage_uuid']=$p->uuid;if($purpose==='media')$settings['media_storage_mode']='own';$s->update(['publisher_profile'=>$settings]);
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'website.storage_profile_created','subject_type'=>'Website','subject_id'=>$s->id,'details'=>['purpose'=>$purpose,'profile'=>$p->uuid]]);
  });
  return redirect()->route('platform.publisherStorage.show',$site->id)->with('notice','Verified storage profile saved. Existing media stays in its original storage.');
 }
 public function select(Request $r,int $website,PublisherStorage $storage){
  $site=$this->site($website);$d=$r->validate(['purpose'=>'required|in:media,backup','selection'=>'required|string|max:50']);
  DB::transaction(function()use($site,$d,$storage){
   $s=Website::lockForUpdate()->findOrFail($site->id);abort_if($s->remote_server_id,422);$p=$s->publisher_profile??[];$purpose=$d['purpose'];$selection=$d['selection'];
   if($purpose==='media'){
    $type=$p['hosting_storage_policy']['type']??null;
    $remote=$selection==='default'?config('filesystems.news_media')==='s3':$selection!=='local';
    if(($type==='cloud'&&!$remote)||($type==='local'&&$remote))throw \Illuminate\Validation\ValidationException::withMessages(['selection'=>'Destination is incompatible with the agreed hosting storage type.']);
   }
   if(in_array($selection,['default','local'],true)){
    unset($p[$purpose.'_storage_uuid']);if($purpose==='media')$p['media_storage_mode']=$selection;
   }else{$storage->profile($s,$purpose,$selection);$p[$purpose.'_storage_uuid']=$selection;if($purpose==='media')$p['media_storage_mode']='own';}
   $s->update(['publisher_profile'=>$p]);
   PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'website.storage_destination_selected','subject_type'=>'Website','subject_id'=>$s->id,'details'=>$d]);
  });
  return redirect()->route('platform.publisherStorage.show',$site->id)->with('notice','Destination selected for future writes; historical profiles retained.');
 }
}
