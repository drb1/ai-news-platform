<?php
namespace Tests\Feature;
use App\Import\ArchiveRelease;
use App\Models\{Article,Category,User,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class ArchiveReleaseTest extends TestCase{
 use RefreshDatabase;
 public function test_clean_drafts_only_and_preview_does_not_write():void{
  $this->seed();Storage::fake('local');$site=Website::firstOrFail();$site->update(['active'=>true]);
  $owner=User::create(['name'=>'Archive owner','email'=>'archive-release@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $ids=app(CurrentSite::class)->run($site,function()use($owner){
   $ids=[];foreach(['clean','held','edited','missing'] as $i=>$kind){
    $a=Article::create(['legacy_id'=>80001+$i,'slug'=>'archive-release-'.$i,'title'=>'Archive story','body'=>'Original text','category_id'=>Category::firstOrFail()->id,'user_id'=>$owner->id,'status'=>'draft','published_at'=>'2020-01-01 12:00:00','revision'=>$kind==='edited'?2:1,'image_path'=>$kind==='missing'?'sites/'.app(CurrentSite::class)->id().'/articles/missing.jpg':null]);
    $a->forceFill(['legacy_data'=>['source'=>'wordpress','source_fingerprint'=>str_repeat('a',64),'migration_issues'=>$kind==='held'?['Missing media']:[]],'import_translation'=>false])->save();$ids[]=$a->id;
   }return $ids;
  });
  $svc=app(ArchiveRelease::class);$dry=$svc->run($site,$owner,'publish',100,0,false);$this->assertSame(1,$dry['eligible']);$this->assertSame(0,$dry['changed']);
  $this->assertDatabaseHas('articles',['id'=>$ids[0],'status'=>'draft']);
  $done=$svc->run($site,$owner,'publish',100,0,true);$this->assertSame(1,$done['changed']);$this->assertDatabaseHas('articles',['id'=>$ids[0],'status'=>'published','revision'=>2,'import_translation'=>false]);
  foreach(array_slice($ids,1) as $id)$this->assertDatabaseHas('articles',['id'=>$id,'status'=>'draft']);
  $this->assertSame(0,$svc->run($site,$owner,'publish',100,0,true)['changed']);
 }
}
