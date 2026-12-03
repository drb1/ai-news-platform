<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Tenancy\BelongsToWebsite;
class AiUsage extends Model {use BelongsToWebsite; protected $fillable=['article_id','kind','source_hash','status','input_chars','billing_mode','input_tokens','output_tokens','duration_ms','model','error_code'];}
