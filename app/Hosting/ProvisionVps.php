<?php
namespace App\Hosting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ProvisionVps{
 public function run(int $allocation,string $type,string $location,int $sshKey,bool $execute,bool $reconcile=false):array{
  if(config('remote.mode'))throw new RuntimeException('Central control plane only.');
  if($allocation<1||$sshKey<1||!preg_match('/^[a-z0-9-]{1,50}$/D',$type)||!preg_match('/^[a-z0-9-]{1,50}$/D',$location))throw new RuntimeException('Invalid provisioning inputs.');
  $api=app(HetznerProvider::class);
  if($reconcile){
   $q=DB::table('hosting_provision_requests')->where('hosting_allocation_id',$allocation)->first();
   if(!$q)throw new RuntimeException('No recorded request to reconcile.');
   $server=$api->lookup($q);if(!$server)return ['state'=>'unknown','message'=>'No matching server returned. Do not retry creation automatically.'];
   return $this->confirm($q,$server);
  }
  $a=DB::table('hosting_allocations')->where('id',$allocation)->first();
  $pool=$a?DB::table('hosting_pools')->where('id',$a->hosting_pool_id)->first():null;
  if(!$a||!$pool||strtolower($pool->provider)!=='hetzner'||$a->kind!=='resale'||$a->state!=='reserved'||$a->provider_reference||$a->ipv4!=1)throw new RuntimeException('Require a reserved Hetzner resale allocation with one IPv4 and no provider reference.');
  $t=$api->type($type);
  if((int)($t['cores']??0)!==(int)$a->cpu||(int)round(($t['memory']??0)*1024)!==(int)$a->ram_mib||(int)($t['disk']??0)!==(int)$a->disk_gib)throw new RuntimeException('Reserved CPU, memory and disk must match provider server type exactly.');
  $result=['state'=>'preview','allocation'=>$allocation,'type'=>$type,'location'=>$location,'provider_prices'=>$t['prices']??[]];
  if(!$execute)return $result;
  if(!config('hosting.allow_provision'))throw new RuntimeException('Paid provisioning disabled. Enable HOSTING_ALLOW_PROVISION only after reviewing the provider price.');
  $q=DB::transaction(function()use($a,$allocation,$type,$location,$sshKey){
   DB::table('hosting_pools')->where('id',$a->hosting_pool_id)->lockForUpdate()->first();
   $fresh=DB::table('hosting_allocations')->where('id',$allocation)->lockForUpdate()->first();
   if(!$fresh||$fresh->state!=='reserved'||$fresh->kind!=='resale'||$fresh->provider_reference||$fresh->cpu!=$a->cpu||$fresh->ram_mib!=$a->ram_mib||$fresh->disk_gib!=$a->disk_gib||$fresh->ipv4!=1||DB::table('hosting_provision_requests')->where('hosting_allocation_id',$allocation)->exists())throw new RuntimeException('Allocation changed or request already exists. Reconcile instead.');
   $key=(string)Str::uuid();$id=DB::table('hosting_provision_requests')->insertGetId(['hosting_allocation_id'=>$allocation,'request_key'=>$key,'server_name'=>'news-'.str_replace('-','',$key),'server_type'=>$type,'location'=>$location,'ssh_key_id'=>$sshKey,'state'=>'submitted','created_at'=>now(),'updated_at'=>now()]);
   return DB::table('hosting_provision_requests')->where('id',$id)->first();
  },3);
  try{return $this->confirm($q,$api->create($q));}
  catch(\Throwable){throw new RuntimeException('Provisioning outcome unknown. Request retained; use --reconcile. No automatic retry.');}
 }
 private function confirm(object $q,array $server):array{
  return DB::transaction(function()use($q,$server){
   $a=DB::table('hosting_allocations')->where('id',$q->hosting_allocation_id)->first();
   if(!$a)throw new RuntimeException('Allocation missing.');
   DB::table('hosting_pools')->where('id',$a->hosting_pool_id)->lockForUpdate()->first();
   $a=DB::table('hosting_allocations')->where('id',$a->id)->lockForUpdate()->first();
   if(!$a||!in_array($a->state,['reserved','confirmed'],true)||($a->provider_reference&&(string)$a->provider_reference!==(string)$server['id']))throw new RuntimeException('Allocation changed; reconcile manually.');
   DB::table('hosting_provision_requests')->where('id',$q->id)->update(['state'=>'confirmed','provider_server_id'=>(string)$server['id'],'updated_at'=>now()]);
   DB::table('hosting_allocations')->where('id',$a->id)->update(['state'=>'confirmed','provider_reference'=>(string)$server['id'],'updated_at'=>now()]);
   return ['state'=>'confirmed','provider_server_id'=>$server['id'],'server_name'=>$q->server_name,'ipv4'=>$server['public_net']['ipv4']['ip']??null,'provider_status'=>$server['status']??null];
  },3);
 }
}
