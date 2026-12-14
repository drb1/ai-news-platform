<?php
namespace App\Http\Controllers;
use App\Models\{Article,Category,AiOutput};use App\Services\NewsAi;use Illuminate\Http\Request;use Illuminate\Support\Facades\{Cache,DB,Storage,Log};use Illuminate\Support\Str;use Throwable;
class NewsroomController {
 private function access():\App\Editorial\Access{return app(\App\Editorial\Access::class);}
 public function index(Request $r){
  if(\App\Cms\WebsiteTypes::enabled(app(\App\Tenancy\CurrentSite::class)->get())&&$this->access()->can('cms.content'))return redirect()->route('cms.index');
  if(!$this->access()->canReadArticles())return view('admin.role-home');
  $filters=$r->validate(['q'=>'nullable|string|max:100','status'=>'nullable|string|max:24','language'=>'nullable|string|max:2','category'=>'nullable|integer|min:0','cursor'=>'nullable|string|max:512','page'=>'nullable|integer|min:1|max:100000']);
  $author=$this->access()->allArticles()?null:(int)$r->user()->id;
  $q=Article::newsOnly();if($author!==null)$q->where('user_id',$author);
  $counts=app(\App\Editorial\NewsroomCounters::class)->get($author);
  $language=$filters['language']??null;if(in_array($language,['en','ne'],true))$q->where('source_language',$language);
  $status=$filters['status']??'';$search=trim($filters['q']??'');$category=(int)($filters['category']??0);
  if(in_array($status,['draft','review','scheduled','published','archived'],true))$q->where('status',$status);
  if($search!=='')$q->where('title','like','%'.$search.'%');
  if($category>0)$q->inCategory($category);
  $list=$q->select(['id','category_id','user_id','title','author_name','source_language','image_path','status','scheduled_at','updated_at'])->with(['category:id,name_en','user:id,name'])->latest('updated_at')->orderByDesc('id');
  // Cursor pagination needs non-null ordered columns. Preserve old numbered links
  // and unusual legacy rows with missing timestamps instead of silently hiding them.
  $legacyPage=isset($filters['page'])&&!isset($filters['cursor']);
  $missingTimestamp=Article::where('is_short',false)->when($author!==null,fn($b)=>$b->where('user_id',$author))->whereNull('updated_at')->exists();
  if($legacyPage||$missingTimestamp){
   $articles=$list->simplePaginate(20);
  }else{
   $cursor=null;
   if(isset($filters['cursor'])){
    try{
     $cursor=\Illuminate\Pagination\Cursor::fromEncoded($filters['cursor']);
     $timestamp=$cursor?->parameter('updated_at');$id=$cursor?->parameter('id');
     if(!$cursor||!is_string($timestamp)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?$/D',$timestamp,$date)||!checkdate((int)$date[2],(int)$date[3],(int)$date[1])||!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1)throw new \UnexpectedValueException();
    }catch(\Throwable){abort(422,'Invalid article pagination cursor. Open the article list again.');}
   }
   $articles=$list->cursorPaginate(20,['*'],'cursor',$cursor);
  }
  $articles->appends(array_filter(array_intersect_key($filters,array_flip(['q','status','language','category'])),fn($v)=>$v!==null&&$v!==''));
  return view('admin.index',['articles'=>$articles,'counts'=>$counts,'categories'=>Category::orderBy('name_en')->get(['id','name_en'])]);
 }
 private function form(Article $article){
  $canPublish=$this->access()->publisher();$canAi=$canPublish&&$this->access()->can('articles.ai');$outputs=collect();$assets=collect();$authors=collect();$aiJobs=collect();
  // Load only already-referenced media. Search the remaining library on demand.
  $inlineMedia=$article->inline_media??[];
  $oldMedia=old('structured_media');if(is_string($oldMedia)){try{$decoded=json_decode($oldMedia,true,512,JSON_THROW_ON_ERROR);if(is_array($decoded)&&array_is_list($decoded))$inlineMedia=$decoded;}catch(\Throwable){}}
  elseif(is_array(old('inline_media')))$inlineMedia=old('inline_media');
  $inlineMedia=array_values(array_filter($inlineMedia,fn($m)=>is_array($m)));
  $selectedId=old('media_asset_id');
  if($canPublish){
   $ids=collect($inlineMedia)->pluck('asset_id')->push($selectedId)->filter(fn($id)=>is_scalar($id)&&ctype_digit((string)$id)&&(int)$id>0)->map(fn($id)=>(int)$id)->unique()->values();
   if($ids->isNotEmpty())$assets=\App\Models\MediaAsset::whereIn('id',$ids)->orderBy('name')->get(['id','name','alt_text']);
   $authors=app(\App\Tenancy\CurrentSite::class)->get()->members()->orderBy('name')->get(['users.id','users.name']);
   if($article->exists&&$canAi){
    $hash=$article->sourceHash();
    $currentOutputs=$article->outputs()->where('source_hash',$hash)->get();
    $outputs=$currentOutputs->keyBy('kind');
    $article->setRelation('outputs',$currentOutputs);
    $jobs=\App\Models\AiUsage::where('article_id',$article->id)->where('source_hash',$hash);
    $latest=(clone $jobs)->selectRaw('MAX(id)')->groupBy('kind');
    $aiJobs=$jobs->whereIn('id',$latest)->get()->keyBy('kind');
   }
  }
  return view('admin.edit',['article'=>$article,'categories'=>Category::orderBy('name_en')->get(['id','slug','name_ne','name_en']),'outputs'=>$outputs,'assets'=>$assets,'inlineMedia'=>$inlineMedia,'canPublish'=>$canPublish,'canAi'=>$canAi,'authors'=>$authors,'aiJobs'=>$aiJobs,'events'=>$article->exists?$article->events()->with('actor:id,name')->latest('id')->limit(20)->get():collect()]);
 }
 public function create(){return $this->form(new Article);}
 public function store(Request $r){
  $data=$this->validated($r);$data['user_id']=$r->user()->id;$data['slug']=substr(Str::slug($data['title'])?:'news',0,150).'-'.strtolower(Str::random(10));$data['revision']=1;
  $uploaded=[];
  try{$article=DB::transaction(function()use($data,$r,&$uploaded){$a=Article::create($this->assignCategory($this->storeImages($data,$r,$uploaded)));app(\App\Editorial\Workflow::class)->record($a,null,$r->user()->id,'created');return $a;});}
  catch(Throwable $e){\App\Editorial\MediaObjects::delete($uploaded);throw $e;}
  DB::table('editor_recoveries')->where(['website_id'=>app(\App\Tenancy\CurrentSite::class)->id(),'user_id'=>$r->user()->id,'article_key'=>0])->delete();
  return redirect()->route('admin.edit',$article)->with('cleared_draft',app(\App\Tenancy\CurrentSite::class)->id().':'.$r->user()->id.':new')->with('notice','Article saved.');
 }
 public function edit(Article $article){$this->access()->editable($article);if($article->isShortFormat())return redirect()->route('publisher.shorts.edit',$article);return $this->form($article);}
 public function editShort(Article $article){$this->access()->requirePublisher();abort_unless($article->isShortFormat(),404);return $this->form($article);}
 public function update(Request $r,Article $article){
  $this->access()->editable($article);$data=$this->validated($r);
  $uploaded=[];
  try{DB::transaction(function()use($data,$article,$r,&$uploaded){
   $current=Article::lockForUpdate()->findOrFail($article->id);$this->access()->editable($current);
   abort_if((string)$r->input('revision')!==(string)$current->revision,409,'Article has changed; reload before saving.');
   $editorApproval=null;
   if($r->filled('editor_approved_output')){
    $this->access()->requirePublisher();$this->access()->requirePermission('articles.ai');
    $r->validate(['editor_approved_output'=>'required|integer|min:1']);
    $editorApproval=$current->outputs()->where('kind','editor')->where('source_hash',$current->sourceHash())->whereKey($r->integer('editor_approved_output'))->lockForUpdate()->first();
    abort_unless($editorApproval,409,'Editorial suggestion changed; reload before approving.');
   }
   $old=$current->status;$previous=$current->approved('translation');$oldHash=$current->sourceHash();$oldLanguage=$current->sourceLanguage();$snapshot=$previous?['language'=>$current->targetLanguage(),'payload'=>$previous->payload,'source_hash'=>$oldHash,'approved_at'=>$previous->approved_at->toIso8601String(),'inline_media'=>$current->inline_media??[],'image_path'=>$current->image_path,'image_credit'=>$current->image_credit]:$current->retained_translation;
   if($data['status']==='published'&&($old==='published'||$current->legacy_id!==null)&&$current->published_at)$data['published_at']=$current->published_at;
   if($current->legacy_id!==null&&$current->published_at&&in_array($data['status'],['draft','review','archived'],true))$data['published_at']=$current->published_at;
   $legacy=$current->legacy_data??[];$held=!empty($legacy['migration_issues'])&&empty($legacy['migration_reviewed_at']);
   $resolved=$held&&$r->boolean('resolve_migration_review');
   if($resolved&&!$this->access()->publisher())abort(403);
   if($resolved&&str_starts_with($data['title'],'Untitled legacy article #'))throw \Illuminate\Validation\ValidationException::withMessages(['title'=>'Replace the editorial placeholder with a verified headline.']);
   if($held&&!$resolved&&!in_array($data['status'],['draft','archived'],true))throw \Illuminate\Validation\ValidationException::withMessages(['status'=>'Review and resolve the migration issues before submitting or publishing this article.']);
   if($resolved&&trim(str_replace("\xc2\xa0",' ',\App\Editorial\ArticleText::plain($data['body'],$data['body_format'])))==='')throw \Illuminate\Validation\ValidationException::withMessages(['body'=>'Recover the original article content before resolving migration review.']);
   $data['revision']=$current->revision+1;$data=$this->assignCategory($this->storeImages($data,$r,$uploaded));if(str_contains((string)($data['image_path']??$current->image_path),'/articles/ai-'))$data['image_credit']='AI-generated illustration';$current->update($data);
   if($resolved){$legacy['migration_reviewed_at']=now()->toIso8601String();$legacy['migration_reviewed_by']=$r->user()->id;$current->forceFill(['legacy_data'=>$legacy,'import_translation'=>true])->save();app(\App\Editorial\Workflow::class)->record($current,$old,$r->user()->id,'migration_review_resolved');}
   if($current->sourceHash()!==$oldHash){$current->update(['retained_translation'=>$this->access()->publisher()&&$this->access()->can('articles.ai')&&$r->boolean('retain_translation')&&$current->sourceLanguage()===$oldLanguage?$snapshot:null]);}elseif(!$r->boolean('retain_translation')&&$current->retained_translation){$current->update(['retained_translation'=>null]);}
   if($editorApproval){$editorApproval->update(['approved_at'=>now()]);app(\App\Editorial\Workflow::class)->record($current,$old,$r->user()->id,'ai_editor_approved');}
   app(\App\Editorial\Workflow::class)->record($current,$old,$r->user()->id,'saved');
  });}catch(Throwable $e){\App\Editorial\MediaObjects::delete($uploaded);throw $e;}
  DB::table('editor_recoveries')->where(['website_id'=>app(\App\Tenancy\CurrentSite::class)->id(),'user_id'=>$r->user()->id,'article_key'=>$article->id])->delete();
  return redirect()->route($article->isShortFormat()?'publisher.shorts.edit':'admin.edit',$article)->with('cleared_draft',app(\App\Tenancy\CurrentSite::class)->id().':'.$r->user()->id.':'.$article->id)->with('notice','Article saved. AI outputs for older text are hidden.');
 }
 private function validated(Request $r):array{
  $can=$this->access()->publisher();$statuses=$can?'draft,review,scheduled,published,archived':'draft,review';
  if($r->has('structured_media')){try{$media=json_decode((string)$r->input('structured_media'),true,512,JSON_THROW_ON_ERROR);if(!is_array($media)||!array_is_list($media))throw new \RuntimeException();$r->merge(['inline_media'=>$media]);}catch(\Throwable){throw \Illuminate\Validation\ValidationException::withMessages(['body'=>'Invalid inline image data.']);}}
  $d=$r->validate(['source_language'=>'sometimes|required|in:ne,en','title'=>'required|string|max:250','body'=>'required|string','body_format'=>'nullable|in:plain,markdown,html','author_name'=>'nullable|string|max:150','new_category_name'=>'nullable|string|max:150','new_category_english'=>'nullable|required_with:new_category_name|string|max:150','category_id'=>['nullable','required_without:new_category_name',\Illuminate\Validation\Rule::exists('categories','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'additional_categories_present'=>'nullable|boolean','additional_category_ids'=>'nullable|array|max:30','additional_category_ids.*'=>['required','integer','distinct',\Illuminate\Validation\Rule::exists('categories','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'status'=>'required|in:'.$statuses,'scheduled_at'=>'exclude_unless:status,scheduled|required|date|after:now','seo_description'=>'nullable|string|max:320','youtube_id'=>'nullable|regex:/^[A-Za-z0-9_-]{11}$/D','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120','media_asset_id'=>['nullable',\Illuminate\Validation\Rule::exists('media_assets','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'image_credit'=>'nullable|string|max:255','featured'=>'nullable|boolean','inline_media'=>'nullable|array','inline_media.*'=>'array:asset_id,file,after,caption,caption_en,credit,alt_text','inline_media.*.file'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120','inline_media.*.credit'=>'nullable|string|max:255','inline_media.*.alt_text'=>'nullable|string|max:255','inline_media.*.asset_id'=>['nullable',\Illuminate\Validation\Rule::exists('media_assets','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'inline_media.*.after'=>'required_with:inline_media.*.asset_id,inline_media.*.file|nullable|integer|min:0','inline_media.*.caption'=>'nullable|string|max:255','inline_media.*.caption_en'=>'nullable|string|max:255']);
  if(!$can){abort_if(!empty($d['inline_media']),403);unset($d['inline_media']);}
  $d['body_format']=$d['body_format']??'plain';
  if(!$can){abort_if(!empty($d['new_category_name']),403);unset($d['author_name']);}
  if($this->access()->custom()&&!$this->access()->can('categories.manage'))abort_if(!empty($d['new_category_name']),403);
  if($d['body_format']==='html'){$d['body']=\App\Editorial\ArticleText::sanitize($d['body']);if(trim(\App\Editorial\ArticleText::plain($d['body'],'html'))==='')throw \Illuminate\Validation\ValidationException::withMessages(['body'=>'Article body is required.']);}if($can)$d['featured']=$r->boolean('featured');else unset($d['featured'],$d['image_credit']);$d['published_at']=$d['status']==='published'?now():null;$d['scheduled_at']=$d['status']==='scheduled'?$d['scheduled_at']:null;
  if(!$can&&(!empty($d['media_asset_id'])||$r->hasFile('image')))abort(403);
  if(!empty($d['media_asset_id'])){$asset=\App\Models\MediaAsset::findOrFail($d['media_asset_id']);$d['image_path']=$asset->path;if(empty($d['image_credit']))$d['image_credit']=$asset->credit;}
  unset($d['image'],$d['media_asset_id']);
  return $d;
 }
 private function storeImages(array $data,Request $r,array &$uploaded):array{
  $site=app(\App\Tenancy\CurrentSite::class)->id();
  if($r->hasFile('image')){
   $path=\App\Editorial\MediaObjects::upload($r->file('image'),'articles');abort_unless($path,500,'Upload failed.');$uploaded[]=$path;$data['image_path']=$path;
  }
  if(array_key_exists('inline_media',$data)){
   $media=[];
   foreach($data['inline_media']??[] as $row){
    $assetId=$row['asset_id']??null;
    if(!empty($row['file'])){
     $file=$row['file'];$path=\App\Editorial\MediaObjects::upload($file,'library');abort_unless($path,500,'Inline image upload failed.');$uploaded[]=$path;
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
  if(array_key_exists('additional_category_ids',$data)||!empty($data['additional_categories_present']))$data['additional_category_ids']=array_values(array_diff(array_unique(array_map('intval',$data['additional_category_ids']??[])),[(int)($data['category_id']??0)]));
  if($this->access()->custom()&&!$this->access()->can('shorts.manage')&&!empty($data['youtube_id']))abort_if(Category::whereKey($data['category_id']??0)->whereIn('slug',['shorts','demo-shorts'])->exists(),403);
  unset($data['new_category_name'],$data['new_category_english'],$data['additional_categories_present']);return $data;
 }
 public function aiJobs(Request $r,Article $article){
  $this->access()->requirePublisher();
  $d=$r->validate(['source'=>'required|string|size:64','ids'=>'sometimes|array|max:12','ids.*'=>'integer|min:1']);
  if(!hash_equals($article->sourceHash(),$d['source']))return response()->json(['changed'=>true],409);
  $jobs=\App\Models\AiUsage::where('article_id',$article->id)->where('source_hash',$d['source']);
  $latest=(clone $jobs)->selectRaw('MAX(id)')->groupBy('kind');
  $jobs=$jobs->whereIn('id',$latest)->get();
  $outputs=$article->outputs()->where('source_hash',$d['source'])->get()->keyBy('kind');
  $result=[];
  foreach($jobs as $job){
   $out=$outputs->get($job->kind);$state=\App\Editorial\AiGeneration::effectiveStatus($job);if($out&&!in_array($state,['queued','started','failed'],true))$state='generated';
   $result[]=['id'=>$job->id,'kind'=>$job->kind,'status'=>$state,'approved'=>(bool)$out?->approved_at,'html'=>in_array($state,['queued','started'],true)?null:view('admin.ai-result',['article'=>$article,'job'=>$job,'kind'=>$job->kind,'out'=>$out])->render()];
  }
  return response()->json(['jobs'=>$result])->header('Cache-Control','private, no-store');
 }
 private function aiReply(Request $r,Article $article,string $kind,string $notice){
  if(!$r->expectsJson())return back()->with('notice',$notice);
  $article->refresh();$out=$article->outputs()->where('kind',$kind)->where('source_hash',$article->sourceHash())->first();
  $job=\App\Models\AiUsage::where('article_id',$article->id)->where('kind',$kind)->where('source_hash',$article->sourceHash())->latest('id')->first();
  $related=[];if($kind==='translation'){foreach(['audio','audio_en'] as $audioKind){$audio=$article->outputs()->where('kind',$audioKind)->where('source_hash',$article->sourceHash())->first();$audioJob=\App\Models\AiUsage::where('article_id',$article->id)->where('kind',$audioKind)->where('source_hash',$article->sourceHash())->latest('id')->first();$related[]=['kind'=>$audioKind,'approved'=>(bool)$audio?->approved_at,'generated'=>(bool)$audio,'html'=>view('admin.ai-result',['article'=>$article,'kind'=>$audioKind,'out'=>$audio,'job'=>$audioJob])->render()];}}
  return response()->json(['related'=>$related,'notice'=>$notice,'kind'=>$kind,'approved'=>(bool)$out?->approved_at,'generated'=>(bool)$out,'source'=>$article->sourceHash(),'revision'=>$article->revision,'fields'=>$article->only(['category_id','seo_description','image_credit']),'image_url'=>$article->image_path?route('admin.previewImage',$article,false).'?v='.$article->revision:null,'html'=>view('admin.ai-result',compact('article','kind','out','job'))->render()])->header('Cache-Control','private, no-store');
 }
 private function aiError(Request $r,array $errors){return $r->expectsJson()?response()->json(['message'=>collect($errors)->flatten()->first(),'errors'=>$errors],422):back()->withErrors($errors);}
 private function checkAiSource(Request $r,Article $article):void{if($r->expectsJson())abort_unless(hash_equals($article->sourceHash(),(string)$r->input('source'))&&(string)$article->revision===(string)$r->input('revision'),409,'Saved article changed. Preserve your draft and reload before applying AI actions.');}
 public function generate(Request $r,Article $article,string $kind){
  $this->access()->requirePublisher();
  $this->checkAiSource($r,$article);
  try{return $this->aiReply($r,$article,$kind,app(\App\Editorial\AiGeneration::class)->enqueue($article,$kind,$r->boolean('replace_legacy')));}
  catch(\Illuminate\Validation\ValidationException $e){return $this->aiError($r,$e->errors());}
  catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){return $this->aiError($r,['ai'=>'AI is not available for this licence or billing mode.']);}
  catch(Throwable $e){Log::warning('Could not enqueue AI generation',['article_id'=>$article->id,'exception'=>get_class($e)]);return $this->aiError($r,['ai'=>'Unable to queue generation. Check database migration and queue configuration.']);}
 }
 public function applySuggestion(Request $r,Article $article,AiOutput $output){
  $this->access()->requirePublisher();
  DB::transaction(function()use($r,$article,$output){
   $fresh=Article::lockForUpdate()->findOrFail($article->id);$this->checkAiSource($r,$fresh);$result=$fresh->outputs()->findOrFail($output->id);
   abort_unless($result->source_hash===$fresh->sourceHash(),409);abort_unless(in_array($result->kind,['categorise','seo','thumbnail'],true),422);
   if($result->kind==='thumbnail'){
    $path=$result->payload['path']??null;abort_unless(is_string($path)&&\App\Editorial\MediaObjects::exists($path),404);
    $data=['image_path'=>$path,'image_credit'=>'AI-generated illustration'];
   }else $data=$result->kind==='categorise'?['category_id'=>Category::where('slug',$result->payload['category_slug'])->firstOrFail()->id]:['seo_description'=>mb_substr($result->payload['seo_description'],0,320)];
   $fresh->update($data+['revision'=>$fresh->revision+1]);app(\App\Editorial\Workflow::class)->record($fresh,$fresh->status,$r->user()->id,'ai_'.$result->kind.'_applied');
  });
  return $this->aiReply($r,$article,$output->kind,'Reviewed suggestion applied.');
 }
 public function approve(Request $r,Article $article,AiOutput $output){$this->access()->requirePublisher();abort_unless(in_array($output->kind,['summary','translation','audio','audio_en'],true),422,'Editorial suggestions are not public outputs.');$this->checkAiSource($r,$article);$this->review($article,$output,true,$r->input('pending_version'));return $this->aiReply($r,$article,$output->kind,'Result approved. It will be visible only for the current published revision.');}
 public function revoke(Request $r,Article $article,AiOutput $output){$this->access()->requirePublisher();$this->checkAiSource($r,$article);$this->review($article,$output,false);return $this->aiReply($r,$article,$output->kind,'Approval removed.');}
 private function review(Article $article,AiOutput $output,bool $approve,?string $pendingVersion=null):void{DB::transaction(function()use($article,$output,$approve,$pendingVersion){$fresh=Article::lockForUpdate()->findOrFail($article->id);$result=$fresh->outputs()->findOrFail($output->id);abort_unless($result->source_hash===$fresh->sourceHash(),409);if($approve&&\App\Editorial\Narration::isAudio($result->kind))abort_unless(\App\Editorial\Narration::matches($fresh,$result->kind,$result->payload),409,'Narration does not match the current edition.');if($result->kind==='translation'){
    if($approve&&$result->pending_payload){abort_unless(is_string($pendingVersion)&&hash_equals(TranslationEditController::version($result),$pendingVersion),409,'The pending translation changed. Reopen the editor.');$result->payload=$result->pending_payload;$result->pending_payload=null;}
    $fresh->update(['retained_translation'=>null]);
    $targetKind=$fresh->targetLanguage()==='en'?'audio_en':'audio';$fresh->outputs()->where('kind',$targetKind)->where('source_hash',$fresh->sourceHash())->delete();
   }
   $result->approved_at=$approve?now():null;$result->auto_approval_pending=false;$result->save();});}
 public function preview(Request $r,Article $article){
  $this->access()->article($article);
  $language=$r->validate(['language'=>'nullable|in:ne,en'])['language']??$article->sourceLanguage();
  $translated=$language!==$article->sourceLanguage();
  $output=$translated?$article->outputs()->where('kind','translation')->where('source_hash',$article->sourceHash())->first():null;
  // Contributors may preview their own source article, but AI outputs remain editorial-only.
  if($translated){$this->access()->requirePublisher();$this->access()->requirePermission('articles.ai');abort_unless($output,404,'Translation is not available yet.');}
  $payload=$output?->pending_payload??$output?->payload??[];
  $title=$translated?($payload['title']??''):$article->title;
  $body=$translated?($payload['body_html']??$payload['body']??''):$article->body;
  $format=$translated?(isset($payload['body_html'])?'html':'plain'):($article->body_format??'plain');
  $summary=$translated?($payload['summary_points']??[]):($article->outputs()->where('kind','summary')->where('source_hash',$article->sourceHash())->first()?->payload['points']??[]);
  if(!$this->access()->publisher()||!$this->access()->can('articles.ai'))$summary=[];
  $hasTranslation=$this->access()->publisher()&&$this->access()->can('articles.ai')&&$article->outputs()->where('kind','translation')->where('source_hash',$article->sourceHash())->exists();
  return response()->view('admin.article-preview',compact('article','language','title','body','format','summary','hasTranslation'))->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
 }
 public function previewImage(Article $article){$this->access()->article($article);$path=$article->image_path;abort_unless($path,404);if(($width=\App\Editorial\AdminImagePreview::requestedWidth())!==null)return app(\App\Editorial\AdminImagePreview::class)->response($path,$width);return \App\Editorial\MediaObjects::response($path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function previewThumbnail(Article $article,AiOutput $output){
  $this->access()->requirePublisher();
  abort_unless((int)$output->article_id===(int)$article->id&&$output->kind==='thumbnail'&&$output->source_hash===$article->sourceHash(),404);
  $path=$output->payload['path']??null;abort_unless(is_string($path)&&\App\Editorial\MediaObjects::exists($path),404);
  return \App\Editorial\MediaObjects::response($path,['Content-Type'=>'image/jpeg','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function previewAudio(Article $article,AiOutput $output){$this->access()->requirePublisher();abort_unless($output->article_id===$article->id&&\App\Editorial\Narration::isAudio($output->kind)&&$output->source_hash===$article->sourceHash()&&\App\Editorial\Narration::matches($article,$output->kind,$output->payload),404);$path=$output->payload['path'];abort_unless(\App\Editorial\MediaObjects::exists($path),404);return \App\Editorial\MediaObjects::response($path,['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-store']);}
}
