<?php
namespace Database\Seeders;
use App\Models\{Category,Organisation,Website,Plan,Licence};use App\Tenancy\CurrentSite;use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
 public function run():void {
  // Preserve legacy local/test fixtures, never automatically create a founder in a platform installation.
  if(app()->environment('production')||\App\Tenancy\PlatformDomains::publicHost()!==''){$this->call(PlatformSeeder::class);return;}
  if(strtolower((string)parse_url(config('app.url'),PHP_URL_HOST))===strtolower((string)config('lnn.platform_host','localhost')))throw new \RuntimeException('Publisher APP_URL and PLATFORM_ADMIN_HOST must differ.');
  $features=['cms','ai.editor','ai.summary','ai.translation','ai.audio','ai.categorise','ai.seo','ai.duplicate','ai.factcheck','ai.social','ai.embedding','ai.moderation'];
  $plan=Plan::firstOrCreate(['code'=>'founder'],['name'=>'Founder','features'=>$features,'website_limit'=>1,'editor_limit'=>10]);
  $plan->update(['features'=>array_values(array_unique(array_merge($plan->features??[],$features)))]);
  $org=Organisation::firstOrCreate(['slug'=>'london-nepal-news'],['name'=>'London Nepal News']);
  $site=Website::firstOrCreate(['domain'=>parse_url(config('app.url'),PHP_URL_HOST)?:'localhost'],['organisation_id'=>$org->id,'name'=>'London Nepal News','tagline'=>'समुदायको आवाज']);
  if($site->organisation_id!==$org->id)throw new \RuntimeException('Domain already assigned.');
  Licence::firstOrCreate(['organisation_id'=>$org->id],['plan_id'=>$plan->id,'kind'=>'complimentary','status'=>'active','starts_at'=>now(),'ai_mode'=>'platform']);
  app(CurrentSite::class)->run($site,function(){foreach([['uk','बेलायत','UK'],['nepal','नेपाल','Nepal'],['australia','अस्ट्रेलिया','Australia'],['community','समुदाय','Community'],['politics','राजनीति','Politics'],['entertainment','मनोरञ्जन','Entertainment'],['health','स्वास्थ्य','Health'],['interviews','अन्तर्वार्ता','Interviews']] as [$slug,$ne,$en])Category::firstOrCreate(['slug'=>$slug],['name_ne'=>$ne,'name_en'=>$en]);});
 }
}
