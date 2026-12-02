<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MediaAsset extends Model {use \App\Tenancy\BelongsToWebsite;protected $fillable=['user_id','path','name','alt_text','credit'];}
