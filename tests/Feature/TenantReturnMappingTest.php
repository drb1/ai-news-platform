<?php
namespace Tests\Feature;
use App\Hosting\TenantReturnMapping;
use Tests\TestCase;
final class TenantReturnMappingTest extends TestCase{
 public function test_remaps_inline_media_design_and_revision_references():void{
  $m=new TenantReturnMapping(['articles'=>[1=>101],'categories'=>[2=>202],'users'=>[3=>303],'media_assets'=>[4=>404]],['sites/1/articles/cover.jpg'=>'sites/9/returned-test/articles/cover.jpg'],1,9);
  $a=$m->row('articles',['id'=>1,'website_id'=>1,'category_id'=>2,'user_id'=>3,'legacy_id'=>123,'image_path'=>'sites/1/articles/cover.jpg','inline_media'=>'[{"asset_id":4,"after":1}]','body'=>'Original prose']);
  $this->assertSame(101,$a['id']);$this->assertSame(9,$a['website_id']);$this->assertSame(202,$a['category_id']);$this->assertSame(123,$a['legacy_id']);$this->assertSame(404,json_decode($a['inline_media'],true)[0]['asset_id']);$this->assertSame('sites/9/returned-test/articles/cover.jpg',$a['image_path']);
  $this->assertSame(['menu'=>[202],'logo_id'=>404],$m->structured(['menu'=>[2],'logo_id'=>4]));
 }
 public function test_unresolved_foreign_reference_is_rejected():void{
  $m=new TenantReturnMapping([],[],1,9);$this->expectException(\RuntimeException::class);$m->structured(['asset_id'=>12]);
 }
}
