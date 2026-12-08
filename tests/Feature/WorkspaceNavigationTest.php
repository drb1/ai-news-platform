<?php
namespace Tests\Feature;
use App\Models\{Website,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
final class WorkspaceNavigationTest extends TestCase{
 use RefreshDatabase;
 public function test_publisher_checklist_and_focused_cloud_storage():void{
  $this->seed();
  $site=Website::firstOrFail();$site->update(['remote_server_id'=>null]);
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Unrelated cloud site','domain'=>'unrelated-cloud.example.test','active'=>false]);
  $admin=User::create(['name'=>'Workspace operator','email'=>'workspace-operator@example.test','password'=>'test-password-123456','role'=>'platform_admin']);
  $this->actingAs($admin,'platform')->get('http://localhost/platform-admin')->assertOk()->assertSee('Quick actions')->assertSee('Advanced settings')->assertSee('aria-current="page"',false);
  $this->get('http://localhost/platform-admin/organisations/'.$site->organisation_id)->assertOk()->assertSee('Setup checklist')->assertSee('hosting/commercial?website='.$site->id,false)->assertSee('cloud-storage?website='.$site->id,false);
  $this->get('http://localhost/platform-admin/cloud-storage?website='.$site->id)->assertOk()->assertSee($site->domain)->assertDontSee($other->domain);
  $this->get('http://localhost/platform-admin/hosting?website='.$site->id)->assertOk()->assertSee($site->domain)->assertDontSee($other->domain);
 }
}
