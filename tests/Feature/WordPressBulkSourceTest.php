<?php
namespace Tests\Feature;
use App\Import\{WordPressBulkSource,WordPressExport,PortableCmsSource,BulkMigrationMonitor,MigrationRetry};
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use App\Console\WordPressBulkImport;
use App\Models\{Article,User,Website,WordPressImport};
use App\Tenancy\CurrentSite;
final class WordPressBulkSourceTest extends TestCase{
 use RefreshDatabase;
 private function source(bool $broken=false,bool $repaired=false):WordPressBulkSource{
  $pdo=new \PDO('sqlite::memory:');
  $pdo->exec("CREATE TABLE wp_posts (ID INTEGER,post_author INTEGER,post_date_gmt TEXT,post_title TEXT,post_content TEXT,post_excerpt TEXT,post_status TEXT,post_password TEXT,post_name TEXT,post_modified_gmt TEXT,guid TEXT,post_type TEXT);
CREATE TABLE wp_postmeta (post_id INTEGER,meta_key TEXT,meta_value TEXT);
CREATE TABLE wp_terms (term_id INTEGER,name TEXT,slug TEXT);
CREATE TABLE wp_term_taxonomy (term_taxonomy_id INTEGER,term_id INTEGER,taxonomy TEXT,parent INTEGER);
CREATE TABLE wp_term_relationships (object_id INTEGER,term_taxonomy_id INTEGER);
CREATE TABLE wp_users (ID INTEGER,display_name TEXT,user_pass TEXT);
CREATE TABLE wp_comments (comment_ID INTEGER,comment_post_ID INTEGER,comment_author TEXT,comment_date_gmt TEXT,comment_content TEXT,comment_approved TEXT,comment_type TEXT,comment_parent INTEGER);
INSERT INTO wp_posts VALUES (10,2,'2025-11-20 10:00:00','First article','<p>Text</p>','','publish','','first','2025-11-20 10:00:00','','post'),(20,2,'2025-11-21 10:00:00','Second article','<p>Text</p>','','publish','','second','2025-11-21 10:00:00','','post'),(30,2,'2025-11-22 10:00:00','Private','<p>Text</p>','','draft','','private','2025-11-22 10:00:00','','post'),(40,2,'2025-11-22 10:00:00','Photo','','','inherit','','photo','2025-11-22 10:00:00','https://example.test/wp-content/uploads/2025/11/photo.jpg','attachment');
INSERT INTO wp_postmeta VALUES (10,'_thumbnail_id','40'),(10,'post_views_count','12'),(10,'secret','private'),(40,'_wp_attached_file','2025/11/photo.jpg');
INSERT INTO wp_users VALUES (2,'Journalist','hash');
INSERT INTO wp_terms VALUES (1,'UK','uk');
INSERT INTO wp_term_taxonomy VALUES (1,1,'category',0);
INSERT INTO wp_term_relationships VALUES (10,1);
INSERT INTO wp_comments VALUES (1,10,'Reader','2025-11-22 10:00:00','Approved','1','',0),(2,10,'Reader','2025-11-22 10:00:00','Spam','spam','',0);");
  if($broken){
   $pdo->exec("INSERT INTO wp_posts VALUES (11,2,'2025-11-20 10:00:00','Empty body','','','publish','','empty-body','2025-11-20 10:00:00','','post'),(12,2,'2025-11-20 10:00:00','','<p>Original text</p>','','publish','','empty-title','2025-11-20 10:00:00','','post');");
   if($repaired)$pdo->exec("UPDATE wp_posts SET post_title='Recovered title' WHERE ID=12");
  }
  return new WordPressBulkSource($pdo,'wp_');
 }
 public function test_keyset_reads_only_public_posts_and_preserves_related_data():void{
  $source=$this->source();$this->assertSame(20,$source->through());
  $first=$source->batch(0,20,1);$this->assertSame(10,$first['last']);$this->assertCount(2,$first['tables']['posts']);$this->assertArrayNotHasKey('user_pass',$first['tables']['users'][0]);
  $article=app(WordPressExport::class)->readTables($first['tables'],'wp_','en')['articles'][0];
  $this->assertSame(10,$article['legacy_id']);$this->assertSame('uk',$article['category_slug']);$this->assertSame('Journalist',$article['author_name']);$this->assertSame('2025/11/photo.jpg',$article['image']);$this->assertSame(12,$article['views']);$this->assertCount(1,$article['comments']);
  $second=$source->batch(10,20,1);$this->assertSame(20,$second['last']);$this->assertSame([], $source->batch(20,20,1)['tables']);
 }

 public function test_bulk_dry_run_checkpoint_resume_and_duplicate_safety():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Migration owner','email'=>'bulk-owner@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);
  Storage::fake('local');$disk=Storage::disk('local');$disk->makeDirectory('fixture/2025/11');
  $img=imagecreatetruecolor(20,20);imagejpeg($img,$disk->path('fixture/2025/11/photo.jpg'));unset($img);
  $run=function(bool $execute,int $batches)use($site,$owner,$disk){
   app(WordPressBulkImport::class)->run($site,$owner,$this->source(),'wp_','test-archive',$disk->path('fixture'),1,$batches,'en',$execute,false,fn($line)=>null);
  };
  $run(false,0);$this->assertDatabaseCount('wordpress_imports',0);$this->assertDatabaseMissing('articles',['legacy_id'=>10]);
  $run(true,1);$this->assertDatabaseHas('articles',['legacy_id'=>10]);$this->assertDatabaseMissing('articles',['legacy_id'=>20]);
  $run(true,0);$this->assertDatabaseHas('articles',['legacy_id'=>20]);
  $run(true,0);
  app(CurrentSite::class)->run($site,function(){
   $this->assertSame(2,Article::whereIn('legacy_id',[10,20])->count());
   $this->assertSame(2,WordPressImport::where('status','completed')->count());
   Storage::disk('local')->assertExists(Article::where('legacy_id',10)->sole()->image_path);
  });
 }

 public function test_resilient_preflight_import_resume_and_individual_retry():void{
  $this->seed();config(['lnn.deployment_role'=>'staging']);$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Migration owner','email'=>'resilient-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  Storage::fake('local');$disk=Storage::disk('local');$disk->makeDirectory('fixture');
  $run=function(bool $execute,bool $audit,int $batches=0,int $id=0,bool $repaired=false)use($site,$owner,$disk){
   app(WordPressBulkImport::class)->run($site,$owner,$this->source(true,$repaired),'wp_',$id?'retry-12':'resilient-test',$disk->path('fixture'),2,$batches,'en',$execute,true,fn($line)=>null,false,true,$audit,$id);
  };
  $run(false,true);$this->assertDatabaseCount('wordpress_imports',0);$this->assertDatabaseMissing('articles',['legacy_id'=>10]);
  app(CurrentSite::class)->run($site,function(){
   $state=BulkMigrationMonitor::read(BulkMigrationMonitor::key('resilient-test|audit','wp_'));
   $this->assertSame(4,$state['processed']);$this->assertSame(2,$state['held']);$this->assertSame(1,$state['quarantined']);$this->assertSame(1,$state['missing_media']);
  });
  $run(true,false,1);$run(true,false);$run(true,false);
  app(CurrentSite::class)->run($site,function(){
   $held=Article::where('legacy_id',10)->sole();$this->assertSame('draft',$held->status);$this->assertFalse($held->import_translation);$this->assertNotEmpty($held->legacy_data['migration_issues']);
   $empty=Article::where('legacy_id',11)->sole();$this->assertSame('',$empty->body);$this->assertSame('draft',$empty->status);
   $this->assertSame('published',Article::where('legacy_id',20)->sole()->status);$this->assertFalse(Article::where('legacy_id',12)->exists());
   $state=BulkMigrationMonitor::read(BulkMigrationMonitor::key('resilient-test','wp_'));$this->assertSame(4,$state['processed']);$this->assertSame(3,$state['imported']);$this->assertSame(1,$state['quarantined']);
  });
  $run(true,false,0,12,true);$run(true,false,0,12,true);
  $this->assertDatabaseHas('articles',['legacy_id'=>12,'title'=>'Recovered title']);
  $key=BulkMigrationMonitor::key('resilient-test|audit','wp_');$base='http://'.$site->domain.'/newsroom/wordpress-import';
  $response=$this->actingAs($owner)->get($base.'/bulk/'.$key.'/report')->assertOk();
  $this->assertStringContainsString('Quarantined',$response->streamedContent());
 }
 public function test_portable_incremental_pass_reports_changes_and_preserves_local_edits():void{
  $this->seed();$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Migration owner','email'=>'portable-owner@example.test','password'=>'test-password-123456']);
  $editor=User::create(['name'=>'Editor','email'=>'portable-editor@example.test','password'=>'test-password-123456']);
  $site->members()->attach($owner->id,['role'=>'owner']);$site->members()->attach($editor->id,['role'=>'editor']);
  Storage::fake('local');$disk=Storage::disk('local');$disk->makeDirectory('fixture');$file=$disk->path('fixture/articles.ndjson');
  $one=['id'=>301,'title'=>'First article','slug'=>'portable-first','body_html'=>'<p>Original article.</p>','published_at'=>'2025-11-20 10:00:00','language'=>'en'];
  $two=['id'=>302,'title'=>'Second article','slug'=>'portable-second','body_html'=>'<p>New article.</p>','published_at'=>'2025-11-21 10:00:00','language'=>'en'];
  file_put_contents($file,json_encode($one)."\n");
  $run=function(bool $incremental)use($site,$owner,$disk,$file){app(WordPressBulkImport::class)->run($site,$owner,new PortableCmsSource($file,'portable-test'),'portable','portable-test',$disk->path('fixture'),1,0,'en',true,false,fn($line)=>null,$incremental);};
  $run(false);
  app(CurrentSite::class)->run($site,fn()=>Article::where('legacy_id',301)->sole()->update(['title'=>'Local edit']));
  $one['body_html']='<p>Updated source article.</p>';
  file_put_contents($file,json_encode($one)."\n".json_encode($two)."\n");
  $run(true);
  $key=BulkMigrationMonitor::key('portable-test','portable');
  app(CurrentSite::class)->run($site,function()use($key){
   $this->assertSame('Local edit',Article::where('legacy_id',301)->sole()->title);
   $this->assertSame('portable:portable-test',Article::where('legacy_id',302)->sole()->legacy_data['source']);
   $state=BulkMigrationMonitor::read($key);
   $this->assertSame('completed',$state['status']);$this->assertSame(2,$state['round']);$this->assertSame(2,$state['processed']);$this->assertSame(1,$state['imported']);$this->assertSame(1,$state['review']);
  });
  $base='http://'.$site->domain.'/newsroom/wordpress-import';
  $this->actingAs($owner)->get($base.'/bulk/status')->assertOk()->assertJsonPath('runs.0.review',1)->assertJsonPath('runs.0.status','completed');
  $response=$this->get($base.'/bulk/'.$key.'/report')->assertOk()->assertDownload('bulk-migration-'.substr($key,0,12).'.csv');
  $this->assertStringContainsString('review',$response->streamedContent());
  $this->actingAs($editor)->get($base.'/bulk/status')->assertForbidden();
  $this->get($base.'/bulk/'.$key.'/report')->assertForbidden();
 }
 public function test_transient_retry_is_bounded_and_validation_is_not_retried():void{
  $calls=0;$retries=0;
  $result=MigrationRetry::run(function()use(&$calls){if(++$calls<3){$e=new \PDOException('serialization failure');$e->errorInfo=['40001',0,'test'];throw $e;}return 'ok';},function()use(&$retries){$retries++;});
  $this->assertSame('ok',$result);$this->assertSame(3,$calls);$this->assertSame(2,$retries);
  $this->assertFalse(MigrationRetry::transient(new \RuntimeException('Missing media')));
 }
}
