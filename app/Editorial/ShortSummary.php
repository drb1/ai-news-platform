<?php
namespace App\Editorial;
use RuntimeException;
final class ShortSummary{
 public static function valid(mixed $points):bool{
  if(!is_array($points)||!array_is_list($points)||count($points)<1||count($points)>2)return false;
  foreach($points as $p)if(!is_string($p)||trim($p)==='')return false;
  return count(preg_split('/\s+/u',trim(implode(' ',$points)),-1,PREG_SPLIT_NO_EMPTY))<=30;
 }
 public static function check(mixed $points):void{
  if(!self::valid($points))throw new RuntimeException('invalid_summary_output');
 }
}
