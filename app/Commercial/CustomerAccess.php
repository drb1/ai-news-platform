<?php
namespace App\Commercial;
use Illuminate\Support\Facades\DB;
final class CustomerAccess{
 public function organisations(int $id){return DB::table('customer_organisations')->where('customer_account_id',$id)->select('organisation_id');}
 public function allocations(int $id){return DB::table('hosting_allocations')->whereIn('id',DB::table('customer_allocations')->where('customer_account_id',$id)->select('hosting_allocation_id'));}
 public function sites(int $id){return DB::table('websites')->whereIn('organisation_id',$this->organisations($id));}
 public function invoices(int $id,string $kind){
  return match($kind){
   'shared'=>DB::table('hosting_invoices')->whereIn('hosting_contract_id',DB::table('hosting_contracts')->whereIn('publisher_site_id',$this->sites($id)->select('id'))->select('id')),
   'vps'=>DB::table('hosting_vps_invoices')->whereIn('hosting_allocation_id',$this->allocations($id)->select('id')),
   default=>abort(404)
  };
 }
}
