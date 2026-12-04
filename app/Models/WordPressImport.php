<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WordPressImport extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $table='wordpress_imports';
 protected $fillable=['user_id','status','total','processed','imported','skipped','failed','publish','allow_missing_media','payload','report','media_zip','bulk_key'];
 protected $hidden=['payload','media_zip'];
 protected function casts():array{return ['payload'=>'encrypted:array','report'=>'array','publish'=>'boolean','allow_missing_media'=>'boolean','total'=>'integer','processed'=>'integer','imported'=>'integer','skipped'=>'integer','failed'=>'integer'];}
}
