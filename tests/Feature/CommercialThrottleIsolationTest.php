<?php
namespace Tests\Feature;

use App\Models\CustomerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommercialThrottleIsolationTest extends TestCase{
 use RefreshDatabase;
 public function test_customer_action_limits_are_independent_and_still_enforced():void{
  $customer=CustomerAccount::create(['name'=>'Rate limit customer','email'=>'throttle-test@example.test','password'=>'fixture-password-123']);
  $this->actingAs($customer,'customer');
  $root='http://localhost/platform-admin/customer';
  // Failed form submissions also count towards the route's existing limit.
  for($i=0;$i<5;$i++)$this->postJson($root.'/orders',[])->assertUnprocessable();
  $this->postJson($root.'/orders',[])->assertStatus(429);
  // Exhausting order attempts cannot prevent an unrelated support request.
  $this->post($root.'/tickets',['subject'=>'Support remains available','kind'=>'support','body'=>'Independent action'])->assertRedirect()->assertSessionHasNoErrors();
  $this->assertDatabaseHas('customer_tickets',['customer_account_id'=>$customer->id,'subject'=>'Support remains available']);
  $this->postJson($root.'/orders',[])->assertStatus(429);
  $this->travel(61)->seconds();
  $this->postJson($root.'/orders',[])->assertUnprocessable();
  $this->assertDatabaseCount('commercial_orders',0);
 }
}
