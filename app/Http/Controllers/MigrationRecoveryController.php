<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Import\MigrationRecovery;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;

final class MigrationRecoveryController{
 public function index(Request $r,Access $access,MigrationRecovery $recovery){
  $access->requireOwner();$d=$r->validate(['filter'=>'nullable|in:all,media,manual','page'=>'nullable|integer|min:1|max:10000']);
  $filter=$d['filter']??'all';$page=(int)($d['page']??1);$counts=['all'=>0,'media'=>0,'manual'=>0];$rows=[];$total=0;
  foreach($recovery->held() as $a){$eligible=$recovery->eligible($a);$kind=$eligible?'media':'manual';$counts['all']++;$counts[$kind]++;
   if($filter!=='all'&&$filter!==$kind)continue;$total++;if($total<=($page-1)*50||count($rows)>=50)continue;
   $rows[]=['article'=>$a,'issues'=>$recovery->issues($a),'eligible'=>$eligible];}
  return response()->view('admin.migration-recovery',compact('filter','page','counts','rows','total'))->header('Cache-Control','private, no-store');
 }
 public function approve(Request $r,Access $access,MigrationRecovery $recovery){
  $access->requireOwner();try{$d=$r->validate(['items'=>'required|array|min:1|max:50','items.*'=>'required|regex:/^[1-9][0-9]*:[1-9][0-9]*$/D','confirm'=>'accepted','publish'=>'nullable|boolean']);}
  catch(\Illuminate\Validation\ValidationException $e){throw $e->redirectTo(route('publisher.wordpress.recovery',['filter'=>'media']));}
  $done=0;$skipped=0;foreach(array_unique($d['items']) as $item){[$id,$revision]=array_map('intval',explode(':',$item));if($recovery->approve($id,$revision,$r->user()->id,$r->boolean('publish')))$done++;else $skipped++;}
  return redirect()->route('publisher.wordpress.recovery',['filter'=>'media'])->with('notice',"$done reviewed; $skipped skipped (changed, ineligible or unavailable).");
 }
 public function placeholder(Request $r,Access $access){
  $access->requireOwner();try{$d=$r->validate(['asset_id'=>'nullable|integer|min:1']);}
  catch(\Illuminate\Validation\ValidationException $e){throw $e->redirectTo(route('publisher.wordpress.recovery'));}$site=app(CurrentSite::class)->get();
  $id=$d['asset_id']??null;
  if($id){$asset=\App\Models\MediaAsset::findOrFail($id);abort_unless(\App\Editorial\MediaObjects::exists($asset->path),422,'Select an existing media image.');}
  $profile=$site->publisher_profile??[];$profile['recovery_placeholder_asset_id']=$id?(int)$id:null;$site->update(['publisher_profile'=>$profile]);
  return redirect()->route('publisher.wordpress.recovery')->with('notice','Default story placeholder updated.');
 }
 public function placeholderImage(){
  $id=app(CurrentSite::class)->get()->publisher_profile['recovery_placeholder_asset_id']??null;
  $asset=$id?\App\Models\MediaAsset::find($id):null;abort_unless($asset&&\App\Editorial\MediaObjects::exists($asset->path),404);
  return response()->file(\Illuminate\Support\Facades\Storage::disk('local')->path(app(\App\Editorial\NewsImage::class)->path($asset->path)),['Content-Type'=>'image/webp','Cache-Control'=>'public, no-cache','X-Content-Type-Options'=>'nosniff']);
 }
 public function report(Access $access,MigrationRecovery $recovery){
  $access->requireOwner();$site=app(CurrentSite::class)->get();
  return response()->streamDownload(function()use($site,$recovery){app(CurrentSite::class)->run($site,function()use($recovery){
   $out=fopen('php://output','wb');fputcsv($out,['Legacy ID','Title','Eligible for media approval','Issues'],',','"','');
   foreach($recovery->held() as $a){$cells=[$a->legacy_id,$a->title,$recovery->eligible($a)?'Yes':'No',implode('; ',$recovery->issues($a))];
    fputcsv($out,array_map(fn($v)=>is_string($v)&&preg_match('/^[\s]*[=+\-@\t\r\n]/u',$v)?"'".$v:$v,$cells),',','"','');}
   fclose($out);
  });},'migration-recovery.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
}
