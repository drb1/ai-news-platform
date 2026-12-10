<?php
namespace Tests\Feature;

use App\Models\{Article,ArticleRevision,Category,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryDeletionTest extends TestCase{
 use RefreshDatabase;
 public function test_owner_can_delete_only_unreferenced_categories():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Owner','email'=>'category-owner@example.test','password'=>'test-password-123456']);
  $editor=User::create(['name'=>'Editor','email'=>'category-editor@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'editor']);
  $cats=app(CurrentSite::class)->run($site,function()use($owner){
   $rows=[];
   foreach(['unused','primary','secondary','layout','historical'] as $slug)$rows[$slug]=Category::create(['slug'=>$slug,'name_ne'=>$slug,'name_en'=>$slug]);
   $a=Article::create(['category_id'=>$rows['primary']->id,'additional_category_ids'=>[$rows['secondary']->id],'user_id'=>$owner->id,'slug'=>'category-test','title'=>'Category test','body'=>'Story','status'=>'draft','revision'=>1]);
   ArticleRevision::create(['article_id'=>$a->id,'user_id'=>$owner->id,'revision'=>1,'snapshot'=>['category_id'=>$rows['historical']->id,'additional_category_ids'=>[]]]);
   WebsiteDesign::create(['draft'=>['menu'=>[$rows['layout']->id]],'published'=>[],'revision'=>1]);
   return $rows;
  });
  $base='http://'.$site->domain.'/newsroom/categories';
  $this->actingAs($editor)->delete($base.'/'.$cats['unused']->id,['confirm_slug'=>'unused'])->assertForbidden();
  $this->actingAs($owner);
  foreach(['primary','secondary','layout','historical'] as $slug){
   $this->delete($base.'/'.$cats[$slug]->id,['confirm_slug'=>$slug])->assertRedirect()->assertSessionHasErrors('category');
   $this->assertDatabaseHas('categories',['id'=>$cats[$slug]->id]);
  }
  $this->delete($base.'/'.$cats['unused']->id,['confirm_slug'=>'wrong'])->assertSessionHasErrors('confirm_slug');
  $this->delete($base.'/'.$cats['unused']->id,['confirm_slug'=>'unused'])->assertRedirect();
  $this->assertDatabaseMissing('categories',['id'=>$cats['unused']->id]);
  $this->assertDatabaseHas('articles',['slug'=>'category-test','category_id'=>$cats['primary']->id]);
 }
}
