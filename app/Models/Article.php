<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
class Article extends Model {use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['category_id','user_id','slug','legacy_id','title','body','status','published_at','image_path','image_credit','featured','body_format','revision','scheduled_at','seo_description','youtube_id','author_name','is_short','inline_media'];
 protected static function booted():void{static::saving(function(Article $a){$a->current_source_hash=$a->sourceHash();});}
 public function scopeForEdition(Builder $q,bool $english):Builder{
  if(!$english)return $q;
  return $q->whereHas('outputs',fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')->whereColumn('ai_outputs.source_hash','articles.current_source_hash'))
   ->with(['outputs'=>fn($o)=>$o->where('kind','translation')->whereNotNull('approved_at')]);
 }
 protected function casts(): array{return ['published_at'=>'datetime','featured'=>'boolean','scheduled_at'=>'datetime','revision'=>'integer','is_demo'=>'boolean','is_short'=>'boolean','inline_media'=>'array'];}
 public function category(){return $this->belongsTo(Category::class);} public function user(){return $this->belongsTo(User::class);} public function outputs(){return $this->hasMany(AiOutput::class);}
 public function scopeVisible(Builder $q): Builder{return $q->where('status','published')->where('published_at','<=',now())->when(!\App\Editorial\DemoNews::allowed(),fn($q)=>$q->where('is_demo',false));}
 public function sourceHash(): string{return hash('sha256',json_encode(in_array($this->body_format,['markdown','html'],true)?[$this->title,$this->body,$this->body_format]:[$this->title,$this->body],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
 public function byline():string{return $this->author_name?:($this->user?->name??'Newsroom');}
 public function events(){return $this->hasMany(EditorialEvent::class);}
 public function approved(string $kind): ?AiOutput{$hash=$this->sourceHash();return $this->outputs->first(fn($o)=>$o->kind===$kind && $o->source_hash===$hash && $o->approved_at!==null);}
}
