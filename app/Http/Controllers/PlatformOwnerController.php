<?php
namespace App\Http\Controllers;
use App\Editorial\OwnerAccounts;
use App\Models\{Organisation,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlatformOwnerController {
 public function create(Request $r,Organisation $organisation,int $website,OwnerAccounts $accounts){
  $d=$r->validate(OwnerAccounts::rules(true));
  [$site,$owner]=DB::transaction(function()use($organisation,$website,$d,$accounts){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);
   $site=$org->websites()->findOrFail($website);
   if($site->members()->wherePivot('role','owner')->exists())throw ValidationException::withMessages(['owner_email'=>'This website already has an owner.']);
   $lic=$org->licence()->with('plan')->lockForUpdate()->firstOrFail();
   $count=DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('websites.organisation_id',$org->id)->count();
   if(!$lic->isActive()||$count>=$lic->plan->editor_limit)throw ValidationException::withMessages(['owner_email'=>'Licence inactive or editor seat limit reached.']);
   $owner=$accounts->create($site,$d);$accounts->audit('owner.created',$site,$owner);return [$site,$owner];
  });
  $notice='Owner created.';
  if($owner->password_setup_pending){$sent=$accounts->sendSetup($site,$owner);$notice.=$sent?' Setup email sent.':' Setup email pending: activate the website and configure SMTP, then resend.';}
  return back()->with('notice',$notice);
 }
 public function manage(Request $r,Organisation $organisation,int $website,int $owner,OwnerAccounts $accounts){
  $d=$r->validate(['action'=>'required|in:password,email,revoke,suspend,restore','password'=>'nullable|required_if:action,password|prohibited_unless:action,password|string|min:16|max:72|confirmed']);
  [$site,$user]=DB::transaction(function()use($organisation,$website,$owner,$d,$accounts){
   $site=$organisation->websites()->findOrFail($website);
   $member=$site->members()->wherePivot('role','owner')->where('users.id',$owner)->firstOrFail();
   $user=User::lockForUpdate()->findOrFail($member->id);
   abort_if($user->role==='platform_admin',403);
   switch($d['action']){
    case 'password':$user->forceFill(['password'=>$d['password'],'must_change_password'=>true,'password_setup_pending'=>false])->save();$accounts->revoke($user);break;
    case 'suspend':$user->forceFill(['suspended_at'=>now()])->save();$accounts->revoke($user);break;
    case 'restore':$user->forceFill(['suspended_at'=>null])->save();$accounts->revoke($user);break;
    case 'revoke':$accounts->revoke($user);break;
   }
   if($d['action']!=='email')$accounts->audit('owner.'.$d['action'],$site,$user);
   return [$site,$user];
  });
  if($d['action']==='email'){
   $sent=$accounts->sendSetup($site,$user);
   $accounts->audit($sent?'owner.setup_email_sent':'owner.setup_email_unavailable',$site,$user);
   return back()->with('notice',$sent?'Password setup email sent.':'Email not sent. Verify website activation, SMTP, suspension status or reset-email cooldown.');
  }
  return back()->with('notice','Owner account updated. Previous sessions revoked.');
 }
}
