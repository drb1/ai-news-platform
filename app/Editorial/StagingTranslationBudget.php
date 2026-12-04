<?php
namespace App\Editorial;

use Illuminate\Support\Facades\DB;

/** Persistent deployment-wide distinct-article cap, independent of daily limits.
 * No tenant data is returned to HTTP callers. Production is exempt.
 */
final class StagingTranslationBudget{
 public const LIMIT=80;
 public static function restricted():bool{return config('lnn.deployment_role')!=='production';}
 private static function lockedIds():array{
  DB::table('staging_translation_budget')->insertOrIgnore(['id'=>1,'article_ids'=>null]);
  $row=DB::table('staging_translation_budget')->where('id',1)->lockForUpdate()->first();
  if(!$row)throw new \RuntimeException('Translation budget is not initialized.');
  if($row->article_ids!==null)return json_decode($row->article_ids,true,512,JSON_THROW_ON_ERROR);
  // Prefer already completed outputs, then historical attempts, including failed or queued work.
  $ids=[];
  foreach(['ai_outputs','ai_usages'] as $table){
   $remaining=self::LIMIT-count($ids);if(!$remaining)break;
   $q=DB::table($table)->where('kind','translation')->whereNotIn('article_id',$ids)->select('article_id')->distinct()->orderBy('article_id')->limit($remaining);
   foreach($q->pluck('article_id') as $id)$ids[]=(int)$id;
  }
  DB::table('staging_translation_budget')->where('id',1)->update(['article_ids'=>json_encode($ids,JSON_THROW_ON_ERROR)]);
  return $ids;
 }
 public static function reserve(int $articleId):bool{
  if(!self::restricted())return true;
  return DB::transaction(function()use($articleId){
   $ids=self::lockedIds();
   if(in_array($articleId,$ids,true))return true;
   if(count($ids)>=self::LIMIT)return false;
   $ids[]=$articleId;
   DB::table('staging_translation_budget')->where('id',1)->update(['article_ids'=>json_encode($ids,JSON_THROW_ON_ERROR)]);
   return true;
  });
 }
 /** Once full, restrict scheduling to already allocated IDs. Never release an ID on failure or deletion. */
 public static function allocatedWhenFull():?array{
  if(!self::restricted())return null;
  return DB::transaction(function(){
   $ids=self::lockedIds();return count($ids)>=self::LIMIT?$ids:null;
  });
 }
}
