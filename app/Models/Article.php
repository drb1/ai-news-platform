<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class Article extends Model {use \App\Tenancy\BelongsToWebsite;
 protected $hidden=['legacy_data'];
 protected $attributes=['source_language'=>'ne','is_short'=>false,'featured'=>false];
 protected $fillable=['retained_translation','source_language','category_id','additional_category_ids','user_id','slug','legacy_id','title','body','status','published_at','image_path','image_credit','featured','body_format','revision','scheduled_at','seo_description','youtube_id','author_name','is_short','inline_media'];
 protected static function booted():void{static::saving(function(Article $a){$a->current_source_hash=$a->sourceHash();});}
 public function isShortFormat():bool{return (bool)$this->is_short||$this->demo_media_type==='shorts'||($this->youtube_id&&in_array($this->category?->slug,['shorts','demo-shorts'],true));}
 public function scopeShorts(Builder $q):Builder{return $q->where(fn($b)=>$b->where('is_short',true)->orWhere('demo_media_type','shorts')->orWhere(fn($v)=>$v->whereNotNull('youtube_id')->whereHas('category',fn($c)=>$c->whereIn('slug',['shorts','demo-shorts']))));}
 public function scopeNewsOnly(Builder $q):Builder{return $q->where('is_short',false)->where(fn($b)=>$b->whereNull('demo_media_type')->orWhere('demo_media_type','<>','shorts'))->where(fn($b)=>$b->whereNull('youtube_id')->orWhereDoesntHave('category',fn($c)=>$c->whereIn('slug',['shorts','demo-shorts'])));}
 public function archivePermalink():bool{
  if(!$this->legacy_id||($this->legacy_data['source']??null)!=='wordpress')return false;
  $permalink=$this->legacy_data['permalink']??'';
  if($permalink==='')return true;
  $path=parse_url($permalink,PHP_URL_PATH);
  return is_string($path)&&rtrim($path,'/')==='/archives/'.$this->legacy_id;
 }
 public function publicUrl(bool $english=false,bool $absolute=true):string{
  if($this->archivePermalink())return route($english===($this->sourceLanguage()==='en')?'legacy':($english?'legacy.en':'legacy.ne'),['legacy'=>$this->legacy_id],$absolute);
  return route($english?'article.en':'article',['article'=>$this->slug],$absolute);
 }
 public function sourceLanguage():string{return $this->source_language==='en'?'en':'ne';}
 public function targetLanguage():string{return $this->sourceLanguage()==='en'?'ne':'en';}
 public function publicTranslation():?AiOutput{
  if($current=$this->approved('translation'))return $current;
  $old=$this->retained_translation;if(!$old||($old['language']??null)!==$this->targetLanguage())return null;
  $output=new AiOutput(['kind'=>'translation','payload'=>$old['payload'],'source_hash'=>$old['source_hash'],'approved_at'=>$old['approved_at']]);return $output;
 }
 public function retainedEdition(bool $english):bool{return $this->sourceLanguage()!==($english?'en':'ne')&&!$this->approved('translation')&&$this->publicTranslation()!==null;}
 public function editionImages(bool $english):array{return $this->retainedEdition($english)?($this->retained_translation['inline_media']??[]):($this->inline_media??[]);}
 public function editionImage(bool $english):?string{return $this->retainedEdition($english)?($this->retained_translation['image_path']??null):$this->image_path;}
 public function editionCredit(bool $english):?string{return $this->retainedEdition($english)?($this->retained_translation['image_credit']??null):$this->image_credit;}
 public function hasEdition(bool $english):bool{return $this->sourceLanguage()===($english?'en':'ne')||$this->publicTranslation()!==null;}
 public function editionTitle(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?$this->title:($this->publicTranslation()?->payload['title']??'');}
 public function editionBody(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?$this->body:($this->publicTranslation()?->payload['body_html']??$this->publicTranslation()?->payload['body']??'');}
 public function editionFormat(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?($this->body_format??'plain'):(isset($this->publicTranslation()?->payload['body_html'])?'html':'plain');}
 public function scopeForEdition(Builder $q,bool $english):Builder{
  return $q->where(fn($b)=>$b->where('articles.source_language',$english?'en':'ne')->orWhereHas('outputs',fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))->orWhereNotNull('articles.retained_translation'))
   ->with(['outputs'=>fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')]);
 }
 protected function casts(): array{return ['published_at'=>'datetime','featured'=>'boolean','scheduled_at'=>'datetime','revision'=>'integer','is_demo'=>'boolean','is_short'=>'boolean','additional_category_ids'=>'array','inline_media'=>'array','retained_translation'=>'array','legacy_data'=>'array','import_translation'=>'boolean'];}
 public function scopeInCategory(Builder $q,int $id):Builder{return $q->where(fn($b)=>$b->where('articles.category_id',$id)->orWhereJsonContains('articles.additional_category_ids',$id));}
 public function category(){return $this->belongsTo(Category::class);} public function user(){return $this->belongsTo(User::class);} public function outputs(){return $this->hasMany(AiOutput::class);}
 public function scopeVisible(Builder $q): Builder{return $q->where('status','published')->where('published_at','<=',now())->when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('is_demo',false));}
 // Compare actual source values, not the stored hash: edits and imports can
 // mutate an existing model before saving. Memoization is per model instance.
 private ?array $memoSourceParts=null;
 private ?string $memoSourceHash=null;
 public function sourceHash(): string{
  $parts=in_array($this->body_format,['markdown','html'],true)?[$this->title,$this->body,$this->body_format]:[$this->title,$this->body];
  if($this->sourceLanguage()==='en')$parts[]='source:en';
  if($this->memoSourceParts!==$parts||$this->memoSourceHash===null){
   $this->memoSourceHash=hash('sha256',json_encode($parts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   $this->memoSourceParts=$parts;
  }
  return $this->memoSourceHash;
 }
 public function byline():string{return $this->author_name?:($this->user?->name??'Newsroom');}
 public function events(){return $this->hasMany(EditorialEvent::class);}
 public function approved(string $kind): ?AiOutput{$hash=$this->sourceHash();return $this->outputs->first(fn($o)=>$o->kind===$kind && $o->source_hash===$hash && $o->approved_at!==null);}
}
