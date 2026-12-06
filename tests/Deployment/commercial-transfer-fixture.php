<?php
require __DIR__.'/../../vendor/autoload.php';
$app=require __DIR__.'/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\CustomerAccount;
if(!app()->environment('testing'))throw new RuntimeException('Disposable CI only.');
$mode=$argv[1]??null;
if($mode==='seed'&&DB::connection()->getDriverName()==='sqlite'){
 $owner=CustomerAccount::create(['name'=>'Transfer owner','email'=>'transfer-owner@example.test','password'=>'fixture-password-123']);
 $buyer=CustomerAccount::create(['name'=>'Transfer buyer','email'=>'transfer-buyer@example.test','password'=>'fixture-password-123']);
 $other=CustomerAccount::create(['name'=>'Transfer other','email'=>'transfer-other@example.test','password'=>'fixture-password-123']);
 $reseller=DB::table('commercial_resellers')->insertGetId(['owner_customer_id'=>$owner->id,'brand'=>'Transfer reseller','accent'=>'#123456','support_email'=>'support@example.test','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
 $buyer->forceFill(['commercial_reseller_id'=>$reseller])->save();
 echo "Populated reseller transfer fixture created.\n";
}elseif($mode==='verify'&&DB::connection()->getDriverName()==='pgsql'){
 $owner=CustomerAccount::where('email','transfer-owner@example.test')->firstOrFail();
 $buyer=CustomerAccount::where('email','transfer-buyer@example.test')->firstOrFail();
 $other=CustomerAccount::where('email','transfer-other@example.test')->firstOrFail();
 $reseller=DB::table('commercial_resellers')->where('brand','Transfer reseller')->first();
 if(!$reseller||(int)$reseller->owner_customer_id!==(int)$owner->id||(int)$buyer->commercial_reseller_id!==(int)$reseller->id||$owner->commercial_reseller_id!==null||$other->commercial_reseller_id!==null||!(bool)$reseller->active)throw new RuntimeException('Reseller ownership or customer assignments were not preserved.');
 $new=CustomerAccount::create(['name'=>'After transfer','email'=>'transfer-new@example.test','password'=>'fixture-password-123']);
 if($new->id<=max($owner->id,$buyer->id,$other->id))throw new RuntimeException('Customer ID sequence not advanced.');
 echo "Verified reseller owner, customer link, unassigned accounts and sequence.\n";
}else throw new RuntimeException('Expected seed with SQLite or verify with PostgreSQL.');
