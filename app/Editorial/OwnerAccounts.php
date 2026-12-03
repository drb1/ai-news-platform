<?php
namespace App\Editorial;
use App\Models\{User,Website,Organisation,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Mail,Password,Log};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class OwnerAccounts {
 public static function rules(bool $required=false):array{
  return ['owner_name'=>($required?'required':'nullable|required_with:owner_email|required_if:password_setup,manual').'|string|max:255','owner_email'=>($required?'required':'nullable|required_with:owner_name|required_if:password_setup,manual').'|email|max:254|unique:users,email','password_setup'=>'nullable|in:manual,email','password'=>'nullable|required_if:password_setup,manual|prohibited_unless:password_setup,manual|string|min:16|max:72|confirmed'];
 }
 public function create(Website $site,array $data):User{
  $manual=($data['password_setup']??'email')==='manual';
  $owner=User::create(['name'=>$data['owner_name'],'email'=>$data['owner_email'],'password'=>$manual?$data['password']:Str::random(64),'role'=>'editor']);
  $owner->forceFill(['must_change_password'=>$manual,'password_setup_pending'=>!$manual])->save();
  $site->members()->attach($owner->id,['role'=>'owner']);
  return $owner;
 }
 public function audit(string $action,Website $site,User $owner):void{
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>'User','subject_id'=>$owner->id,'details'=>['website_id'=>$site->id,'organisation_id'=>$site->organisation_id]]);
 }
 public function revoke(User $owner):void{
  $owner->forceFill(['session_version'=>$owner->session_version+1,'remember_token'=>Str::random(60)])->save();
  Password::broker('users')->deleteToken($owner);
  if(config('session.driver')==='database')DB::connection(config('session.connection'))->table(config('session.table','sessions'))->where('user_id',$owner->id)->delete();
 }
 public function sendSetup(Website $site,User $owner):bool{
  if(!$site->active||$owner->suspended_at||in_array(config('mail.default'),['log','array',null],true))return false;
  try{
   $status=Password::broker('users')->sendResetLink(['email'=>$owner->email],function($user,$token)use($site){
    $url='https://'.$site->domain.'/reset-password/'.rawurlencode($token).'?'.http_build_query(['email'=>$user->email]);
    Mail::raw("Set or reset your publisher password using this link within 60 minutes:\n".$url."\nIf you did not expect this, contact the platform operator.",fn($m)=>$m->to($user->email)->subject('Set your publisher password'));
   });
   return $status===Password::RESET_LINK_SENT;
  }catch(\Throwable $e){Log::warning('Publisher setup email unavailable',['website_id'=>$site->id,'exception'=>get_class($e)]);return false;}
 }
}
