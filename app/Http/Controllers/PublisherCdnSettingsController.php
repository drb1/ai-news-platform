<?php
namespace App\Http\Controllers;

use App\Editorial\{Access,CentralMedia,PublisherCdn,PublicFeed};
use App\Models\{PlatformAudit,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;

final class PublisherCdnSettingsController
{
 private function site(?int $website):Website
 {
  abort_if(config('remote.mode'),404);
  if($website===null){
   app(Access::class)->requireOwner();
   $website=app(CurrentSite::class)->id();
  }
  return Website::whereNull('remote_server_id')->where('active',true)->findOrFail($website);
 }
 private function isAdmin():bool{return request()->routeIs('platform.publisherCdn.*');}
 private function authorised(Website $site):void
 {
  if(!$this->isAdmin())abort_unless($site->members()->where('users.id',Auth::id())->wherePivot('role','owner')->exists(),403);
 }
 public function index(?int $website=null)
 {
  $site=$this->site($website);
  return response()->view('admin.publisher-cdn',['site'=>$site,'adminView'=>$this->isAdmin(),'mode'=>PublisherCdn::mode($site),'sharedAvailable'=>CentralMedia::enabled($site),'deliveryHost'=>PublisherCdn::deliveryHost($site)])
   ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function save(Request $request,PublisherCdn $cdn,?int $website=null)
 {
  $site=$this->site($website);
  $this->authorised($site);
  $rules=['action'=>'required|in:prepare,activate,publisher,shared,cancel','hostname'=>'nullable|string|max:253'];
  // The accepted rule is implicit, so nullable does not make it optional.
  // Only activation needs the explicit routing and HTTPS acknowledgement.
  if($request->input('action')==='activate')$rules['routing_ready']='required|accepted';
  $d=$request->validate($rules);
  $action=$d['action'];$p=$site->publisher_profile??[];
  $host=strtolower(trim((string)($action==='activate'?($p['publisher_cdn_pending_host']??''):($d['hostname']??''))));
  $token=(string)($p['publisher_cdn_pending_token']??'');
  if(in_array($action,['prepare','activate'],true)){
   if(!PublisherCdn::allowedHost($site,$host)||Website::where('domain',$host)->exists())
    throw ValidationException::withMessages(['hostname'=>'Choose cdn. or media. followed by this publisher hostname. The hostname must not be registered to another website.']);
  }
  if($action==='activate'){
   if(empty($d['routing_ready']))throw ValidationException::withMessages(['routing_ready'=>'Confirm DNS routing and HTTPS have been configured before activation.']);
   if(!$cdn->verifyDns($host,$token))throw ValidationException::withMessages(['hostname'=>'DNS ownership record has not been verified. The previous delivery mode is unchanged.']);
  }
  DB::transaction(function()use($site,$action,$host,$token){
   $s=Website::lockForUpdate()->findOrFail($site->id);
   abort_if(!$s->active||$s->remote_server_id!==null,422);
   $this->authorised($s);
   $p=$s->publisher_profile??[];
   if(in_array($action,['prepare','activate'],true)&&(!PublisherCdn::allowedHost($s,$host)||Website::where('domain',$host)->exists()))
    throw ValidationException::withMessages(['hostname'=>'The publisher hostname changed or this hostname is unavailable.']);
   if($action==='prepare'){
    $p['publisher_cdn_pending_host']=$host;
    $p['publisher_cdn_pending_token']=bin2hex(random_bytes(24));
   }elseif($action==='activate'){
    if(($p['publisher_cdn_pending_host']??null)!==$host||!hash_equals((string)($p['publisher_cdn_pending_token']??''),$token))
     throw ValidationException::withMessages(['hostname'=>'The verification request changed. Repeat verification.']);
    $p['publisher_cdn_mode']='custom';
    $p['publisher_cdn_host']=$host;
    $p['publisher_cdn_verified_at']=now()->toIso8601String();
    unset($p['publisher_cdn_pending_host'],$p['publisher_cdn_pending_token']);
   }elseif($action==='cancel'){
    unset($p['publisher_cdn_pending_host'],$p['publisher_cdn_pending_token']);
   }else{
    if($action==='shared'&&!CentralMedia::enabled($s))throw ValidationException::withMessages(['action'=>'Shared CDN is not enabled by the platform.']);
    $p['publisher_cdn_mode']=$action;
   }
   $s->update(['publisher_profile'=>$p]);
   PlatformAudit::create(['user_id'=>$this->isAdmin()?Auth::guard('platform')->id():Auth::id(),'action'=>'website.cdn_'.$action,'subject_type'=>'Website','subject_id'=>$s->id,'details'=>['hostname'=>$host?:null,'mode'=>$p['publisher_cdn_mode']??null]]);
   DB::afterCommit(fn()=>PublicFeed::invalidate($s->id));
  });
  $notice=match($action){
   'prepare'=>'DNS challenge created. Configure the hostname and HTTPS before activating.',
   'activate'=>'DNS ownership verified; custom delivery enabled. Test actual image delivery and switch back if routing is not ready.',
   default=>'Delivery preferences saved.'
  };
  return ($this->isAdmin()?redirect()->route('platform.publisherCdn.index',$site->id):redirect()->route('publisher.cdn.index'))->with('notice',$notice);
 }
}
