<?php
namespace App\Http\Controllers;
use App\Models\{Article,Category,AiOutput};use App\Services\NewsAi;use Illuminate\Http\Request;use Illuminate\Support\Facades\{Cache,DB,Storage,Log};use Illuminate\Support\Str;use Throwable;
class NewsroomController {
 private function access():\App\Editorial\Access{return app(\App\Editorial\Access::class);}
 public function index(Request $r){
  $q=Article::query();if(!$this->access()->publisher())$q->where('user_id',$r->user()->id);
  $counts=['all'=>(clone $q)->count()];foreach(['draft','review','scheduled','published','archived'] as $s)$counts[$s]=(clone $q)->where('status',$s)->count();
  $status=(string)$r->query('status','');$search=trim((string)$r->query('q',''));$category=$r->integer('category');
  if(in_array($status,['draft','review','scheduled','published','archived'],true))$q->where('status',$status);
  if($search!=='')$q->where('title','like','%'.$search.'%');
  if($category>0)$q->where('category_id',$category);
  return view('admin.index',['articles'=>$q->with(['category','user'])->latest('updated_at')->paginate(20)->withQueryString(),'counts'=>$counts,'categories'=>Category::orderBy('name_en')->get()]);
 }
 private function form(Article $article){
  return view('admin.edit',['article'=>$article,'categories'=>Category::orderBy('name_en')->get(),'outputs'=>$article->exists&&$this->access()->publisher()?$article->outputs()->where('source_hash',$article->sourceHash())->get()->keyBy('kind'):collect(),'assets'=>$this->access()->publisher()?\App\Models\MediaAsset::orderBy('name')->get():collect(),'canPublish'=>$this->access()->publisher(),'authors'=>$this->access()->publisher()?app(\App\Tenancy\CurrentSite::class)->get()->members()->orderBy('name')->get(['users.id','users.name']):collect(),'events'=>$article->exists?$article->events()->with('actor')->latest('id')->limit(20)->get():collect()]);
 }
 public function create(){return $this->form(new Article);}
 public function store(Request $r){
  $data=$this->validated($r);$data['user_id']=$r->user()->id;$data['slug']=substr(Str::slug($data['title'])?:'news',0,150).'-'.strtolower(Str::random(10));$data['revision']=1;
  $uploaded=[];
  try{$article=DB::transaction(function()use($data,$r,&$uploaded){$a=Article::create($this->assignCategory($this->storeImages($data,$r,$uploaded)));app(\App\Editorial\Workflow::class)->record($a,null,$r->user()->id,'created');return $a;});}
  catch(Throwable $e){Storage::disk('local')->delete($uploaded);throw $e;}
  return redirect()->route('admin.edit',$article)->with('notice','Article saved.');
 }
 public function edit(Article $article){$this->access()->editable($article);return $this->form($article);}
 public function update(Request $r,Article $article){
  $this->access()->editable($article);$data=$this->validated($r);
  $uploaded=[];
  try{DB::transaction(function()use($data,$article,$r,&$uploaded){
   $current=Article::lockForUpdate()->findOrFail($article->id);$this->access()->editable($current);
   abort_if((string)$r->input('revision')!==(string)$current->revision,409,'Article has changed; reload before saving.');
   $old=$current->status;if($data['status']==='published'&&$old==='published'&&$current->published_at)$data['published_at']=$current->published_at;
   $data['revision']=$current->revision+1;$current->update($this->assignCategory($this->storeImages($data,$r,$uploaded)));
   app(\App\Editorial\Workflow::class)->record($current,$old,$r->user()->id,'saved');
  });}catch(Throwable $e){Storage::disk('local')->delete($uploaded);throw $e;}
  return redirect()->route('admin.edit',$article)->with('notice','Article saved. AI outputs for older text are hidden.');
 }
 private function validated(Request $r):array{
  $can=$this->access()->publisher();$statuses=$can?'draft,review,scheduled,published,archived':'draft,review';
  $d=$r->validate(['title'=>'required|string|max:250','body'=>'required|string|max:20000','body_format'=>'nullable|in:plain,markdown,html','author_name'=>'nullable|string|max:150','new_category_name'=>'nullable|string|max:150','new_category_english'=>'nullable|required_with:new_category_name|string|max:150','category_id'=>['nullable','required_without:new_category_name',\Illuminate\Validation\Rule::exists('categories','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'status'=>'required|in:'.$statuses,'scheduled_at'=>'exclude_unless:status,scheduled|required|date|after:now','seo_description'=>'nullable|string|max:320','youtube_id'=>'nullable|regex:/^[A-Za-z0-9_-]{11}$/D','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120','media_asset_id'=>['nullable',\Illuminate\Validation\Rule::exists('media_assets','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'image_credit'=>'nullable|string|max:255','featured'=>'nullable|boolean','inline_media'=>'nullable|array:0,1,2,3|max:4','inline_media.*'=>'array:asset_id,file,after,caption,caption_en,credit,alt_text','inline_media.*.file'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120','inline_media.*.credit'=>'nullable|string|max:255','inline_media.*.alt_text'=>'nullable|string|max:255','inline_media.*.asset_id'=>['nullable',\Illuminate\Validation\Rule::exists('media_assets','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'inline_media.*.after'=>'required_with:inline_media.*.asset_id,inline_media.*.file|nullable|integer|min:1|max:100','inline_media.*.caption'=>'nullable|string|max:255','inline_media.*.caption_en'=>'nullable|string|max:255']);
  if(!$can){abort_if(!empty($d['inline_media']),403);unset($d['inline_media']);}
  $d['body_format']=$d['body_format']??'plain';
  if(!$can){abort_if(!empty($d['new_category_name']),403);unset($d['author_name']);}
  if($d['body_format']==='html'){$d['body']=\App\Editorial\ArticleText::sanitize($d['body']);if(trim(\App\Editorial\ArticleText::plain($d['body'],'html'))==='')throw \Illuminate\Validation\ValidationException::withMessages(['body'=>'Article body is required.']);}if($can)$d['featured']=$r->boolean('featured');else unset($d['featured'],$d['image_credit']);$d['published_at']=$d['status']==='published'?now():null;$d['scheduled_at']=$d['status']==='scheduled'?$d['scheduled_at']:null;
  if(!$can&&(!empty($d['media_asset_id'])||$r->hasFile('image')))abort(403);
  if(!empty($d['media_asset_id'])){$asset=\App\Models\MediaAsset::findOrFail($d['media_asset_id']);$d['image_path']=$asset->path;if(empty($d['image_credit']))$d['image_credit']=$asset->credit;}
  unset($d['image'],$d['media_asset_id']);
  return $d;
 }
 private function storeImages(array $data,Request $r,array &$uploaded):array{
  $site=app(\App\Tenancy\CurrentSite::class)->id();
  if($r->hasFile('image')){
   $path=$r->file('image')->store('sites/'.$site.'/articles','local');abort_unless($path,500,'Upload failed.');$uploaded[]=$path;$data['image_path']=$path;
  }
  if(array_key_exists('inline_media',$data)){
   $media=[];
   foreach($data['inline_media']??[] as $row){
    $assetId=$row['asset_id']??null;
    if(!empty($row['file'])){
     $file=$row['file'];$path=$file->store('sites/'.$site.'/library','local');abort_unless($path,500,'Inline image upload failed.');$uploaded[]=$path;
     $asset=\App\Models\MediaAsset::create(['user_id'=>$r->user()->id,'path'=>$path,'name'=>mb_substr(pathinfo($file->getClientOriginalName(),PATHINFO_FILENAME)?:'Article image',0,200),'credit'=>$row['credit']??null,'alt_text'=>$row['alt_text']??null]);
     $assetId=$asset->id;
    }
    if(!$assetId)continue;
    $media[]=['asset_id'=>(int)$assetId,'after'=>(int)$row['after'],'caption'=>$row['caption']??null,'caption_en'=>$row['caption_en']??null];
   }
   $data['inline_media']=$media;
  }
  return $data;
 }
 private function assignCategory(array $data):array{
  if(!empty($data['new_category_name'])){
   \App\Models\Website::lockForUpdate()->findOrFail(app(\App\Tenancy\CurrentSite::class)->id());
   $category=Category::where('name_ne',$data['new_category_name'])->where('name_en',$data['new_category_english'])->first();
   if(!$category){$slug=substr(Str::slug($data['new_category_english'])?:'category',0,80);if(Category::where('slug',$slug)->exists())$slug.='-'.strtolower(Str::random(8));$category=Category::create(['slug'=>$slug,'name_ne'=>$data['new_category_name'],'name_en'=>$data['new_category_english']]);}
   $data['category_id']=$category->id;
  }
  unset($data['new_category_name'],$data['new_category_english']);return $data;
 }
 public function generate(Article $article,string $kind,NewsAi $ai){
  $this->access()->requirePublisher();
  if($article->is_demo&&(!\App\Editorial\DemoNews::allowed()||!config('lnn.demo_ai_enabled')))return back()->withErrors(['ai'=>'Demo AI is restricted to local development. Set DEMO_AI_ENABLED=true to test with configured provider credentials.']);
  try{$licence=app(\App\Billing\Entitlements::class)->requireAi($kind);}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){return back()->withErrors(['ai'=>'AI is not available for this licence or billing mode. Check Billing & AI settings.']);}$hash=$article->sourceHash();$lock=Cache::lock('lnn-ai:'.app(\App\Tenancy\CurrentSite::class)->id().':'.$article->id.':'.$kind,150);if(!$lock->get())return back()->withErrors(['ai'=>'Generation already in progress.']);$payload=null;
  try {
   if($article->outputs()->where(['kind'=>$kind,'source_hash'=>$hash])->exists())return back()->with('notice','This revision already has an AI result.');
   $usage=\App\Models\AiUsage::create(['article_id'=>$article->id,'kind'=>$kind,'source_hash'=>$hash,'status'=>'started','input_chars'=>mb_strlen($article->title.$article->body),'billing_mode'=>$licence->ai_mode]);
   if($licence->ai_mode==='prepaid')app(\App\Billing\Credits::class)->reserve($licence->organisation_id,$kind,'usage:'.$usage->id);
   $payload=$ai->generate($article,$kind,$licence);$usage->update(['status'=>'generated']);
   DB::transaction(function()use($article,$kind,$hash,$payload){$fresh=Article::lockForUpdate()->findOrFail($article->id);if($fresh->sourceHash()!==$hash)throw new \RuntimeException('Article changed during generation.');$fresh->outputs()->create(['kind'=>$kind,'source_hash'=>$hash,'payload'=>$payload]);});
   return back()->with('notice','AI result generated. Review it before approval.');
  }catch(\Illuminate\Validation\ValidationException $e){if(isset($usage))$usage->update(['status'=>'failed']);return back()->withErrors($e->errors());}catch(Throwable $e){if(isset($usage))$usage->update(['status'=>'failed']);if($kind==='audio'&&isset($payload['path']))Storage::disk('local')->delete($payload['path']);Log::warning('AI generation failed',['article_id'=>$article->id,'kind'=>$kind,'exception_type'=>get_class($e)]);return back()->withErrors(['ai'=>'Generation failed. Check provider configuration, limits and article length; no result was approved.']);}finally{$lock->release();}
 }
 public function applySuggestion(Request $r,Article $article,AiOutput $output){
  $this->access()->requirePublisher();
  DB::transaction(function()use($r,$article,$output){
   $fresh=Article::lockForUpdate()->findOrFail($article->id);$result=$fresh->outputs()->findOrFail($output->id);
   abort_unless($result->source_hash===$fresh->sourceHash(),409);abort_unless(in_array($result->kind,['categorise','seo'],true),422);
   $data=$result->kind==='categorise'?['category_id'=>Category::where('slug',$result->payload['category_slug'])->firstOrFail()->id]:['seo_description'=>mb_substr($result->payload['seo_description'],0,320)];
   $fresh->update($data+['revision'=>$fresh->revision+1]);app(\App\Editorial\Workflow::class)->record($fresh,$fresh->status,$r->user()->id,'ai_'.$result->kind.'_applied');
  });
  return back()->with('notice','Reviewed suggestion applied.');
 }
 public function approve(Article $article,AiOutput $output){$this->access()->requirePublisher();abort_unless(in_array($output->kind,['summary','translation','audio'],true),422,'Editorial suggestions are not public outputs.');$this->review($article,$output,true);return back()->with('notice','Result approved. It will be visible only for the current published revision.');}
 public function revoke(Article $article,AiOutput $output){$this->access()->requirePublisher();$this->review($article,$output,false);return back()->with('notice','Approval removed.');}
 private function review(Article $article,AiOutput $output,bool $approve):void{DB::transaction(function()use($article,$output,$approve){$fresh=Article::lockForUpdate()->findOrFail($article->id);$result=$fresh->outputs()->findOrFail($output->id);abort_unless($result->source_hash===$fresh->sourceHash(),409);$result->update(['approved_at'=>$approve?now():null]);});}
 public function previewImage(Article $article){$this->access()->article($article);$path=$article->image_path;abort_unless($path&&Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function previewAudio(Article $article,AiOutput $output){$this->access()->requirePublisher();abort_unless($output->article_id===$article->id&&$output->kind==='audio'&&$output->source_hash===$article->sourceHash(),404);$path=$output->payload['path'];abort_unless(Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-store']);}
}
