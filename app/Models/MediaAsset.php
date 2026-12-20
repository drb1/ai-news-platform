<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MediaAsset extends Model {use \App\Tenancy\BelongsToWebsite;protected $fillable=['user_id','path','name','alt_text','credit'];
 public function videoMime():?string{return match(strtolower(pathinfo((string)$this->path,PATHINFO_EXTENSION))){'mp4'=>'video/mp4','webm'=>'video/webm',default=>null};}
 public static function imageRule(int $website):\Illuminate\Validation\Rules\Exists{return \Illuminate\Validation\Rule::exists('media_assets','id')->where('website_id',$website)->where(fn($query)=>$query->whereRaw('LOWER(path) NOT LIKE ?', ['%.mp4'])->whereRaw('LOWER(path) NOT LIKE ?', ['%.webm']));}
 public function scopeImages(\Illuminate\Database\Eloquent\Builder $query):\Illuminate\Database\Eloquent\Builder{return $query->whereRaw('LOWER(path) NOT LIKE ?', ['%.mp4'])->whereRaw('LOWER(path) NOT LIKE ?', ['%.webm']);}
}
