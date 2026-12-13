<?php
namespace App\Commercial;
use App\Models\{Organisation,Website,Licence,Plan,Category};
use App\Tenancy\{CurrentSite,PlatformDomains};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shared central publisher creation. Caller owns transaction and authorization. */
final class PublisherProvisioning{
 public function newSite(Organisation $org,string $name,string $domain):Website {
  $site=Website::create(['organisation_id'=>$org->id,'name'=>$name,'domain'=>$domain,'active'=>false,'domain_token'=>bin2hex(random_bytes(24)),'domain_verified_at'=>PlatformDomains::managed($domain)?now():null]);
  app(CurrentSite::class)->run($site,fn()=>Category::create(['slug'=>'news','name_ne'=>'समाचार','name_en'=>'News']));
  return $site;
 }
 public function create(array $d,Plan $plan,?object $remote,?array $quote,?object $package,?array $offer,bool $hasLogo,bool $pending=false):array{
   $org=Organisation::create(['name'=>$d['name'],'slug'=>$d['slug']]);
   $lic=Licence::create(['organisation_id'=>$org->id,'plan_id'=>$plan->id,'kind'=>$d['kind'],'status'=>$pending?'suspended':'active','starts_at'=>now(),'ends_at'=>$d['kind']==='subscription'?$d['ends_at']:null,'ai_mode'=>$d['ai_service']??'disabled']);
   if(($d['ai_service']??'disabled')==='gateway')DB::table('publisher_ai_policies')->insert(['organisation_id'=>$org->id,'daily_units'=>$d['daily_units']??0,'monthly_units'=>$d['monthly_units']??0,'created_at'=>now(),'updated_at'=>now()]);
   $site=$this->newSite($org,$d['name'],$d['domain']);
   $type=$d['website_type']??'news';
   if(!isset(\App\Cms\WebsiteTypes::LABELS[$type])||($type!=='news'&&($remote||config('remote.mode'))))throw ValidationException::withMessages(['website_type'=>'Non-news website workspaces currently require central hosting.']);
   $site->update(['website_type'=>$type]);
   if($remote)$site->update(['remote_server_id'=>$remote->id]);
   else if(!empty($d['media_storage_mode']))$site->update(['publisher_profile'=>array_replace($site->publisher_profile??[],['media_storage_mode'=>$d['media_storage_mode']])]);
   if($quote){
    $profile=$site->publisher_profile??[];$profile['onboarding_offer']=$quote;
    if($package){
     DB::table('hosting_contracts')->insert(['publisher_site_id'=>$site->id,'hosting_package_id'=>$package->id,'monthly_price_pence'=>$package->price_pence,'storage_warning_gib'=>$package->storage_warning_gib,'storage_policy'=>$package->storage_policy,'billing_interval'=>$offer['hosting_billing_interval'],'next_bill_on'=>$offer['hosting_start_on']??null,'created_at'=>now(),'updated_at'=>now()]);
     if($package->storage_warning_gib!==null)$profile['storage_warning_gib']=(int)$package->storage_warning_gib;
     $profile=\App\Hosting\StoragePolicy::apply($profile,$package->storage_policy);
     if(($profile['hosting_storage_policy']['type']??null)==='cloud'&&$hasLogo)throw ValidationException::withMessages(['logo_upload'=>'Connect the cloud media bucket after creating the publisher, then upload the logo.']);
    }
    $site->update(['publisher_profile'=>$profile]);
   }
   return [$org,$lic,$site];
 }
}
