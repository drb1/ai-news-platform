<?php
namespace App\Http\Controllers;
use App\Models\{Article,Category,AiOutput};use App\Services\NewsAi;use Illuminate\Http\Request;use Illuminate\Support\Facades\{Cache,DB,Storage,Log};use Illuminate\Support\Str;use Throwable;
class NewsroomController {
 public function index(){return view('admin.index',['articles'=>Article::with('category')->latest('updated_at')->paginate(20),'counts'=>['all'=>Article::count(),'draft'=>Article::where('status','draft')->count(),'published'=>Article::visible()->count()]]);}
 public function create(){return view('admin.edit',['article'=>new Article,'categories'=>Category::all(),'outputs'=>collect()]);}
 public function store(Request $r){$data=$this->validated($r);$data['user_id']=$r->user()->id;$data['slug']=Str::slug($data['title'])?:'news';$data['slug']=substr($data['slug'],0,150).'-'.strtolower(Str::random(10));$article=Article::create($data);return redirect()->route('admin.edit',$article)->with('notice','Article saved.');}
 public function edit(Article $article){return view('admin.edit',['article'=>$article,'categories'=>Category::all(),'outputs'=>$article->outputs()->where('source_hash',$article->sourceHash())->get()->keyBy('kind')]);}
 public function update(Request $r,Article $article){$data=$this->validated($r);DB::transaction(function()use($data,$article,$r){$current=Article::lockForUpdate()->findOrFail($article->id);abort_if($r->input('revision')!==$current->updated_at->format('Y-m-d H:i:s.u'),409,'Article has changed; reload before saving.');if($data['status']==='published'&&$current->published_at)$data['published_at']=$current->published_at;if(!$r->hasFile('image'))unset($data['image_path']);$current->update($data);});return redirect()->route('admin.edit',$article)->with('notice','Article saved. AI outputs for older text are hidden.');}
 private function validated(Request $r): array {
  $d=$r->validate(['title'=>'required|string|max:250','body'=>'required|string|max:20000','category_id'=>['required',\Illuminate\Validation\Rule::exists('categories','id')->where('website_id',app(\App\Tenancy\CurrentSite::class)->id())],'status'=>'required|in:draft,published','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120','image_credit'=>'nullable|string|max:255','featured'=>'nullable|boolean']);
  $d['featured']=$r->boolean('featured');$d['published_at']=$d['status']==='published'?now():null;unset($d['image']);if($r->hasFile('image'))$d['image_path']=$r->file('image')->store('sites/'.app(\App\Tenancy\CurrentSite::class)->id().'/articles','local');return $d;
 }
 public function generate(Article $article,string $kind,NewsAi $ai){
  $licence=app(\App\Billing\Entitlements::class)->requireAi($kind);$hash=$article->sourceHash();$lock=Cache::lock('lnn-ai:'.app(\App\Tenancy\CurrentSite::class)->id().':'.$article->id.':'.$kind,150);if(!$lock->get())return back()->withErrors(['ai'=>'Generation already in progress.']);$payload=null;
  try {
   if($article->outputs()->where(['kind'=>$kind,'source_hash'=>$hash])->exists())return back()->with('notice','This revision already has an AI result.');
   $usage=\App\Models\AiUsage::create(['article_id'=>$article->id,'kind'=>$kind,'source_hash'=>$hash,'status'=>'started','input_chars'=>mb_strlen($article->title.$article->body),'billing_mode'=>$licence->ai_mode]);
   if($licence->ai_mode==='prepaid')app(\App\Billing\Credits::class)->reserve($licence->organisation_id,$kind,'usage:'.$usage->id);
   $payload=$ai->generate($article,$kind);$usage->update(['status'=>'generated']);
   DB::transaction(function()use($article,$kind,$hash,$payload){$fresh=Article::lockForUpdate()->findOrFail($article->id);if($fresh->sourceHash()!==$hash)throw new \RuntimeException('Article changed during generation.');$fresh->outputs()->create(['kind'=>$kind,'source_hash'=>$hash,'payload'=>$payload]);});
   return back()->with('notice','AI result generated. Review it before approval.');
  }catch(\Illuminate\Validation\ValidationException $e){if(isset($usage))$usage->update(['status'=>'failed']);return back()->withErrors($e->errors());}catch(Throwable $e){if(isset($usage))$usage->update(['status'=>'failed']);if($kind==='audio'&&isset($payload['path']))Storage::disk('local')->delete($payload['path']);Log::warning('AI generation failed',['article_id'=>$article->id,'kind'=>$kind,'exception_type'=>get_class($e)]);return back()->withErrors(['ai'=>'Generation failed. Check provider configuration, limits and article length; no result was approved.']);}finally{$lock->release();}
 }
 public function approve(Article $article,AiOutput $output){abort_if($output->kind==='editor',422,'Copyedit suggestions must be applied manually.');$this->review($article,$output,true);return back()->with('notice','Result approved. It will be visible only for the current published revision.');}
 public function revoke(Article $article,AiOutput $output){$this->review($article,$output,false);return back()->with('notice','Approval removed.');}
 private function review(Article $article,AiOutput $output,bool $approve):void{DB::transaction(function()use($article,$output,$approve){$fresh=Article::lockForUpdate()->findOrFail($article->id);$result=$fresh->outputs()->findOrFail($output->id);abort_unless($result->source_hash===$fresh->sourceHash(),409);$result->update(['approved_at'=>$approve?now():null]);});}
 public function previewImage(Article $article){$path=$article->image_path;abort_unless($path&&Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function previewAudio(Article $article,AiOutput $output){abort_unless($output->article_id===$article->id&&$output->kind==='audio'&&$output->source_hash===$article->sourceHash(),404);$path=$output->payload['path'];abort_unless(Storage::disk('local')->exists($path),404);return response()->file(Storage::disk('local')->path($path),['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-store']);}
}
