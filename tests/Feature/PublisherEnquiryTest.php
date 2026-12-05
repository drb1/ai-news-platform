<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
final class PublisherEnquiryTest extends TestCase{
 use RefreshDatabase;
 public function test_public_enquiry_does_not_provision_or_take_payment():void{
  $this->seed();config(['lnn.public_host'=>'platform.example.test','reader.captcha_enabled'=>false]);$before=DB::table('organisations')->count();$url='http://platform.example.test/apply';
  $this->get($url)->assertOk();
  $data=['publisher'=>'New newsroom','contact'=>'Test owner','email'=>'owner@example.test','domain'=>'news.example.test','hosting'=>'self-hosted','licence'=>'lifetime','consent'=>1];
  $this->post($url,$data)->assertRedirect();
  $this->assertDatabaseHas('publisher_enquiries',['publisher'=>'New newsroom','status'=>'new','organisation_id'=>null]);$this->assertSame($before,DB::table('organisations')->count());
  $this->assertDatabaseCount('billing_orders',0);
  $this->get('http://localhost/platform-admin/enquiries')->assertRedirect();
 }
}
