<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class WordPressTransferItem extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $table='wordpress_transfer_items';
 protected $guarded=['id','website_id'];
 protected function casts():array{return ['legacy_id'=>'integer','report'=>'array','article_revision'=>'integer','released_at'=>'datetime'];}
}
