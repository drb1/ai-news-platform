<?php
namespace App\Editorial;
use RuntimeException;
final class CategoryArchiveBudget{
 // Operator-approved conservative token allowance. Monetary values are millionths of USD.
 // UTF-8 byte count is an intentionally conservative input token proxy, plus framing headroom.
 public static function reserve(int $bytes,int $maxOutput,int $inputRate,int $outputRate):int{
  if($bytes<1||$bytes>250000||$maxOutput<1||$maxOutput>12000||$inputRate<1||$inputRate>100000000||$outputRate<1||$outputRate>100000000)throw new RuntimeException('Invalid migration budget parameters.');
  return intdiv(($bytes+4096)*$inputRate+999999,1000000)+intdiv($maxOutput*$outputRate+999999,1000000);
 }
 public static function actual(int $input,int $output,int $inputRate,int $outputRate):int{
  if(min($input,$output)<0||max($input,$output)>10000000)throw new RuntimeException('Invalid recorded usage.');
  return intdiv($input*$inputRate+999999,1000000)+intdiv($output*$outputRate+999999,1000000);
 }
}
