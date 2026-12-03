<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ReaderComment extends Model{
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['article_id','reader_account_id','parent_id','body','status','ai_screen','review_notified_at','screen_attempts','screen_attempted_at'];
 protected function casts():array{return ['ai_screen'=>'array','review_notified_at'=>'datetime','screen_attempted_at'=>'datetime','screen_attempts'=>'integer'];}
 public const MAX_DEPTH=4;
 protected static function booted():void{static::saving(function(self $comment){if(!Article::whereKey($comment->article_id)->exists()||!ReaderAccount::whereKey($comment->reader_account_id)->exists())throw new \LogicException('Cross-website comment relationship.');if($comment->parent_id!==null&&(!self::where('article_id',$comment->article_id)->whereKey($comment->parent_id)->exists()||($comment->exists&&(int)$comment->parent_id===(int)$comment->id)))throw new \LogicException('Invalid comment parent relationship.');});}
 public function reactions(){return $this->hasMany(ReaderCommentReaction::class);}
 public function ancestorsApproved():bool{
  $parent=$this->parent_id;$depth=0;
  while($parent!==null){
   if(++$depth>=self::MAX_DEPTH)return false;
   $row=self::where('article_id',$this->article_id)->where('status','approved')->find($parent);
   if(!$row)return false;$parent=$row->parent_id;
  }
  return true;
 }
 public function depth():int{
  $depth=1;$parent=$this->parent_id;
  while($parent!==null&&$depth<self::MAX_DEPTH){
   $row=self::where('article_id',$this->article_id)->find($parent);if(!$row)return self::MAX_DEPTH;
   $depth++;$parent=$row->parent_id;
  }
  return $depth;
 }
 public function reader(){return $this->belongsTo(ReaderAccount::class,'reader_account_id');}
 public function replies(){return $this->hasMany(self::class,'parent_id');}
 public function article(){return $this->belongsTo(Article::class);}
}