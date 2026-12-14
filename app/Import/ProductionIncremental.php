<?php
namespace App\Import;

use App\Models\{Category,Licence,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Explicit operator-only, insert-only production WordPress reconciliation. */
final class ProductionIncremental{
 public static function assertTarget(Website $site,int $owner):void{
  if(!app()->runningInConsole()||config('lnn.deployment_role')!=='production'||config('remote.mode')||$site->remote_server_id||!$site->active||($site->website_type??'news')!=='news')
   throw new RuntimeException('Production incremental imports require an active local news website and a CLI operator.');
  if(!$site->members()->where('users.id',$owner)->wherePivot('role','owner')->whereNull('users.suspended_at')->exists())
   throw new RuntimeException('An active target website owner is required.');
  $lic=Licence::where('organisation_id',$site->organisation_id)->with('plan')->first();
  if(!$lic||!$lic->isActive()||!in_array('cms',$lic->plan?->features??[],true))throw new RuntimeException('An active CMS licence is required.');
 }
 public static function options(Website $site,int $owner,?string $confirm,int $baseline,?string $fallback):array{
  self::assertTarget($site,$owner);
  if($confirm!==$site->domain||$baseline<1||!is_string($fallback)||$fallback===''||strlen($fallback)>100)
   throw new RuntimeException('Confirm the exact target domain, original source high-water ID and an existing fallback category.');
  app(CurrentSite::class)->run($site,function()use($fallback){if(!Category::where('slug',$fallback)->exists())throw new RuntimeException('Fallback category must already exist on the target website.');});
  return ['domain'=>$site->domain,'baseline'=>$baseline,'fallback'=>$fallback];
 }
 private static function resolve(string $slug):?Category{
  $category=Category::where('slug',$slug)->first();
  if($category)return $category;
  $redirect=DB::table('category_retirements')->where('website_id',app(CurrentSite::class)->id())->where('slug',$slug)->value('redirect_slug');
  return $redirect?Category::where('slug',$redirect)->first():null;
 }
 /** No new categories. Retired slugs may resolve only to a recorded surviving category. */
 public static function categories(array $row,string $fallback):array{
  $primary=self::resolve($row['category_slug']);
  $issues=[];
  if(!$primary){
   $primary=Category::where('slug',$fallback)->first();
   if(!$primary)throw new RuntimeException('The reviewed fallback category is no longer available.');
   $issues[]='Primary WordPress category needs review: '.$row['category_slug'];
  }
  $additional=[];
  foreach(WordPressCategories::terms($row['legacy_data']??[]) as $slug=>$names){
   $cat=self::resolve($slug);
   if(!$cat){$issues[]='Unmapped WordPress category: '.$slug;continue;}
   if($cat->id!==$primary->id)$additional[(int)$cat->id]=(int)$cat->id;
  }
  if(count($additional)>30)$issues[]='Additional category limit exceeded.';
  return ['primary'=>$primary,'additional'=>array_slice(array_values($additional),0,30),'issues'=>array_values(array_unique($issues))];
 }
}
