<?php
namespace App\Http\Controllers;
use App\Editorial\{Access,PublisherPageContent};
use App\Models\{Article,Category};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class PublisherToolsController{
 public function management(Access $access){$access->requireOwner();return view('admin.website-management');}
 public function profile(Access $access){$access->requireOwner();return view('admin.publisher-profile',['site'=>app(CurrentSite::class)->get()]);}
 public function saveProfile(Request $r,Access $access){
  $access->requireOwner();$data=$r->validate(['publisher_name'=>'sometimes|required|string|max:150','publisher_tagline'=>'nullable|string|max:255','legal_name'=>'nullable|string|max:255','registration_number'=>'nullable|string|max:100','contact_phone'=>'nullable|string|max:60','contact_address'=>'nullable|string|max:1000','timezone'=>'sometimes|required|timezone','profile_formats'=>['nullable','array:'.implode(',',PublisherPageContent::FIELDS)],'profile_formats.*'=>'required|in:plain,html','footer_description_ne'=>'nullable|string|max:4000','footer_description_en'=>'nullable|string|max:4000','privacy_ne'=>'nullable|string|max:12000','privacy_en'=>'nullable|string|max:12000','terms_ne'=>'nullable|string|max:12000','terms_en'=>'nullable|string|max:12000','about_ne'=>'nullable|string|max:12000','about_en'=>'nullable|string|max:12000','team_ne'=>'nullable|string|max:8000','team_en'=>'nullable|string|max:8000','contact_email'=>'nullable|email|max:254','contact_ne'=>'nullable|string|max:4000','contact_en'=>'nullable|string|max:4000','auto_translation'=>'nullable|boolean','translation_daily_limit'=>'required|integer|min:1|max:20']);
  $site=app(CurrentSite::class)->get();$site->update(['name'=>$data['publisher_name']??$site->name,'tagline'=>array_key_exists('publisher_tagline',$data)?$data['publisher_tagline']:$site->tagline,'publisher_profile'=>PublisherPageContent::merge($site->publisher_profile??[],collect($data)->except(['publisher_name','publisher_tagline','auto_translation','translation_daily_limit'])->all()),'auto_translation'=>$r->boolean('auto_translation'),'translation_daily_limit'=>$data['translation_daily_limit']]);return back()->with('notice','Publisher profile and translation settings saved.');
 }
 public function shorts(Access $access){$access->requirePermission('shorts.manage');return view('admin.shorts',['shorts'=>Article::shorts()->select(['id','title','status','youtube_id'])->latest('id')->paginate(24),'categories'=>Category::orderBy('name_en')->get(['id','name_ne','name_en']),'selectedMedia'=>is_scalar(old('media_asset_id'))&&ctype_digit((string)old('media_asset_id'))?\App\Models\MediaAsset::whereKey((int)old('media_asset_id'))->first(['id','name']):null]);}
 public function saveShort(Request $r,Access $access){
  $access->requirePermission('shorts.manage');if($access->custom()&&!$access->can('articles.ai'))abort_if($r->boolean('generate_thumbnail'),403);$data=$r->validate(['source_language'=>'sometimes|required|in:ne,en','title'=>'required|string|max:250','body'=>'required|string','youtube_id'=>'required|regex:/^[A-Za-z0-9_-]{11}$/D','category_id'=>['required',Rule::exists('categories','id')->where('website_id',app(CurrentSite::class)->id())],'status'=>'required|in:draft,review,published','generate_thumbnail'=>'nullable|boolean','media_asset_id'=>['nullable',Rule::exists('media_assets','id')->where('website_id',app(CurrentSite::class)->id())]]);
  $generate=!empty($data['generate_thumbnail']);unset($data['generate_thumbnail']);if($generate)$data['status']='draft';
  $media=isset($data['media_asset_id'])?\App\Models\MediaAsset::findOrFail($data['media_asset_id']):null;unset($data['media_asset_id']);
  $article=DB::transaction(function()use($data,$r,$media){$a=Article::create($data+['user_id'=>$r->user()->id,'slug'=>'short-'.strtolower(Str::random(14)),'body_format'=>'plain','is_short'=>true,'revision'=>1,'published_at'=>$data['status']==='published'?now():null,'image_path'=>$media?->path,'image_credit'=>$media?->credit]);app(\App\Editorial\Workflow::class)->record($a,null,$r->user()->id,'short_created');return $a;});
  if($generate){try{$notice=app(\App\Editorial\AiGeneration::class)->enqueue($article,'thumbnail');return redirect()->route('publisher.shorts.edit',$article)->with('notice','Short saved as draft. '.$notice);}catch(\Throwable){return redirect()->route('publisher.shorts.edit',$article)->withErrors(['ai'=>'Short saved as draft. Thumbnail generation unavailable; retry in AI Studio.']);}}
  return redirect()->route('publisher.shorts.edit',$article)->with('notice','Short saved. Use AI Studio to generate a vertical thumbnail.');
 }
 public function page(string $page){abort_unless(in_array($page,['about','team','contact','privacy','terms'],true),404);$profile=app(CurrentSite::class)->get()->publisher_profile??[];return view('themes.publisher-page',compact('page','profile'));}
}