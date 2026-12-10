<?php
namespace Tests\Feature;

use App\Models\{Website,WebsiteDesign,User};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class NepalHdNewsroomContrastTest extends TestCase{
 use RefreshDatabase;
 public function test_newsroom_uses_white_text_only_for_nepal_hd_theme():void{
  $this->seed();
  $site=Website::firstOrFail();
  $owner=User::create(['name'=>'Contrast owner','email'=>'contrast-owner@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  app(CurrentSite::class)->run($site,function(){
   $settings=array_replace(app(Design::class)->defaults(),['template'=>'nepal-hd','accent'=>'#ff0000','header'=>'#113e68']);
   WebsiteDesign::updateOrCreate([],['draft'=>$settings,'published'=>$settings,'revision'=>1]);
  });
  $this->actingAs($owner)->withSession(['publisher_session_version'=>(int)$owner->fresh()->session_version]);
  $url='http://'.$site->domain.'/newsroom';
  $this->get($url)->assertOk()->assertSee('admin-theme-nepal-hd')->assertSee('--admin-accent-ink:#ffffff',false)->assertSee('--red:'.Design::whiteInkBackground('#ff0000'),false)->assertSee('/css/nepal-hd-admin.css',false);
  app(CurrentSite::class)->run($site,function(){
   $row=WebsiteDesign::firstOrFail();$settings=$row->published;$settings['template']='lead';$row->update(['published'=>$settings]);
  });
  $this->get($url)->assertOk()->assertDontSee('admin-theme-nepal-hd')->assertSee('--red:#ff0000',false)->assertSee('--admin-accent-ink:#000000',false)->assertDontSee('/css/nepal-hd-admin.css',false);
 }
}
