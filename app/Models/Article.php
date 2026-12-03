<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class Article extends Model {use \App\Tenancy\BelongsToWebsite;
 protected $attributes=['source_language'=>'ne'];
 protected $fillable=['source_language','category_id','user_id','slug','legacy_id','title','body','status','published_at','image_path','image_credit','featured','body_format','revision','scheduled_at','seo_description','youtube_id','author_name','is_short','inline_media'];
 protected static function booted():void{static::saving(function(Article $a){$a->current_source_hash=$a->sourceHash();});}
 public function sourceLanguage():string{return $this->source_language==='en'?'en':'ne';}
 public function targetLanguage():string{return $this->sourceLanguage()==='en'?'ne':'en';}
 public function hasEdition(bool $english):bool{return $this->sourceLanguage()===($english?'en':'ne')||$this->approved('translation')!==null;}
 public function editionTitle(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?$this->title:($this->approved('translation')?->payload['title']??'');}
 public function editionBody(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?$this->body:($this->approved('translation')?->payload['body_html']??$this->approved('translation')?->payload['body']??'');}
 public function editionFormat(bool $english):string{return $this->sourceLanguage()===($english?'en':'ne')?($this->body_format??'plain'):(isset($this->approved('translation')?->payload['body_html'])?'html':'plain');}
 public function scopeForEdition(Builder $q,bool $english):Builder{
  return $q->where(fn($b)=>$b->where('articles.source_language',$english?'en':'ne')->orWhereHas('outputs',fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')->whereColumn('ai_outputs.source_hash','articles.current_source_hash')))
   ->with(['outputs'=>fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')]);
 }
 protected function casts(): array{return ['published_at'=>'datetime','featured'=>'boolean','scheduled_at'=>'datetime','revision'=>'integer','is_demo'=>'boolean','is_short'=>'boolean','inline_media'=>'array'];}
 public function category(){return $this->belongsTo(Category::class);} public function user(){return $this->belongsTo(User::class);} public function outputs(){return $this->hasMany(AiOutput::class);}
 public function scopeVisible(Builder $q): Builder{return $q->where('status','published')->where('published_at','<=',now())->when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('is_demo',false));}
 public function sourceHash(): string{$parts=in_array($this->body_format,['markdown','html'],true)?[$this->title,$this->body,$this->body_format]:[$this->title,$this->body];if($this->sourceLanguage()==='en')$parts[]='source:en';return hash('sha256',json_encode($parts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
 public function byline():string{return $this->author_name?:($this->user?->name??'Newsroom');}
 public function events(){return $this->hasMany(EditorialEvent::class);}
 public function approved(string $kind): ?AiOutput{$hash=$this->sourceHash();return $this->outputs->first(fn($o)=>$o->kind===$kind && $o->source_hash===$hash && $o->approved_at!==null);}
}
