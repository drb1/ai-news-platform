<?php
namespace App\Http\Controllers;
use App\Editorial\OwnerAccounts;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Validation\ValidationException;
final class PublisherPasswordController {
 public function form(){return view('admin.change-password');}
 public function save(Request $r,OwnerAccounts $accounts){
  $d=$r->validate(['current_password'=>'required|string|max:1024','password'=>'required|string|min:16|max:72|confirmed|different:current_password']);
  $version=DB::transaction(function()use($r,$d,$accounts){
   $user=User::lockForUpdate()->findOrFail($r->user()->id);
   if($user->suspended_at||$user->password_setup_pending||!Hash::check($d['current_password'],$user->password)||(int)$r->session()->get('publisher_session_version',0)!==(int)$user->session_version)throw ValidationException::withMessages(['current_password'=>'Current password is invalid or your session expired.']);
   $user->forceFill(['password'=>$d['password'],'must_change_password'=>false])->save();$accounts->revoke($user);return $user->session_version;
  });
  $r->session()->regenerate();$r->session()->put('publisher_session_version',$version);
  return redirect()->route('admin.index')->with('notice','Password changed successfully.');
 }
}
