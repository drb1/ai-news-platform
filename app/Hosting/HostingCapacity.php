<?php
namespace App\Hosting;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HostingCapacity {
 public const DIMENSIONS=['cpu','ram_mib','disk_gib','ipv4'];
 public function used(int $poolId,?int $except=null):array{
  $query=DB::table('hosting_allocations')->where('hosting_pool_id',$poolId)->where('state','!=','released');
  if($except!==null)$query->where('id','!=',$except);
  $row=$query->selectRaw('COALESCE(SUM(cpu),0) AS cpu, COALESCE(SUM(ram_mib),0) AS ram_mib, COALESCE(SUM(disk_gib),0) AS disk_gib, COALESCE(SUM(ipv4),0) AS ipv4')->first();
  return array_map('intval',(array)$row);
 }
 /** Caller must hold the pool row lock within the same transaction. */
 public function assertFits(object $pool,array $requested,?int $except=null):void{
  $used=$this->used((int)$pool->id,$except);
  foreach(self::DIMENSIONS as $key){
   if($used[$key]+(int)($requested[$key]??0)>(int)$pool->$key)
    throw ValidationException::withMessages([$key=>'Allocation exceeds available '.$key.' capacity.']);
  }
 }
}
