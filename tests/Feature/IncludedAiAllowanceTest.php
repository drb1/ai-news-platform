<?php
namespace Tests\Feature;
use App\Billing\IncludedAiAllowance;
use App\Models\{Organisation,Plan};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class IncludedAiAllowanceTest extends TestCase{
 use RefreshDatabase;
 public function test_legacy_policy_preserves_fixed_charges():void{
  $this->assertSame(['managed'=>false,'included'=>0,'paid'=>10,'charge'=>50],app(IncludedAiAllowance::class)->quote(1,new Plan(),'translation',10,5));
 }
 public function test_included_then_paid_is_scoped_to_organisation_kind_and_day():void{
  $org=Organisation::create(['name'=>'First publisher','slug'=>'first-publisher']);
  $other=Organisation::create(['name'=>'Other publisher','slug'=>'other-publisher']);
  $plan=new Plan(['included_ai_daily'=>['translation'=>10]]);
  $insert=function(int $orgId,string $kind,int $included,$date,bool $historical=false){
   DB::table('global_ai_requests')->insert(['organisation_id'=>$orgId,'kind'=>$kind,'request_id'=>(string)Str::uuid(),'units'=>3,'included_operations'=>$included,'reserved_minor'=>0,'prepaid_debit'=>false,'historical_batch'=>$historical,'status'=>'started','created_at'=>$date,'updated_at'=>$date]);
  };
  $insert($org->id,'translation',8,now());
  $insert($org->id,'translation',4,now()->subDay());
  $insert($other->id,'translation',7,now());
  $insert($org->id,'summary',9,now());
  $insert($org->id,'translation',5,now(),true);
  $service=app(IncludedAiAllowance::class);
  $this->assertSame(['managed'=>true,'included'=>2,'paid'=>3,'charge'=>15],$service->quote($org->id,$plan,'translation',5,5));
  $this->assertSame(['managed'=>true,'included'=>0,'paid'=>5,'charge'=>25],$service->quote($org->id,$plan,'translation',5,5,true));
  $this->assertSame(['managed'=>true,'included'=>0,'paid'=>1,'charge'=>20],$service->quote($org->id,$plan,'thumbnail',1,20));
 }
 public function test_included_operations_require_licensed_features():void{
  $this->expectException(ValidationException::class);
  IncludedAiAllowance::normalise(['managed_ai_allowances'=>true,'features'=>['cms'],'included_ai_daily'=>['translation'=>10]]);
 }
 public function test_omitted_policy_cannot_be_set_implicitly():void{
  $data=IncludedAiAllowance::normalise(['features'=>['cms'],'included_ai_daily'=>['translation'=>10]]);
  $this->assertArrayNotHasKey('included_ai_daily',$data);
 }
}
