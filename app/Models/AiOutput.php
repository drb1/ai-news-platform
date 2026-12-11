<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiOutput extends Model {use \App\Tenancy\BelongsToWebsite;protected $fillable=['article_id','kind','source_hash','payload','pending_payload','approved_at','auto_approval_pending'];protected function casts(): array{return ['payload'=>'array','pending_payload'=>'array','approved_at'=>'datetime','auto_approval_pending'=>'boolean'];}public function article(){return $this->belongsTo(Article::class);}}
