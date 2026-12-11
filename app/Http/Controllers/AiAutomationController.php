<?php
namespace App\Http\Controllers;
use App\Editorial\{Access,AiAutomation};
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AiAutomationController{
 public function index(Access $access){
  $access->requireOwner();$site=app(CurrentSite::class)->get();
  return view('admin.ai-automation',['site'=>$site,'features'=>AiAutomation::LABELS]);
 }
 public function save(Request $r,Access $access){
  $access->requireOwner();
  $rules=[];foreach(AiAutomation::LABELS as $kind=>$label)$rules['automation.'.$kind]='required|boolean';
  $d=$r->validate($rules);
  DB::transaction(function()use($d){
   $site=Website::lockForUpdate()->findOrFail(app(CurrentSite::class)->id());
   $settings=[];foreach(AiAutomation::LABELS as $kind=>$label)$settings[$kind]=(bool)$d['automation'][$kind];
   $site->forceFill(['ai_automation'=>$settings])->save();
  });
  return back()->with('notice','AI automation preferences saved. Existing queued work is not cancelled.');
 }
}
