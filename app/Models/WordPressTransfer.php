<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WordPressTransfer extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $table='wordpress_transfers';
 protected $guarded=['id','website_id'];
 protected $hidden=['token_hash','session_version'];
 protected $attributes=['status'=>'created','through'=>0,'total'=>0,'audit_cursor'=>0,'import_cursor'=>0,'audited'=>0,'processed'=>0,'media_bytes'=>0,'ready'=>0,'held'=>0,'quarantined'=>0,'existing'=>0];
 protected function casts():array{return ['expires_at'=>'datetime','session_version'=>'integer','incremental_baseline'=>'integer','through'=>'integer','total'=>'integer','audit_cursor'=>'integer','import_cursor'=>'integer','audited'=>'integer','processed'=>'integer','media_bytes'=>'integer','ready'=>'integer','held'=>'integer','quarantined'=>'integer','existing'=>'integer'];}
}
