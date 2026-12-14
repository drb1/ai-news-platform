<?php
namespace App\Import;

use App\Models\{Category,Website,WordPressTransfer,WordPressTransferItem};
use App\Tenancy\CurrentSite;
use RuntimeException;

/** Reuse category mapping rules without exposing CLI publication permissions over HTTP. */
final class ConnectorIncremental{
 public static function eligible(Website $site,int $owner):void{
  if(config('remote.mode')||$site->remote_server_id||!$site->active||($site->website_type??'news')!=='news')throw new RuntimeException('An active central news website is required.');
  if(!$site->members()->wherePivot('role','owner')->where('users.id',$owner)->whereNull('users.suspended_at')->exists())throw new RuntimeException('An active publisher owner is required.');
 }
 public static function transfer(int $id,int $owner,?int $jobId=null):WordPressTransfer{
  self::eligible(app(CurrentSite::class)->get(),$owner);
  $t=WordPressTransfer::findOrFail($id);
  if($t->status!=='importing'||$t->incremental_baseline===null||$t->incremental_baseline<1||!$t->incremental_fallback||(int)$t->user_id!==$owner||!$t->source_url)throw new RuntimeException('Invalid incremental connector job.');
  if($jobId!==null&&!WordPressTransferItem::where('wordpress_transfer_id',$id)->where('job_id',$jobId)->whereIn('state',['ready','held'])->exists())throw new RuntimeException('Job is not linked to this transfer.');
  return $t;
 }
 public static function plan(WordPressTransfer $t,array $row):array{
  if((int)$row['legacy_id']<=$t->incremental_baseline)throw new RuntimeException('Historical missing ID requires manual review.');
  return ProductionIncremental::categories($row,$t->incremental_fallback);
 }
}
