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
 /** Dashboard-only aggregate. Mutation capacity checks still use used() under lock. */
 public function usedForPools(array $poolIds):array{
  $poolIds=array_values(array_unique(array_map('intval',$poolIds)));
  $used=array_fill_keys($poolIds,array_fill_keys(self::DIMENSIONS,0));
  if(!$poolIds)return $used;
  $rows=DB::table('hosting_allocations')->whereIn('hosting_pool_id',$poolIds)->where('state','!=','released')
   ->selectRaw('hosting_pool_id, COALESCE(SUM(cpu),0) AS cpu, COALESCE(SUM(ram_mib),0) AS ram_mib, COALESCE(SUM(disk_gib),0) AS disk_gib, COALESCE(SUM(ipv4),0) AS ipv4')->groupBy('hosting_pool_id')->get();
  foreach($rows as $row)$used[$row->hosting_pool_id]=array_map('intval',array_intersect_key((array)$row,array_flip(self::DIMENSIONS)));
  return $used;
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
