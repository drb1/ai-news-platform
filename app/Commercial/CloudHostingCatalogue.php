<?php
namespace App\Commercial;
use App\Hosting\StoragePolicy;
use Illuminate\Support\Facades\DB;

final class CloudHostingCatalogue{
 public function seed(bool $publish=false):void{
  if(config('remote.mode'))throw new \RuntimeException('Central platform only.');
  DB::transaction(function()use($publish){
   $bundles=LaunchCatalogue::bundles();
   if($publish&&($bundles->count()!==3||$bundles->contains(fn($b)=>!str_starts_with($b['plan']->code,LaunchCatalogue::PREFIX))))throw new \RuntimeException('Activate the three current commercial plans first.');
   foreach(LaunchCatalogue::TIERS as $key=>$tier){
    $name=LaunchCatalogue::cloudHostingName($key);
    $policy=StoragePolicy::encode(['storage_type'=>'cloud','local_allowance_gib'=>0,'cloud_allowance_gib'=>$tier['storage'],'enforce_storage'=>true,'extra_cloud_pence'=>30]);
    DB::table('hosting_packages')->insertOrIgnore(['name'=>$name,'price_pence'=>$tier['hosting'],'storage_warning_gib'=>null,'storage_policy'=>$policy,'active'=>false,'created_at'=>now(),'updated_at'=>now()]);
    $row=DB::table('hosting_packages')->where('name',$name)->lockForUpdate()->first();
    if(!$row||(int)$row->price_pence!==$tier['hosting']||StoragePolicy::decode($row->storage_policy)!=StoragePolicy::decode($policy))throw new \RuntimeException('Cloud hosting terms differ from the agreed catalogue; review before activation.');
    if($publish)DB::table('hosting_packages')->where('id',$row->id)->update(['active'=>true,'updated_at'=>now()]);
   }
   if($publish){
    $bundles=LaunchCatalogue::bundles();
    if($bundles->count()!==3||$bundles->contains(fn($b)=>$b['storage_type']!=='cloud'||$b['monthly']!==LaunchCatalogue::TIERS[$b['tier']]['bundle']||$b['annual']!==LaunchCatalogue::TIERS[$b['tier']]['bundle_annual']))throw new \RuntimeException('Cloud offer totals are invalid; activation rolled back.');
   }
  },3);
 }
}
