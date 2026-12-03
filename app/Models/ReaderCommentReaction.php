<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class ReaderCommentReaction extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected static function booted():void{static::saving(function(self $reaction){if(!ReaderComment::whereKey($reaction->reader_comment_id)->exists()||!ReaderAccount::whereKey($reaction->reader_account_id)->exists())throw new \LogicException('Cross-website reaction relationship.');});}
 protected $fillable=['reader_comment_id','reader_account_id','reaction'];
}
