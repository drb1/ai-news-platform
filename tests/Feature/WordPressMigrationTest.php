<?php
namespace Tests\Feature;
use App\Import\{WordPressExport,WordPressSql};
use App\Models\{Article,Category,Organisation,ReaderComment,User,Website,WordPressImport};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class WordPressMigrationTest extends TestCase{
 use RefreshDatabase;
 private function fixtures():array{
  $this->seed();$site=Website::firstOrFail();$owner=User::create(['name'=>'Migration owner','email'=>'wp-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  return [$site,$owner,'http://'.$site->domain.'/newsroom/wordpress-import'];
 }
 private function row(int $id):array{
  return ['ID'=>(string)$id,'post_title'=>'नेपाल समाचार '.$id,'post_content'=>'<p>First paragraph</p><script>alert(1)</script><p>Second paragraph</p>','post_name'=>'wordpress-article-'.$id,'post_date_gmt'=>'2025-11-20 10:30:00','post_modified_gmt'=>'2025-11-21 10:30:00','author'=>'Original journalist','metadata'=>json_encode([['key'=>'_yoast_wpseo_primary_category','value'=>'4'],['key'=>'_yoast_wpseo_metadesc','value'=>'Original SEO'],['key'=>'post_views_count','value'=>'29'],['key'=>'private_api_key','value'=>'not-for-import']]),'categories_and_tags'=>json_encode([['id'=>1,'name'=>'General','slug'=>'general','taxonomy'=>'category','parent'=>0],['id'=>4,'name'=>'UK','slug'=>'uk','taxonomy'=>'category','parent'=>0],['id'=>7,'name'=>'London','slug'=>'london','taxonomy'=>'post_tag','parent'=>0]]),'comments'=>json_encode([['id'=>$id*10+2,'parent'=>$id*10+1,'author'=>'Reply reader','content'=>'A reply','date'=>'2025-11-21 11:00:00'],['id'=>$id*10+1,'parent'=>0,'author'=>'Original reader','content'=>'Original comment','date'=>'2025-11-21 10:00:00']]),'featured_image'=>null];
 }
 private function upload(array $rows):UploadedFile{return UploadedFile::fake()->createWithContent('sample.json',json_encode([['type'=>'header','version'=>'5.2.3'],['type'=>'table','name'=>'SERVMASK_PREFIX_posts','data'=>$rows]],JSON_UNESCAPED_UNICODE));}
 public function test_exporter_related_record_shapes_are_normalized_without_losing_data():void{
  $row=$this->row(9020);
  $row['metadata']=['_yoast_wpseo_primary_category'=>['4'],'_yoast_wpseo_metadesc'=>'Original SEO','post_views_count'=>['29'],'private_api_key'=>['secret']];
  $row['categories_and_tags']=[4=>['id'=>4,'name'=>'UK','slug'=>'uk','taxonomy'=>'category','parent'=>0],7=>['id'=>7,'name'=>'London','slug'=>'london','taxonomy'=>'post_tag','parent'=>0]];
  $row['comments']=['id'=>90201,'parent'=>0,'author'=>'Original reader','content'=>'Original comment','date'=>'2025-11-21 10:00:00'];
  $row['historical_statistics']='null';
  $file=tempnam(sys_get_temp_dir(),'wp-json-');
  try{
   file_put_contents($file,json_encode(['articles'=>[$row]]));
   $article=app(WordPressExport::class)->read($file,'json',10,'ne')['articles'][0];
   $this->assertSame('uk',$article['category_slug']);$this->assertSame('Original SEO',$article['seo_description']);$this->assertSame(29,$article['views']);
   $this->assertCount(2,$article['legacy_data']['taxonomy']);$this->assertCount(1,$article['comments']);$this->assertSame(90201,$article['comments'][0]['id']);
   $this->assertArrayNotHasKey('private_api_key',$article['legacy_data']['metadata']);$this->assertSame([],$article['legacy_data']['historical_statistics']);
   $row['comments']=['unexpected'=>'invalid'];
   file_put_contents($file,json_encode(['articles'=>[$row]]));
   $this->expectException(\RuntimeException::class);$this->expectExceptionMessage('Post 9020 comments: expected JSON array of related records.');
   app(WordPressExport::class)->read($file,'json',10,'ne');
  }finally{unlink($file);}
 }
 public function test_exporter_numeric_host_inline_images_resolve_to_zip_paths():void{
  $row=$this->row(9021);
  $row['post_content']='<p>First<img src="http://2026/12/IMG_7929.jpeg" alt="Caption"></p><p>Second<img src="https://2026/11/example.jpg"><img src="http://2026/12/../unsafe.jpg"><img src="https://unrelated.example/2026/12/photo.jpg"></p>';
  $row['featured_image_path']='2026/12/featured.jpeg';
  $file=tempnam(sys_get_temp_dir(),'wp-json-');
  try{
   file_put_contents($file,json_encode(['articles'=>[$row]]));
   $article=app(WordPressExport::class)->read($file,'json',10,'ne')['articles'][0];
   $this->assertSame('2026/12/featured.jpeg',$article['image']);
   $this->assertSame([['path'=>'2026/12/IMG_7929.jpeg','alt'=>'Caption'],['path'=>'2026/11/example.jpg','alt'=>'']],$article['inline']);
   $this->assertSame(2,$article['unresolved_inline']);
  }finally{unlink($file);}
 }
 public function test_new_preview_is_immediately_ready_without_a_second_cli_invocation():void{
  [$site,$owner]=$this->fixtures();Storage::fake('local');
  app(CurrentSite::class)->run($site,function()use($owner){
   $service=app(\App\Import\WordPressMigration::class);
   $source=app(WordPressExport::class)->readRows([$this->row(9030)],'ne');
   $job=$service->preview($source,null,false,false,$owner->id);
   $this->assertSame('ready',$job->status);
   $this->assertSame(0,$job->processed);
   $this->assertSame(0,$job->imported);
   $this->assertSame(0,$job->skipped);
   $this->assertSame('completed',$service->advance($job->id,$owner->id)->status);
   $this->assertSame(1,Article::where('legacy_id',9030)->count());
  });
 }
 public function test_owner_preview_import_resume_and_duplicates():void{
  [$site,$owner,$base]=$this->fixtures();Storage::fake('local');$this->actingAs($owner);
  $rows=[];for($i=1;$i<=6;$i++)$rows[]=$this->row(9000+$i);
  $this->get($base)->assertOk()->assertSee('WordPress migration');
  $this->post($base.'/preview',['export'=>$this->upload($rows),'limit'=>'10','language'=>'en'])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>WordPressImport::sole());
  $this->assertSame(6,$job->total);$this->assertSame(0,$job->processed);$this->assertSame(6,$job->report['new']);
  $this->assertDatabaseMissing('articles',['legacy_id'=>9006]);
  $this->get($base.'/'.$job->id)->assertOk()->assertSee('नेपाल समाचार')->assertSee('Start import');
  $this->post($base.'/'.$job->id.'/advance')->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>$job->fresh());$this->assertSame(5,$job->processed);
  $this->post($base.'/'.$job->id.'/advance')->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>$job->fresh());$this->assertSame('completed',$job->status);$this->assertSame(6,$job->imported);$this->assertNull($job->payload);
  app(CurrentSite::class)->run($site,function(){
   $article=Article::where('legacy_id',9006)->sole();
   $this->assertSame('draft',$article->status);$this->assertSame('ne',$article->source_language);$this->assertSame('Original journalist',$article->author_name);$this->assertSame('uk',$article->category->slug);$this->assertSame([Category::where('slug','general')->sole()->id],$article->additional_category_ids);$this->assertFalse(Category::where('slug','london')->exists());$this->assertSame('Original SEO',$article->seo_description);$this->assertEquals(29,$article->views);
   $this->assertStringNotContainsString('<script>',$article->body);$this->assertCount(3,$article->legacy_data['taxonomy']);$this->assertArrayNotHasKey('private_api_key',$article->legacy_data['metadata']);
   $root=ReaderComment::where('legacy_id',90061)->sole();$reply=ReaderComment::where('legacy_id',90062)->sole();
   $this->assertSame('pending',$root->status);$this->assertEquals($root->id,$reply->parent_id);$this->assertSame('wordpress-legacy',$root->reader->provider);
  });
  $this->post($base.'/preview',['export'=>$this->upload($rows),'limit'=>'10','language'=>'en'])->assertRedirect();
  $duplicate=app(CurrentSite::class)->run($site,fn()=>WordPressImport::latest('id')->firstOrFail());$this->assertSame(6,$duplicate->report['existing']);
  $this->post($base.'/'.$duplicate->id.'/advance')->assertRedirect();
  $this->post($base.'/'.$duplicate->id.'/advance')->assertRedirect();
  $this->assertDatabaseHas('wordpress_imports',['id'=>$duplicate->id,'skipped'=>6,'imported'=>0]);
  $this->assertDatabaseCount('reader_comments',12);
 }
 public function test_sql_dump_is_parsed_not_executed_and_relationships_mapped():void{
  $sql=<<<'SQL'
-- phpMyAdmin SQL Dump
CREATE TABLE irrelevant (id int);
INSERT INTO SERVMASK_PREFIX_posts (ID,post_author,post_date_gmt,post_title,post_content,post_name,post_type,post_status,post_password,guid) VALUES
(501,5,'2025-11-20 10:00:00','A journalist\'s story','<p>Text; apostrophe \' and comma,</p>','sample','post','publish','','https://example.test/?p=501'),
(502,5,'2025-11-20 10:00:00','Private','<p>Private</p>','private','post','draft','','');
INSERT INTO SERVMASK_PREFIX_users (ID,display_name,user_pass,user_email) VALUES (5,'Original author','secret-hash','hidden@example.test');
INSERT INTO SERVMASK_PREFIX_postmeta (post_id,meta_key,meta_value) VALUES (501,'_yoast_wpseo_metadesc','Description'),(501,'private_token','do-not-retain');
INSERT INTO SERVMASK_PREFIX_terms (term_id,name,slug) VALUES (9,'Politics','politics');
INSERT INTO SERVMASK_PREFIX_term_taxonomy (term_taxonomy_id,term_id,taxonomy,parent) VALUES (10,9,'category',0);
INSERT INTO SERVMASK_PREFIX_term_relationships (object_id,term_taxonomy_id,term_order) VALUES (501,10,0);
DROP TABLE users;
SQL;
  $parsed=app(WordPressSql::class)->read($sql);$this->assertSame('SERVMASK_PREFIX_',$parsed['prefix']);$this->assertArrayNotHasKey('user_pass',$parsed['tables']['users'][0]);$this->assertCount(1,$parsed['tables']['postmeta']);
  $file=tempnam(sys_get_temp_dir(),'wp-sql-');try{file_put_contents($file,$sql);$mapped=app(WordPressExport::class)->read($file,'sql',0,'en');}finally{unlink($file);}
  $this->assertCount(1,$mapped['articles']);$row=$mapped['articles'][0];$this->assertSame("A journalist's story",$row['title']);$this->assertSame('politics',$row['category_slug']);$this->assertSame('Original author',$row['author_name']);$this->assertSame('Description',$row['seo_description']);
 }
 public function test_only_owner_can_import_and_missing_media_blocks_commit():void{
  [$site,$owner,$base]=$this->fixtures();Storage::fake('local');$editor=User::create(['name'=>'Editor','email'=>'wp-editor@example.test','password'=>'test-password-123456']);$site->members()->attach($editor->id,['role'=>'editor']);
  $this->actingAs($editor)->get($base)->assertForbidden();
  $row=$this->row(9010);$row['featured_image']='https://old.example.test/wp-content/uploads/2025/11/featured.jpg';
  $this->actingAs($owner)->post($base.'/preview',['export'=>$this->upload([$row]),'limit'=>'10','language'=>'ne'])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>WordPressImport::sole());$this->assertSame(1,$job->report['missing_media']);
  $this->post($base.'/'.$job->id.'/advance')->assertRedirect()->assertSessionHasErrors('import');$this->assertDatabaseMissing('articles',['legacy_id'=>9010]);
  $this->actingAs($editor)->get($base.'/'.$job->id)->assertForbidden();
 }
 public function test_featured_zip_and_staging_publication():void{
  [$site,$owner,$base]=$this->fixtures();Storage::fake('local');config(['lnn.deployment_role'=>'staging']);
  $row=$this->row(9011);$row['featured_image']='https://old.example.test/wp-content/uploads/2025/11/featured.png';
  $path=tempnam(sys_get_temp_dir(),'wp-media-');$zip=new \ZipArchive();$zip->open($path,\ZipArchive::OVERWRITE);$image=imagecreatetruecolor(20,20);ob_start();imagepng($image);$bytes=ob_get_clean();$zip->addFromString('2025/11/featured.png',$bytes);$zip->close();
  try{
   $this->actingAs($owner)->post($base.'/preview',['export'=>$this->upload([$row]),'media'=>new UploadedFile($path,'uploads.zip','application/zip',null,true),'limit'=>'10','language'=>'ne','publish'=>'1'])->assertRedirect();
   $job=app(CurrentSite::class)->run($site,fn()=>WordPressImport::sole());$this->assertSame(0,$job->report['missing_media']);
   $this->post($base.'/'.$job->id.'/advance')->assertRedirect();
   $article=app(CurrentSite::class)->run($site,fn()=>Article::where('legacy_id',9011)->sole());$this->assertSame('published',$article->status);Storage::disk('local')->assertExists($article->image_path);
   $this->get('http://'.$site->domain.'/news/'.$article->slug)->assertStatus(301)->assertRedirect('http://'.$site->domain.'/archives/9011');
   $this->get('http://'.$site->domain.'/archives/9011')->assertOk()->assertDontSee('Original comment');
  }finally{if(is_file($path))unlink($path);}
 }

 public function test_original_archive_permalink_and_opposite_edition_keep_canonical_urls():void{
  [$site,$owner,$base]=$this->fixtures();config(['lnn.deployment_role'=>'staging']);
  $row=$this->row(115598);$row['post_name']='%e0%a4%b8%e0%a5%8b';$row['legacy_permalink']='https://www.londonnepalnews.com/archives/115598';
  $this->actingAs($owner)->post($base.'/preview',['export'=>$this->upload([$row]),'limit'=>'10','language'=>'ne','publish'=>'1'])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>WordPressImport::latest('id')->firstOrFail());
  $this->post($base.'/'.$job->id.'/advance')->assertRedirect();
  $root='http://'.$site->domain;
  $a=app(CurrentSite::class)->run($site,function(){
   $a=Article::where('legacy_id',115598)->sole();
   $this->assertTrue($a->import_translation);
   $a->outputs()->create(['kind'=>'translation','source_hash'=>$a->sourceHash(),'payload'=>['title'=>'English archive story','body'=>'Translated article','language'=>'en'],'approved_at'=>now()]);
   return $a;
  });
  $this->get($root.'/archives/115598')->assertOk()->assertSee('rel="canonical" href="'.$root.'/archives/115598"',false)->assertSee($root.'/en/archives/115598',false);
  $this->get($root.'/en/archives/115598')->assertOk()->assertSee('English archive story')->assertSee('rel="canonical" href="'.$root.'/en/archives/115598"',false);
  $this->get($root.'/news/'.$a->slug)->assertStatus(301)->assertRedirect($root.'/archives/115598');
  $this->get($root.'/en/news/'.$a->slug)->assertStatus(301)->assertRedirect($root.'/en/archives/115598');
  $this->get($root.'/sitemap-1.xml')->assertOk()->assertSee('/archives/115598')->assertSee('/en/archives/115598');
 }
 public function test_imported_drafts_wait_for_publication_then_auto_queue_both_languages():void{
  [$site,$owner,$base]=$this->fixtures();$site->update(['auto_translation'=>false,'translation_daily_limit'=>5]);
  config(['lnn.openai_key'=>'fake','lnn.translate_imports'=>true]);
  $ne=$this->row(115601);$en=$this->row(115602);$en['post_title']='English imported news';$en['language']='en';
  $this->actingAs($owner)->post($base.'/preview',['export'=>$this->upload([$ne,$en]),'limit'=>'10','language'=>'ne'])->assertRedirect();
  $job=app(CurrentSite::class)->run($site,fn()=>WordPressImport::latest('id')->firstOrFail());
  $this->post($base.'/'.$job->id.'/advance')->assertRedirect();
  app(CurrentSite::class)->run($site,function(){
   $auto=app(\App\Editorial\AutomaticTranslation::class);$this->assertSame(0,$auto->run());
   $this->assertDatabaseCount('ai_usages',0);
   foreach([115601=>'en',115602=>'ne'] as $id=>$target){
    $article=Article::where('legacy_id',$id)->sole();$this->assertSame('draft',$article->status);$this->assertSame($target,$article->targetLanguage());
    $article->update(['status'=>'published','published_at'=>now()->subMinute()]);
    $this->assertSame(1,$auto->run());$this->assertSame(0,$auto->run());
    $this->assertDatabaseHas('ai_usages',['article_id'=>$article->id,'kind'=>'translation','status'=>'queued']);
    \App\Models\AiUsage::where('article_id',$article->id)->where('kind','translation')->update(['status'=>'generated']);
   }
   $this->assertSame(0,$auto->run());
  });
 }
}
