<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{Website,WebsiteDesign,Category,MediaAsset,Article};
use App\Tenancy\CurrentSite;
use App\Themes\{Design,HomepageBuilder};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\Rule;
class DesignController {
 public function index(Access $access,Design $design){
  $access->requireOwner();$record=$design->record();
  return view('admin.design',['d'=>$this->draftSettings($design,$record),'record'=>$record,'categories'=>Category::orderBy('name_en')->get(),'media'=>MediaAsset::images()->orderBy('name')->get()]);
 }
 private function draftSettings(Design $design,?WebsiteDesign $record):array{
  $d=$design->settings($record?->draft??[]);
  return $d;
 }
 public function save(Request $r,Access $access,Design $design){
  $access->requireOwner();$site=app(CurrentSite::class)->id();
  $category=Rule::exists('categories','id')->where('website_id',$site);
  $d=$r->validate(['revision'=>'required|integer|min:0','template'=>['required',Rule::in(array_keys(Design::TEMPLATES))],'name'=>'required|string|max:150','tagline'=>'nullable|string|max:255','accent'=>'required|regex:/^#[0-9a-fA-F]{6}$/D','header'=>'required|regex:/^#[0-9a-fA-F]{6}$/D','logo_id'=>['nullable',MediaAsset::imageRule($site)],'logo_shape'=>'nullable|in:original,round','logo_trim'=>'nullable|integer|min:0|max:25','logo_upload'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=4096,max_height=4096','menu_mode'=>'required|in:all,custom','menu'=>'nullable|array|max:12','menu.*'=>['nullable','integer',$category],'province_news_enabled'=>'nullable|boolean','province_categories'=>['nullable','array:'.implode(',',array_keys(\App\Themes\NepalHd::PROVINCES))],'province_categories.*'=>['nullable','integer',$category],'nepal_hd_live_url'=>'nullable|url:https|max:500','nepal_hd_epaper_url'=>'nullable|url:https|max:500','homepage_mode'=>'nullable|in:legacy,blocks','homepage_blocks'=>'nullable|array|max:'.HomepageBuilder::MAX_BLOCKS,'homepage_blocks.*.id'=>'required|regex:/^[a-f0-9]{24}$/D','homepage_blocks.*.type'=>['required',Rule::in(array_keys(HomepageBuilder::TYPES))],'homepage_blocks.*.title'=>'nullable|string|max:100','homepage_blocks.*.title_en'=>'nullable|string|max:100','homepage_blocks.*.category_id'=>['nullable','integer',$category],'homepage_blocks.*.layout'=>['nullable',Rule::in(array_diff(array_keys(Design::LAYOUTS),['shorts']))],'homepage_blocks.*.video_autoplay'=>'nullable|boolean','homepage_blocks.*.video_featured_id'=>['nullable','integer',Rule::exists('articles','id')->where('website_id',$site)],'homepage_blocks.*.placement'=>'nullable|string|max:50','sections'=>'nullable|array|max:8','sections.*.category_id'=>['nullable','integer',$category],'sections.*.layout'=>['required',Rule::in(array_keys(Design::LAYOUTS))],'sections.*.title'=>'nullable|string|max:100','sections.*.title_en'=>'nullable|string|max:100','sections.*.video_autoplay'=>'nullable|boolean','sections.*.video_featured_id'=>['nullable','integer',Rule::exists('articles','id')->where('website_id',$site)],'slots'=>'nullable|array|max:'.count(Design::SLOTS),'slots.*'=>['distinct',Rule::in(Design::SLOTS)],'reader_slots'=>'nullable|array|max:4','reader_slots.*'=>['distinct',Rule::in(Design::READER_SLOTS)],'vertical_slots'=>'nullable|array|max:'.count(Design::VERTICAL_SLOTS),'vertical_slots.*'=>['distinct',Rule::in(Design::VERTICAL_SLOTS)],'square_slots'=>'nullable|array|max:2','square_slots.*'=>['distinct',Rule::in(Design::SQUARE_SLOTS)],'category_slots'=>'nullable|array|max:5','category_slots.*'=>['distinct',Rule::in(Design::CATEGORY_SLOTS)],'footer'=>'nullable|string|max:300','show_date'=>'nullable|boolean',...array_fill_keys(array_keys(Design::ARTICLE_METADATA+Design::CARD_METADATA),'nullable|boolean'),'headline_layout'=>['nullable',Rule::in(array_keys(Design::HEADLINE_LAYOUTS))],'hero_video_mode'=>'nullable|in:latest,manual','hero_youtube_id'=>'nullable|string|regex:/^[A-Za-z0-9_-]{11}$/D']);
  $revision=(int)$d['revision'];unset($d['revision']);
  $d['homepage_mode']=$d['homepage_mode']??'legacy';
  $d['homepage_blocks']=HomepageBuilder::enabled($d)?HomepageBuilder::normalize($d['homepage_blocks']??[]):($design->record()?->draft['homepage_blocks']??[]);
  if(HomepageBuilder::enabled($d)&&!$d['homepage_blocks'])throw \Illuminate\Validation\ValidationException::withMessages(['homepage_blocks'=>'Add at least one homepage block.']);
  $d['province_news_enabled']=$r->boolean('province_news_enabled');
  $d['province_categories']=array_map('intval',array_filter($d['province_categories']??[]));
  $d['menu']=array_values(array_unique(array_map('intval',array_filter($d['menu']??[]))));
  $d['sections']=array_values(array_map(fn($s)=>['category_id'=>(int)$s['category_id'],'layout'=>$s['layout'],'title'=>$s['title']??'','title_en'=>$s['title_en']??'','video_autoplay'=>(bool)($s['video_autoplay']??true),'video_featured_id'=>isset($s['video_featured_id'])?(int)$s['video_featured_id']:null],array_filter($d['sections']??[],fn($s)=>!empty($s['category_id']))));
  $d['hero_youtube_id']=$d['hero_youtube_id']??null;$d['hero_video_mode']=$d['hero_video_mode']??'latest';$d['headline_layout']=$d['headline_layout']??'briefing';
  $d['slots']=array_values($d['slots']??[]);$d['category_slots']=array_values($d['category_slots']??[]);$d['reader_slots']=array_values($d['reader_slots']??[]);$d['square_slots']=array_values($d['square_slots']??[]);$d['vertical_slots']=array_values($d['vertical_slots']??[]);$d['show_date']=$r->boolean('show_date');foreach(Design::ARTICLE_METADATA+Design::CARD_METADATA as $key=>$label)$d[$key]=$r->boolean($key);$d['logo_id']=isset($d['logo_id'])?(int)$d['logo_id']:null;
  $d['logo_shape']=$d['logo_shape']??'original';$d['logo_trim']=(int)($d['logo_trim']??0);
  foreach(['footer','tagline'] as $k)$d[$k]=$d[$k]??'';
  $upload=$r->file('logo_upload');unset($d['logo_upload']);$path=null;
  if($upload){$path=\App\Editorial\MediaObjects::upload($upload,'library');abort_unless($path,500,'Logo upload failed.');}
  try{DB::transaction(function()use($site,$revision,$d,$design,$path,$r){
   Website::lockForUpdate()->findOrFail($site);$row=WebsiteDesign::lockForUpdate()->first();
   abort_if(($row?->revision??0)!==$revision,409,'Design changed; reload before saving.');
   if($path){$asset=MediaAsset::create(['user_id'=>$r->user()->id,'name'=>'Website logo','path'=>$path,'alt_text'=>$d['name']]);$d['logo_id']=$asset->id;}
   if(!$row)WebsiteDesign::create(['draft'=>$d,'published'=>$design->defaults(),'revision'=>1]);
   else $row->update(['draft'=>$d,'revision'=>$revision+1]);
  },3);}catch(\Throwable $e){if($path)\App\Editorial\MediaObjects::delete($path);throw $e;}
  return back()->with('notice','Draft saved. Public settings are unchanged.');
 }
 public function publish(Request $r,Access $access){return $this->transition($r,$access,true);}
 public function reset(Request $r,Access $access){return $this->transition($r,$access,false);}
 private function transition(Request $r,Access $access,bool $publish){
  $access->requireOwner();$d=$r->validate(['revision'=>'required|integer|min:1']);
  DB::transaction(function()use($d,$publish){
   Website::lockForUpdate()->findOrFail(app(CurrentSite::class)->id());$row=WebsiteDesign::lockForUpdate()->firstOrFail();
   abort_if($row->revision!==(int)$d['revision'],409,'Design changed; reload.');
   $changes=$publish?['published'=>$row->draft,'published_at'=>now()]:['draft'=>$row->published];$row->update($changes+['revision'=>$row->revision+1]);
  },3);
  return back()->with('notice',$publish?'Website design published.':'Draft reset to published settings.');
 }
 public function preview(Access $access,Design $design){
  $access->requireOwner();request()->attributes->set('design.preview.'.app(\App\Tenancy\CurrentSite::class)->id(),$design->record()?->draft??$design->defaults());
  return response()->view('home',['articles'=>Article::visible()->newsOnly()->forEdition(\App\Themes\Edition::english())->with(['category','user'])->orderByDesc('featured')->latest('published_at')->orderByDesc('id')->paginate(12),'category'=>null,'search'=>''])->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
 }
 public function logo(Design $design){return $this->logoResponse($design->current(),$design,false);}
 public function draftLogo(Access $access,Design $design){$access->requireOwner();return $this->logoResponse($design->record()?->draft??$design->defaults(),$design,true);}
 private function logoResponse(array $d,Design $design,bool $preview){
  $asset=$design->logo($d);abort_unless($asset,404);
  if(!$preview && !$design->preview() && request()->has('w')){
   $width=request()->query('w');
   abort_unless(is_string($width)&&in_array($width,array_map('strval',\App\Editorial\AdImageDelivery::LOGO_WIDTHS),true),404);
   abort_unless(\App\Editorial\MediaObjects::exists($asset->path),404);
   if($variant=\App\Editorial\AdImageDelivery::variant($asset,$width,true))return response()->file($variant,['Content-Type'=>'image/webp','Cache-Control'=>'private, no-cache','X-Content-Type-Options'=>'nosniff']);
  }
  return \App\Editorial\MediaObjects::response($asset->path,['Cache-Control'=>$preview?'private, no-store':'private, no-cache','X-Content-Type-Options'=>'nosniff']);
 }
}
