<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{Category,MediaAsset,Advertisement,User,Organisation,Licence};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class EditorialController {
 public function categories(Request $r,Access $access){
  $access->requirePermission('categories.manage');$q=trim($r->validate(['q'=>'nullable|string|max:100'])['q']??'');
  $categories=Category::when($q!=='',fn($b)=>$b->where(fn($c)=>$c->where('slug','like','%'.$q.'%')->orWhere('name_ne','like','%'.$q.'%')->orWhere('name_en','like','%'.$q.'%')))->orderBy('name_en')->paginate(30)->withQueryString();
  foreach($categories as $cat)$cat->articles_count=\App\Models\Article::inCategory((int)$cat->id)->count();
  return view('admin.categories',compact('categories','q'));
 }
 public function deleteCategory(Request $r,Category $category,Access $access){
  $access->requirePermission('categories.delete');
  $r->validate(['confirm_slug'=>['required','string',Rule::in([$category->slug])]]);
  DB::transaction(function()use($category){
   \App\Models\Website::lockForUpdate()->findOrFail(app(CurrentSite::class)->id());
   $cat=Category::lockForUpdate()->findOrFail($category->id);$id=(int)$cat->id;
   $fail=fn($message)=>throw ValidationException::withMessages(['category'=>$message]);
   if(\App\Models\Article::inCategory($id)->exists())$fail('This category is assigned to articles. Remove or change those assignments before deleting it.');
   if(\App\Models\ArticleRevision::where(fn($q)=>$q->where('snapshot->category_id',$id)->orWhereJsonContains('snapshot->additional_category_ids',$id))->exists())$fail('This category is retained by article revision history and cannot be deleted.');
   $design=\App\Models\WebsiteDesign::first();
   foreach([$design?->draft??[],$design?->published??[]] as $d){
    $refs=array_merge($d['menu']??[],array_values($d['province_categories']??[]),array_column($d['sections']??[],'category_id'),array_column($d['homepage_blocks']??[],'category_id'));
    if(in_array($id,array_map('intval',$refs),true))$fail('Remove this category from draft and published website layouts before deleting it.');
   }
   $cat->delete();
  },3);
  return redirect()->route('editorial.categories')->with('notice','Unused category deleted. No articles or media were removed.');
 }
 public function saveCategory(Request $r,Access $access,?Category $category=null){
  $access->requirePermission('categories.manage');$site=app(CurrentSite::class)->id();
  $d=$r->validate(['slug'=>['required','regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D','max:100',Rule::unique('categories','slug')->where('website_id',$site)->ignore($category?->id)],'name_ne'=>'required|string|max:150','name_en'=>'required|string|max:150']);
  if($category?->exists){if($category->slug!==$d['slug']&&\App\Models\Article::inCategory((int)$category->id)->exists())throw ValidationException::withMessages(['slug'=>'Keep the URL slug of a category that already has articles.']);$category->update($d);}else Category::create($d);
  return back()->with('notice','Category saved.');
 }
 public function media(Request $r,Access $access){$access->requirePermission('media.manage');$d=$r->validate(['q'=>'nullable|string|max:100']);$q=trim($d['q']??'');return view('admin.media',['assets'=>MediaAsset::when($q!=='',fn($b)=>$b->where(fn($c)=>$c->where('name','like','%'.$q.'%')->orWhere('credit','like','%'.$q.'%')->orWhere('alt_text','like','%'.$q.'%')))->latest('id')->paginate(24)->withQueryString(),'q'=>$q]);}
 public function updateMedia(Request $r,MediaAsset $asset,Access $access){$access->requirePermission('media.manage');$asset->update($r->validate(['name'=>'required|string|max:200','alt_text'=>'nullable|string|max:255','credit'=>'nullable|string|max:255']));return back()->with('notice','Media details updated.');}
 public function downloadMedia(MediaAsset $asset,Access $access){$access->requirePermission('media.manage');return \App\Editorial\MediaObjects::response($asset->path,['Cache-Control'=>'private, no-store'],true);}
 public function upload(Request $r,Access $access){
  $access->requirePermission('media.manage');$d=$r->validate(['image'=>'required|image|mimes:jpg,jpeg,png,webp,gif|max:10240','name'=>'required|string|max:200','alt_text'=>'nullable|string|max:255','credit'=>'nullable|string|max:255']);
  $path=\App\Editorial\MediaObjects::upload($r->file('image'),'library');abort_unless($path,500,'Upload failed.');
  unset($d['image']);try{$asset=MediaAsset::create($d+['path'=>$path,'user_id'=>$r->user()->id]);}catch(\Throwable $e){\App\Editorial\MediaObjects::delete($path);throw $e;}
  $notice='Image uploaded to the private media library.';
  if($r->expectsJson()){$r->session()->flash('notice',$notice);return response()->json(['uploaded'=>true,'asset_id'=>$asset->id,'redirect'=>route('editorial.media',[],false),'message'=>$notice],201);}
  return back()->with('notice',$notice);
 }
 public function mediaImage(MediaAsset $asset,Access $access){abort_unless($access->publisher()||$access->can('media.manage')||($access->custom()&&($access->can('notices.manage')||$access->can('cms.content'))),403);if($asset->videoMime())return \App\Editorial\AdCreative::videoResponse($asset);if(($width=\App\Editorial\AdminImagePreview::requestedWidth())!==null)return app(\App\Editorial\AdminImagePreview::class)->response($asset->path,$width);return \App\Editorial\MediaObjects::response($asset->path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function ads(Request $r,Access $access){
  $access->requirePermission('ads.manage');
  $filter=$r->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:running,scheduled,paused,expired','placement'=>'nullable|string|max:50']);
  $q=trim($filter['q']??'');$status=$filter['status']??'';$placement=$filter['placement']??'';
  $design=app(\App\Themes\Design::class);
  $placements=\App\Themes\HomepageBuilder::campaignPlacements($design);
  $enabled=app(\App\Editorial\PublicAdvertisements::class)->enabledSlots($design->current());
  $filterPlacements=$placements;
  foreach(Advertisement::query()->select(['id','placement','additional_placements'])->lazyById(100) as $campaign)foreach($campaign->placementKeys() as $slot)$filterPlacements[$slot]??='Retired placement — '.$slot;
  $now=now();
  $totals=Advertisement::query()->toBase()->selectRaw("COUNT(CASE WHEN active = ? THEN 1 END) AS paused, COUNT(CASE WHEN active = ? AND ends_at <= ? THEN 1 END) AS expired, COUNT(CASE WHEN active = ? AND starts_at > ? AND (ends_at IS NULL OR ends_at > ?) THEN 1 END) AS scheduled, COUNT(CASE WHEN active = ? AND starts_at <= ? AND (ends_at IS NULL OR ends_at > ?) THEN 1 END) AS running, COALESCE(SUM(impressions),0) AS impressions, COALESCE(SUM(clicks),0) AS clicks",[false,true,$now,true,$now,$now,true,$now,$now])->first();
  $stats=array_intersect_key((array)$totals,array_flip(['running','scheduled','paused','expired']));
  $ads=Advertisement::with('media:id,name,website_id,path,updated_at')->filterCampaignStatus($status)->when($placement!=='',fn($b)=>$b->inPlacements([$placement]))->when($q!=='',fn($b)=>$b->where(fn($c)=>$c->where('name','like','%'.$q.'%')->orWhere('advertiser','like','%'.$q.'%')->orWhere('contract_reference','like','%'.$q.'%')))->latest('id')->paginate(25)->withQueryString();
  $optimisations=[];foreach($ads as $ad)if(!array_key_exists($ad->media_asset_id,$optimisations))$optimisations[$ad->media_asset_id]=\App\Editorial\AdOptimisation::status($ad->media);
  return response()->view('admin.ads',compact('ads','filterPlacements','enabled','stats','totals','q','status','placement','optimisations'))->header('Cache-Control','private, no-store');
 }
 public function adForm(Access $access,?Advertisement $ad=null){
  $access->requirePermission('ads.manage');
  $design=app(\App\Themes\Design::class);
  $placements=\App\Themes\HomepageBuilder::campaignPlacements($design);
  $enabled=app(\App\Editorial\PublicAdvertisements::class)->enabledSlots($design->current());
  if(!$ad?->exists)$ad=null;
  $selectedId=old('media_asset_id',$ad?->media_asset_id);
  $selected=is_scalar($selectedId)&&ctype_digit((string)$selectedId)?MediaAsset::find($selectedId):null;
  $optimisation=\App\Editorial\AdOptimisation::status($selected);
  return response()->view('admin.ad-campaign',compact('ad','placements','enabled','selected','optimisation'))->header('Cache-Control','private, no-store');
 }
 public function editorMedia(Request $r,Access $access){
  abort_unless($access->publisher()||$access->can('media.manage')||($access->custom()&&($access->can('notices.manage')||$access->can('cms.content'))),403);
  $d=$r->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1|max:10000','ids'=>'nullable|array|list|max:50','ids.*'=>'integer|min:1|distinct']);
  $query=MediaAsset::images()->select(['id','name','alt_text']);
  if(isset($d['ids'])){
   $rows=$query->whereIn('id',$d['ids'])->get();$more=false;
  }else{
   $q=trim($d['q']??'');
   $page=$query->when($q!=='',fn($b)=>$b->where('name','like','%'.$q.'%'))->orderByDesc('id')->simplePaginate(20);
   $rows=$page->getCollection();$more=$page->hasMorePages();
  }
  return response()->json(['items'=>$rows->map(fn($asset)=>['id'=>$asset->id,'name'=>$asset->name,'alt_text'=>$asset->alt_text,'url'=>route('editorial.media.image',$asset,false)])->values(),'more'=>$more])->header('Cache-Control','private, no-store');
 }
 public function adMedia(Request $r,Access $access){
  $access->requirePermission('ads.manage');
  $d=$r->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1|max:10000']);
  $q=trim($d['q']??'');
  $rows=MediaAsset::query()->when($q!=='',fn($b)=>$b->where('name','like','%'.$q.'%'))->orderByDesc('id')->simplePaginate(20,['id','name','path']);
  return response()->json(['items'=>$rows->getCollection()->map(fn($asset)=>['id'=>$asset->id,'name'=>$asset->name,'type'=>$asset->videoMime()?'video':'image','url'=>route('editorial.ads.creative',$asset,false)])->values(),'more'=>$rows->hasMorePages()])->header('Cache-Control','private, no-store');
 }
 public function adCreative(MediaAsset $asset,Access $access){
  $access->requirePermission('ads.manage');
  if($asset->videoMime())return \App\Editorial\AdCreative::videoResponse($asset);
  return \App\Editorial\MediaObjects::response($asset->path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function toggleAd(Request $r,Access $access,Advertisement $ad){
  $access->requirePermission('ads.manage');$r->validate(['active'=>'required|boolean']);$ad->update(['active'=>$r->boolean('active')]);
  return back()->with('notice',$ad->active?'Campaign enabled. It will appear in its assigned placement during its scheduled dates.':'Campaign paused.');
 }
 public function saveAd(Request $r,Access $access,?Advertisement $ad=null){
  $access->requirePermission('ads.manage');
  $allowed=array_unique(array_merge(array_keys(\App\Themes\HomepageBuilder::campaignPlacements(app(\App\Themes\Design::class))),$ad?->exists?$ad->placementKeys():[]));
  // Existing API clients may still submit one legacy placement.
  if(!$r->has('placements')&&is_string($r->input('placement')))$r->merge(['placements'=>[$r->input('placement')]]);
  $upload=$r->file('creative_upload');
  $video=$upload instanceof \Illuminate\Http\UploadedFile && $upload->isValid() && array_key_exists($upload->getMimeType(),\App\Editorial\AdCreative::VIDEO_TYPES);
  $creativeRules=$video?'nullable|file|mimetypes:video/mp4,video/webm|max:'.\App\Editorial\AdCreative::VIDEO_MAX_KB:'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:10240|dimensions:max_width=4096,max_height=4096';
  $d=$r->validate(['name'=>'required|string|max:200','placements'=>'required|array|list|min:1|max:60','placements.*'=>['required','string','distinct',Rule::in($allowed)],'media_asset_id'=>['nullable','required_without:creative_upload',Rule::exists('media_assets','id')->where('website_id',app(CurrentSite::class)->id())],'creative_upload'=>$creativeRules,'destination'=>'required|url:https|max:2048','starts_at'=>'required|date','ends_at'=>'nullable|date|after:starts_at','active'=>'nullable|boolean','advertiser'=>'nullable|string|max:200','contract_currency'=>'nullable|in:GBP,NPR,USD,EUR,AUD|required_with:contract_minor','contract_minor'=>'nullable|integer|min:0|max:1000000000|required_with:contract_currency','contract_reference'=>'nullable|string|max:100']);
  $d['placement']=$d['placements'][0];$d['additional_placements']=array_slice($d['placements'],1);unset($d['placements']);
  $d['active']=$r->boolean('active');unset($d['creative_upload']);$path=null;
  if($r->hasFile('creative_upload'))$path=\App\Editorial\AdCreative::upload($r->file('creative_upload'));
  try{
   DB::transaction(function()use($d,$path,$ad,$r){
    if($path){$asset=MediaAsset::create(['user_id'=>$r->user()->id,'name'=>$d['name'],'alt_text'=>$d['name'],'path'=>$path]);$d['media_asset_id']=$asset->id;}
    if($ad?->exists)$ad->update($d);else Advertisement::create($d);
   },3);
  }catch(\Throwable $e){if($path)\App\Editorial\MediaObjects::delete($path);throw $e;}
  return redirect()->route('editorial.ads')->with('notice','Advertisement saved.');
 }
 public function retryAdOptimisation(Access $access,Advertisement $ad){
  $access->requirePermission('ads.manage');$asset=$ad->media;abort_unless($asset,404);
  $result=\App\Editorial\AdOptimisation::retry($asset);
  return back()->with('notice',match($result){'existing'=>'Creative is already optimised.','busy'=>'Optimisation is currently running.','queued'=>'Creative queued for optimisation.','video'=>'Video originals do not require image optimisation.',default=>'Optimisation request received.'});
 }
 public function adImage(Advertisement $advertisement){
  $ad=Advertisement::visible()->with('media')->findOrFail($advertisement->id);
  $query=request()->query->all();abort_if(array_diff(array_keys($query),['w']),404);
  $width=$query['w']??null;abort_unless($width===null||is_string($width),404);
  return \App\Editorial\CommercialMedia::response($ad,$width);
 }
 public function staff(Access $access){$access->requireOwner();return view('admin.staff',['members'=>app(CurrentSite::class)->get()->members()->orderBy('name')->get(),'roles'=>app(\App\Editorial\EditorialRoles::class)->roles(app(CurrentSite::class)->id())]);}
 public function addStaff(Request $r,Access $access){
  $access->requireOwner();$site=app(CurrentSite::class)->get();
  $v=Validator::make($r->only('name','email','password','role'),['name'=>'required|string|max:200','email'=>'required|email|max:255','password'=>'required|string|min:16|max:72','role'=>'required|string|max:20']);
  if($v->fails())return back()->withErrors($v);$d=$v->validated();
  DB::transaction(function()use($site,$d){
   Organisation::lockForUpdate()->findOrFail($site->organisation_id);\App\Models\Website::whereKey($site->id)->lockForUpdate()->firstOrFail();
   if(!app(\App\Editorial\EditorialRoles::class)->assignable($site->id,$d['role']))throw ValidationException::withMessages(['role'=>'Choose an available newsroom role.']);
   $lic=Licence::where('organisation_id',$site->organisation_id)->lockForUpdate()->firstOrFail();
   abort_unless($lic->isActive(),403);
   $count=DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('websites.organisation_id',$site->organisation_id)->count();
   if($count>=$lic->plan->editor_limit)throw ValidationException::withMessages(['role'=>'Organisation seat limit reached.']);
   if(User::whereRaw('LOWER(email) = ?', [mb_strtolower($d['email'])])->exists())throw ValidationException::withMessages(['email'=>'This account already exists. Use Add existing staff account below; their password and identity will remain unchanged.']);
   $u=User::create(['name'=>$d['name'],'email'=>$d['email'],'password'=>$d['password'],'role'=>'editor']);$site->members()->attach($u->id,['role'=>$d['role']]);
  },3);
  return back()->with('notice','Staff account created. Share credentials securely outside the platform.');
 }
 public function attachStaff(Request $r,Access $access){
  $access->requireOwner();$site=app(CurrentSite::class)->get();
  $d=$r->validate(['email'=>'required|email|max:255','role'=>'required|string|max:20','confirmed'=>'accepted']);
  DB::transaction(function()use($site,$d,$access){
   Organisation::lockForUpdate()->findOrFail($site->organisation_id);\App\Models\Website::whereKey($site->id)->lockForUpdate()->firstOrFail();
   $access->requireOwner();
   if(!app(\App\Editorial\EditorialRoles::class)->assignable($site->id,$d['role']))throw ValidationException::withMessages(['role'=>'Choose an available newsroom role.']);
   $users=User::whereRaw('LOWER(email) = ?', [mb_strtolower($d['email'])])->lockForUpdate()->get();
   $u=$users->count()===1?$users->first():null;
   if(!$u||$u->role!=='editor'||$u->suspended_at||$u->password_setup_pending||$u->must_change_password)
    throw ValidationException::withMessages(['email'=>'This account cannot be added. Check the email or contact the account holder to finish setup.']);
   if($site->members()->where('users.id',$u->id)->exists())throw ValidationException::withMessages(['email'=>'This member is already assigned. Manage or restore their access in Members.']);
   $lic=Licence::where('organisation_id',$site->organisation_id)->lockForUpdate()->firstOrFail();abort_unless($lic->isActive(),403);
   $count=DB::table('website_members')->join('websites','websites.id','=','website_members.website_id')->where('websites.organisation_id',$site->organisation_id)->count();
   if($count>=$lic->plan->editor_limit)throw ValidationException::withMessages(['role'=>'Organisation seat limit reached.']);
   // Grant access only to this publisher. Do not reset the existing identity, password or other memberships.
   $site->members()->attach($u->id,['role'=>$d['role']]);
  },3);
  return back()->with('notice','Existing staff account added. Ask the member to sign in using their existing credentials.');
 }
 public function deleteStaff(Request $r,Access $access,int $member){
  $access->requireOwner();$r->validate(['confirmed'=>'accepted']);$site=app(CurrentSite::class)->get();
  DB::transaction(function()use($site,$member,$access){
   Organisation::lockForUpdate()->findOrFail($site->organisation_id);\App\Models\Website::whereKey($site->id)->lockForUpdate()->firstOrFail();
   $access->requireOwner();
   $u=$site->members()->where('users.id',$member)->firstOrFail();
   abort_if($u->pivot->role==='owner'||$u->id===auth()->id(),403);
   $site->members()->detach($member);
  },3);
  return back()->with('notice','Member removed from this newsroom. Their account and editorial history are retained.');
 }
 public function staffRole(Request $r,Access $access,int $member){
  $access->requireOwner();$d=$r->validate(['role'=>'required|string|max:20']);$site=app(CurrentSite::class)->get();
  DB::transaction(function()use($site,$member,$d){
   Organisation::lockForUpdate()->findOrFail($site->organisation_id);\App\Models\Website::whereKey($site->id)->lockForUpdate()->firstOrFail();
   if(!in_array($d['role'],['remove','suspended'],true)&&!app(\App\Editorial\EditorialRoles::class)->assignable($site->id,$d['role']))throw ValidationException::withMessages(['role'=>'Choose an available newsroom role.']);
   $u=$site->members()->where('users.id',$member)->firstOrFail();
   abort_if($u->pivot->role==='owner'||$u->id===auth()->id(),403);
   if($d['role']==='remove')$site->members()->detach($member);else $site->members()->updateExistingPivot($member,['role'=>$d['role']]);
  });
  return back()->with('notice','Staff access updated.');
 }
}
