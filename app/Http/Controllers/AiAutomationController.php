<?php
namespace App\Http\Controllers;
use App\Editorial\{Access,AiAutomation};
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class AiAutomationController{
 public function index(Access $access){
  $access->requirePermission('ai.automation');$site=app(CurrentSite::class)->get();
  return view('admin.ai-automation',['site'=>$site,'features'=>AiAutomation::LABELS,'limits'=>\App\Editorial\AiLimits::forSite($site),'usage'=>['daily_attempts'=>\App\Editorial\AiLimits::attemptsToday()->count(),'daily_tokens'=>\App\Editorial\AiGeneration::dailyTokens(),'translation_daily_limit'=>\App\Editorial\AiLimits::attemptsToday()->where('kind','translation')->count(),'daily_thumbnails'=>\App\Editorial\AiLimits::attemptsToday()->where('kind','thumbnail')->count()]]);
 }
 public function save(Request $r,Access $access){
  $access->requirePermission('ai.automation');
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
