<?php
namespace App\Console;

use Carbon\CarbonImmutable;

/** Select distinct daily, weekly and monthly UTC recovery points.
 * Input contains only ledger-matching remote objects, newest capture first.
 */
final class BackupGenerations
{
 public static function protected(array $rows):?array{
  if(!$rows)return null;
  $latest=CarbonImmutable::parse($rows[0]->captured_at,'UTC')->utc();
  $dailyStart=$latest->startOfDay()->subDays(6);
  $weeklyStart=$latest->startOfWeek(\Carbon\CarbonInterface::MONDAY)->subWeeks(3);
  $monthlyStart=$latest->startOfMonth()->subMonths(2);
  $keep=[];$days=[];$weeks=[];$months=[];$restored=null;
  foreach($rows as $i=>$row){
   $date=CarbonImmutable::parse($row->captured_at,'UTC')->utc();
   if($row->restore_verified_at!==null&&($restored===null||$row->restore_verified_at>$restored->restore_verified_at))$restored=$row;
   if($i<2)$keep[$row->archive]=true;
   $day=$date->format('Y-m-d');$week=$date->format('o-W');$month=$date->format('Y-m');
   if($date->greaterThanOrEqualTo($dailyStart)&&!isset($days[$day])){$days[$day]=true;$keep[$row->archive]=true;}
   if($date->greaterThanOrEqualTo($weeklyStart)&&!isset($weeks[$week])){$weeks[$week]=true;$keep[$row->archive]=true;}
   if($date->greaterThanOrEqualTo($monthlyStart)&&!isset($months[$month])){$months[$month]=true;$keep[$row->archive]=true;}
  }
  // A rehearsal from an unavailable object or another bucket cannot authorize deletion.
  if($restored===null)return null;
  $keep[$restored->archive]=true;
  return $keep;
 }
}
