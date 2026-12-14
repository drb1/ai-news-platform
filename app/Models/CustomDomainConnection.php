<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CustomDomainConnection extends Model{
 protected $guarded=['id'];
 protected $hidden=['token'];
 protected function casts():array{return ['verified_at'=>'datetime','tls_verified_at'=>'datetime','checked_at'=>'datetime'];}
 public function website(){return $this->belongsTo(Website::class);}
 public static function forHost(string $host){return static::where(fn($q)=>$q->where('hostname',$host)->orWhere('www_host',$host)->orWhere('previous_host',$host));}
 public static function reservedByOther(string $host,?int $websiteId=null):bool{
  return static::forHost($host)->when($websiteId!==null,fn($q)=>$q->where('website_id','<>',$websiteId))->exists();
 }
}
