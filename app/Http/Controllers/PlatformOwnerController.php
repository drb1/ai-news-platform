<?php
namespace App\Http\Controllers;
use App\Editorial\OwnerAccounts;
use App\Models\{Organisation,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

final class PlatformOwnerController {
 public function create(Request $r,Organisation $organisation,int $website,OwnerAccounts $accounts){
  $r->merge(['owner_email'=>strtolower(trim((string)$r->input('owner_email')))]);
  $rules=OwnerAccounts::rules(true);
  if(!config('remote.mode'))$rules['owner_email']=str_replace('|unique:users,email','',$rules['owner_email']);
  $d=$r->validate($rules);
  [$site,$owner]=DB::transaction(function()use($organisation,$website,$d,$accounts){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);
   $site=$org->websites()->findOrFail($website);
   if($site->members()->wherePivot('role','owner')->exists())throw ValidationException::withMessages(['owner_email'=>'This website already has an owner.']);
   $lic=$org->licence()->with('plan')->lockForUpdate()->firstOrFail();
   $count=DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('websites.organisation_id',$org->id)->count();
   if(!$lic->isActive()||$count>=$lic->plan->editor_limit)throw ValidationException::withMessages(['owner_email'=>'Licence inactive or editor seat limit reached.']);
   if(!config('remote.mode')&&!$site->remote_server_id){
    $commercial=app(\App\Commercial\PublisherCustomerAccounts::class);
    $customer=$commercial->assign($site,$d['owner_name'],$d['owner_email']);
    $owner=$commercial->createOwner($site,$d,$customer);
   }else $owner=$accounts->create($site,$d);
   $accounts->audit('owner.created',$site,$owner);return [$site,$owner];
  });
  $notice='Owner created. For central hosting, the matching customer account is linked; use the customer dashboard to open the newsroom.';
  if($owner->password_setup_pending){$sent=$accounts->sendSetup($site,$owner);$notice.=$sent?' Setup email sent.':' Setup email pending: activate the website and configure SMTP, then resend.';}
  return redirect()->route('platform.organisation',$organisation)->with('notice',$notice);
 }
 public function linkCustomer(Request $r,Organisation $organisation,int $website,int $owner){
  abort_if(config('remote.mode'),404);
  $r->validate(['confirmed'=>'accepted']);
  DB::transaction(function()use($organisation,$website,$owner){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);
   $site=$org->websites()->whereNull('remote_server_id')->findOrFail($website);
   $member=$site->members()->wherePivot('role','owner')->where('users.id',$owner)->whereNull('users.suspended_at')->firstOrFail();
   app(\App\Commercial\PublisherCustomerAccounts::class)->linkExisting($site,$member);
  },3);
  return redirect()->route('platform.organisation',$organisation)->with('notice','Existing owner linked to the matching customer account. No website or newsroom credentials were changed. New accounts must verify their email.');
 }
 public function editProfile(Request $r,Organisation $organisation,int $website,int $owner,OwnerAccounts $accounts){
  $site=$organisation->websites()->findOrFail($website);
  $member=$site->members()->wherePivot('role','owner')->where('users.id',$owner)->firstOrFail();
  try{
   $r->merge(['owner_email'=>mb_strtolower(trim((string)$r->input('owner_email')))]);
   $d=$r->validate(['owner_name'=>'required|string|max:255','owner_email'=>['required','email','max:254',Rule::unique('users','email')->ignore($member->id)]]);
   [$user,$changed]=DB::transaction(function()use($organisation,$website,$owner,$d,$accounts){
    $site=$organisation->websites()->lockForUpdate()->findOrFail($website);
    $member=$site->members()->wherePivot('role','owner')->where('users.id',$owner)->firstOrFail();
    $user=User::lockForUpdate()->findOrFail($member->id);
    abort_if($user->role==='platform_admin',403);
    if(DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('website_members.user_id',$user->id)->where('websites.organisation_id','!=',$organisation->id)->exists())throw ValidationException::withMessages(['owner_email'=>'This identity is shared with another publisher; account details cannot be changed here.']);
    if(User::whereRaw('LOWER(email) = ?',[$d['owner_email']])->where('id','!=',$user->id)->exists())throw ValidationException::withMessages(['owner_email'=>'This email address is already in use.']);
    $changed=$user->email!==$d['owner_email'];
    if($changed){
     if(!config('remote.mode')&&($linked=app(\App\Commercial\PublisherCustomerAccounts::class)->linked($site))&&strtolower($linked->email)===strtolower($user->email)){
      app(\App\Commercial\PublisherCustomerAccounts::class)->correctUnverifiedEmail($site,$linked,$d['owner_name'],$d['owner_email']);
     }
     // Invalidate old-email tokens before changing the identity. Do not allow the previous mailbox/password to retain access.
     $accounts->revoke($user);
     $user->forceFill(['email'=>$d['owner_email'],'password'=>Str::random(64),'password_setup_pending'=>true,'must_change_password'=>false]);
    }
    $user->name=$d['owner_name'];$user->save();
    $accounts->audit($changed?'owner.email_changed':'owner.name_changed',$site,$user);
    return [$user,$changed];
   });
  }catch(ValidationException $error){
   // A branding image GET can replace the session's previous URL; never redirect a failed edit to it.
   $r->session()->flash('owner_profile_edit',$website.':'.$owner);
   throw $error->redirectTo(route('platform.organisation',$organisation));
  }
  if(!$changed)return redirect()->route('platform.organisation',$organisation)->with('notice','Owner information saved.');
  $sent=$accounts->sendSetup($site,$user);
  $accounts->audit($sent?'owner.setup_email_sent':'owner.setup_email_unavailable',$site,$user);
  return redirect()->route('platform.organisation',$organisation)->with('notice',$sent?'Owner email changed. Old sessions revoked and setup email sent to the new address.':'Owner email changed. Old sessions revoked; use Send setup email or Set temporary password to restore access.');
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
   return redirect()->route('platform.organisation',$organisation)->with('notice',$sent?'Password setup email sent.':'Email not sent. Verify website activation, SMTP, suspension status or reset-email cooldown.');
  }
  return redirect()->route('platform.organisation',$organisation)->with('notice','Owner account updated. Previous sessions revoked.');
 }
}
