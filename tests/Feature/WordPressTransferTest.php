<?php
namespace Tests\Feature;
use App\Models\{Article,User,Website,WordPressTransfer,WordPressTransferItem};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class WordPressTransferTest extends TestCase{
 use RefreshDatabase;
 private function fixtures():array{
  $this->seed();Storage::fake('local');$site=Website::firstOrFail();
  $owner=User::create(['name'=>'Transfer owner','email'=>'transfer-owner@example.test','password'=>'test-password-123456']);$site->members()->attach($owner->id,['role'=>'owner']);
  $secret=str_repeat('a',64);
  $t=app(CurrentSite::class)->run($site,fn()=>WordPressTransfer::create(['user_id'=>$owner->id,'session_version'=>(int)$owner->session_version,'token_hash'=>hash('sha256',$secret),'expires_at'=>now()->addDay(),'language'=>'en']));
  return [$site,$owner,$t,$t->id.'.'.$secret,'http://'.$site->domain];
 }
 private function row(int $id,string $body='Original content'):array{
  return ['op'=>'article','article'=>['ID'=>$id,'post_type'=>'post','post_status'=>'publish','post_password'=>'','post_title'=>'Original headline '.$id,'post_content'=>'<p>'.$body.'</p>','post_name'=>'wp-transfer-'.$id,'post_date_gmt'=>'2020-01-01 12:00:00','legacy_permalink'=>'https://old.example/archives/'.$id],'media'=>[]];
 }
 public function test_two_pass_transfer_is_idempotent_and_needs_editorial_release():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();$endpoint=$host.'/migration/wordpress/receive';$wizard=$host.'/newsroom/wordpress-import/transfer/'.$t->id;
  $push=fn($d)=>$this->postJson($endpoint,$d,['Authorization'=>'Bearer '.$token]);
  $this->postJson($endpoint,['op'=>'status'])->assertUnauthorized();
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>90002,'total'=>2])->assertOk()->assertJsonPath('status','preflight');
  $row=$this->row(90001);$held=$this->row(90002,'Original text <img src="https://old.example/wp-content/uploads/2020/01/missing.jpg">');
  $push($row)->assertOk()->assertJsonPath('audited',1);$push($row)->assertOk()->assertJsonPath('audited',1);
  $push(['op'=>'finish'])->assertStatus(409);
  $push($held)->assertOk()->assertJsonPath('held',1);$push(['op'=>'finish'])->assertOk()->assertJsonPath('status','awaiting_approval');
  $this->assertDatabaseMissing('articles',['legacy_id'=>90001]);$push($row)->assertStatus(409);
  $this->actingAs($owner)->post($wizard.'/approve',['confirm'=>1])->assertRedirect();
  $push($this->row(90001,'Changed source'))->assertStatus(409);
  $push($held)->assertStatus(409);
  $row['article']['metadata']=[['key'=>'post_views_count','value'=>'42']];$push($row)->assertOk()->assertJsonPath('processed',1);$push($row)->assertOk()->assertJsonPath('processed',1);
  $push($held)->assertOk()->assertJsonPath('processed',2);$push(['op'=>'finish'])->assertOk()->assertJsonPath('status','completed');
  $items=app(CurrentSite::class)->run($site,fn()=>WordPressTransferItem::where('wordpress_transfer_id',$t->id)->orderBy('legacy_id')->get());
  $this->assertSame('imported_ready',$items[0]->state);$this->assertSame('imported_held',$items[1]->state);
  $this->assertDatabaseHas('articles',['legacy_id'=>90001,'status'=>'draft','import_translation'=>false]);
  $this->get($wizard)->assertOk()->assertSee('Publish selected drafts');
  $this->post($wizard.'/release',['items'=>[$items[0]->id,$items[1]->id],'confirm'=>1])->assertRedirect();
  app(CurrentSite::class)->run($site,function(){
   $a=Article::where('legacy_id',90001)->sole();$this->assertSame('published',$a->status);$this->assertSame('2020-01-01 12:00:00',$a->published_at->format('Y-m-d H:i:s'));$this->assertTrue($a->import_translation);
   $h=Article::where('legacy_id',90002)->sole();$this->assertSame('draft',$h->status);$this->assertFalse($h->import_translation);
  });
 }
 public function test_invalid_tenant_token_revocation_and_source_media_restrictions():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();$endpoint=$host.'/migration/wordpress/receive';$wizard=$host.'/newsroom/wordpress-import/transfer/'.$t->id;
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other website','domain'=>'other-transfer.example.test','active'=>true]);
  $this->postJson('http://'.$other->domain.'/migration/wordpress/receive',['op'=>'status'],['Authorization'=>'Bearer '.$token])->assertUnauthorized();
  $push=fn($d)=>$this->postJson($endpoint,$d,['Authorization'=>'Bearer '.$token]);
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>90001,'total'=>1])->assertOk();
  $row=$this->row(90001);$row['media']=[['path'=>'../../secret.jpg','data'=>base64_encode('not an image')]];
  $push($row)->assertStatus(422);
  $this->actingAs($owner)->get($host.'/newsroom/wordpress-import/transfer/plugin')->assertOk()->assertDownload('news-platform-migration.zip');
  $this->post($wizard.'/revoke')->assertRedirect();$push(['op'=>'status'])->assertUnauthorized();
  $this->assertDatabaseMissing('articles',['legacy_id'=>90001]);
 }
 public function test_duplicate_create_resumes_existing_transfer_and_renewal_keeps_cursor():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();
  $wizard=$host.'/newsroom/wordpress-import/transfer';$existing=$wizard.'/'.$t->id;$receiver=$host.'/migration/wordpress/receive';
  $push=fn($d)=>$this->postJson($receiver,$d,['Authorization'=>'Bearer '.$token]);
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>90002,'total'=>2])->assertOk();
  $push($this->row(90001))->assertOk()->assertJsonPath('audited',1);
  $this->actingAs($owner)->get($wizard)->assertRedirect($existing);
  $this->get($existing)->assertOk()->assertSee('Rotate / renew token')->assertDontSee('Create transfer token');
  $this->post($wizard,['language'=>'ne'])->assertRedirect($existing)->assertSessionHas('notice');
  $this->assertDatabaseCount('wordpress_transfers',1);
  app(CurrentSite::class)->run($site,function()use($t){
   $fresh=$t->fresh();$this->assertSame('en',$fresh->language);$this->assertSame(1,$fresh->audited);$this->assertSame(90001,$fresh->audit_cursor);$this->assertSame($t->token_hash,$fresh->token_hash);
   $fresh->update(['expires_at'=>now()->subMinute()]);
  });
  $this->get($existing)->assertOk()->assertSee('Token expired.');
  $renewal=$this->post($existing.'/rotate')->assertOk()->assertSee('Copy this token now');
  $this->assertSame(1,preg_match('/value="('.$t->id.'\.[a-f0-9]{64})"/',$renewal->getContent(),$m));
  $push(['op'=>'status'])->assertUnauthorized();
  $this->postJson($receiver,['op'=>'status'],['Authorization'=>'Bearer '.$m[1]])->assertOk()->assertJsonPath('audited',1)->assertJsonPath('audit_cursor',90001);
  $this->post($existing.'/revoke')->assertRedirect();
  $this->get($wizard)->assertOk()->assertSee('Create transfer token');
  $this->post($wizard,['language'=>'ne'])->assertOk()->assertSee('Copy this token now');
  $this->assertDatabaseCount('wordpress_transfers',2);
 }
 public function test_transfer_creation_rate_limit_is_isolated_and_returns_actionable_feedback():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();
  $wizard=$host.'/newsroom/wordpress-import/transfer';$existing=$wizard.'/'.$t->id;
  $this->actingAs($owner);
  // A generic authenticated CMS rate-limit bucket must not block token creation.
  $key=sha1((string)$owner->id);
  \Illuminate\Support\Facades\RateLimiter::clear($key);
  for($i=0;$i<6;$i++)\Illuminate\Support\Facades\RateLimiter::hit($key,60);
  try{
   for($i=0;$i<10;$i++)$this->post($wizard,['language'=>'ne'])->assertRedirect($existing);
   $this->post($wizard,['language'=>'ne'])->assertRedirect($wizard)->assertSessionHas('notice',fn($message)=>str_contains($message,'Your transfer and progress are unchanged.'))->assertHeader('Retry-After');
   $this->postJson($wizard,['language'=>'ne'])->assertStatus(429)->assertJsonStructure(['message','retry_after']);
   // Token rotation remains available even when repeated creation is throttled.
   $this->post($existing.'/rotate')->assertOk()->assertSee('Copy this token now');
   $this->assertDatabaseCount('wordpress_transfers',1);
   $this->assertDatabaseHas('wordpress_transfers',['id'=>$t->id,'status'=>'created','audited'=>0,'processed'=>0]);
   $this->travel(61)->seconds();
   $this->post($wizard,['language'=>'ne'])->assertRedirect($existing);
   $this->travelBack();
  }finally{\Illuminate\Support\Facades\RateLimiter::clear($key);}
 }
 public function test_live_progress_is_owner_only_and_tracks_committed_state():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();
  $url=$host.'/newsroom/wordpress-import/transfer/'.$t->id.'/progress';
  $this->get($url)->assertRedirect();
  $this->actingAs($owner)->get($url)->assertOk()->assertSee('data-state="created"',false)->assertDontSee($token)->assertDontSee($t->token_hash);
  app(CurrentSite::class)->run($site,fn()=>$t->update(['status'=>'awaiting_approval','total'=>20,'audited'=>20,'ready'=>19,'held'=>1]));
  $this->get($url)->assertOk()->assertSee('data-state="awaiting_approval"',false)->assertSee('Approve import')->assertSee('Preflight 20 / 20')->assertSee('19 ready');
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Other live site','domain'=>'other-live.example.test','active'=>true]);
  $other->members()->attach($owner->id,['role'=>'owner']);
  $this->get('http://'.$other->domain.'/newsroom/wordpress-import/transfer/'.$t->id.'/progress')->assertNotFound();
  $editor=User::create(['name'=>'Editor','email'=>'transfer-live-editor@example.test','password'=>'test-password-123456']);
  $site->members()->attach($editor->id,['role'=>'editor']);
  $this->actingAs($editor)->get($url)->assertForbidden();
 }
 public function test_approval_keeps_preflight_cursor_and_import_progress_lists_processed_records():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();$wizard=$host.'/newsroom/wordpress-import/transfer/'.$t->id;
  $push=fn($d)=>$this->postJson($host.'/migration/wordpress/receive',$d,['Authorization'=>'Bearer '.$token]);
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>90002,'total'=>2])->assertOk();
  $push($this->row(90001))->assertOk();$push($this->row(90002))->assertOk();
  $push(['op'=>'finish'])->assertJsonPath('status','awaiting_approval');
  $push(['op'=>'status'])->assertJsonPath('audited',2)->assertJsonPath('import_cursor',0);
  $this->actingAs($owner)->post($wizard.'/approve',['confirm'=>1])->assertRedirect();
  $this->post($wizard.'/approve',['confirm'=>1])->assertRedirect();
  $push(['op'=>'status'])->assertJsonPath('status','importing')->assertJsonPath('audited',2);
  $this->get($wizard.'/progress')->assertOk()->assertSee('waiting for the first source record')->assertDontSee('Original headline 90002');
  $push($this->row(90001))->assertJsonPath('processed',1);
  $this->get($wizard.'/progress')->assertOk()->assertSee('Drafts created: 1')->assertSee('Recently processed import records')->assertSee('Original headline 90001')->assertDontSee('Original headline 90002');
  $push($this->row(90002))->assertJsonPath('processed',2);$push(['op'=>'finish'])->assertJsonPath('status','completed');
  $this->assertDatabaseHas('articles',['legacy_id'=>90001,'status'=>'draft']);
  $this->assertDatabaseHas('articles',['legacy_id'=>90002,'status'=>'draft']);
 }
 public function test_wizard_actions_never_redirect_to_logo_or_previous_asset():void{
  [$site,$owner,$t,$token,$host]=$this->fixtures();
  $index=$host.'/newsroom/wordpress-import/transfer';$wizard=$index.'/'.$t->id;$logo=$host.'/branding/logo';
  $push=fn($d)=>$this->postJson($host.'/migration/wordpress/receive',$d,['Authorization'=>'Bearer '.$token]);
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>90001,'total'=>1])->assertOk();
  $push($this->row(90001))->assertOk();$push(['op'=>'finish'])->assertOk();
  $this->actingAs($owner);
  $previous=fn()=> $this->withSession(['_previous'=>['url'=>$logo]]);
  $previous()->post($index,['language'=>'invalid'])->assertRedirect($index)->assertSessionHasErrors('language');
  $previous()->post($wizard.'/approve',[])->assertRedirect($wizard)->assertSessionHasErrors('confirm');
  $previous()->post($wizard.'/approve',['confirm'=>1])->assertRedirect($wizard)->assertSessionHas('notice');
  $push($this->row(90001))->assertOk();$push(['op'=>'finish'])->assertOk();
  $item=app(CurrentSite::class)->run($site,fn()=>WordPressTransferItem::where('wordpress_transfer_id',$t->id)->sole());
  $previous()->post($wizard.'/release',[])->assertRedirect($wizard)->assertSessionHasErrors('items');
  $previous()->post($wizard.'/release',['items'=>[$item->id],'confirm'=>1])->assertRedirect($wizard)->assertSessionHas('notice');
  $this->assertDatabaseHas('articles',['legacy_id'=>90001,'status'=>'published']);
  $new=app(CurrentSite::class)->run($site,fn()=>WordPressTransfer::create(['user_id'=>$owner->id,'session_version'=>(int)$owner->session_version,'token_hash'=>hash('sha256',str_repeat('b',64)),'expires_at'=>now()->addDay(),'language'=>'en']));
  $previous()->post($index.'/'.$new->id.'/revoke')->assertRedirect($index.'/'.$new->id)->assertSessionHas('notice');
  $this->assertDatabaseHas('wordpress_transfers',['id'=>$new->id,'status'=>'revoked']);
  $previous()->post($host.'/newsroom/wordpress-import/preview',[])->assertRedirect($host.'/newsroom/wordpress-import')->assertSessionHasErrors('export');
  $previous()->post($host.'/newsroom/wordpress-import/recovery/placeholder',['asset_id'=>'bad'])->assertRedirect($host.'/newsroom/wordpress-import/recovery')->assertSessionHasErrors('asset_id');
  $previous()->post($host.'/newsroom/wordpress-import/recovery/placeholder',[])->assertRedirect($host.'/newsroom/wordpress-import/recovery')->assertSessionHas('notice');
 }

 public function test_incremental_connector_uses_completed_baseline_and_never_restores_or_overwrites_history():void{
  [$site,$owner,$previous,$unused,$host]=$this->fixtures();
  config(['lnn.deployment_role'=>'production']);
  $index=$host.'/newsroom/wordpress-import/transfer';
  $endpoint=$host.'/migration/wordpress/receive';
  $historical=$this->row(383);
  $before=app(CurrentSite::class)->run($site,function()use($previous,$owner,$historical){
   \App\Models\Category::firstOrCreate(['slug'=>'incremental-known'],['name_en'=>'Known','name_ne'=>'Known']);
   $source=app(\App\Import\WordPressExport::class)->readRows([$historical['article']],'en');
   $migration=app(\App\Import\WordPressMigration::class);
   $job=$migration->preview($source,null,true,false,$owner->id);
   $migration->advance($job->id,$owner->id);
   $a=Article::where('legacy_id',383)->sole();
   $a->update(['title'=>'Local editorial correction','status'=>'published','revision'=>2]);
   $previous->update(['status'=>'completed','source_url'=>'https://old.example/','through'=>384,'total'=>2,'audited'=>2,'processed'=>2,'audit_cursor'=>384,'import_cursor'=>384,'quarantined'=>1]);
   return $a->fresh()->getRawOriginal();
  });
  $this->actingAs($owner)->get($index)->assertOk()->assertSee('Incremental — new articles only');
  $response=$this->post($index,['mode'=>'incremental','language'=>'ne','fallback_category'=>'incremental-known'])->assertOk();
  $token=$response->viewData('token');
  $this->assertIsString($token);
  $t=app(CurrentSite::class)->run($site,fn()=>WordPressTransfer::latest('id')->firstOrFail());
  $this->assertSame(384,$t->incremental_baseline);$this->assertSame('en',$t->language);
  $push=fn($d)=>$this->postJson($endpoint,$d,['Authorization'=>'Bearer '.$token]);
  $push(['op'=>'begin','source_url'=>'https://old.example/','through'=>386,'total'=>4])->assertStatus(422);
  $push(['op'=>'begin','incremental_protocol'=>1,'source_url'=>'https://wrong.example/','through'=>386,'total'=>4])->assertStatus(409);
  $push(['op'=>'begin','incremental_protocol'=>1,'source_url'=>'https://old.example/','through'=>386,'total'=>4])->assertOk()->assertJsonPath('incremental_baseline',384);
  $changed=$this->row(383,'Changed at source');
  $missingHistorical=$this->row(384);
  $clean=$this->row(385);
  $clean['article']['categories_and_tags']=[['id'=>1,'name'=>'Known','slug'=>'incremental-known','taxonomy'=>'category','parent'=>0]];
  $held=$this->row(386);
  $held['article']['categories_and_tags']=[['id'=>2,'name'=>'Unknown','slug'=>'incremental-unknown','taxonomy'=>'category','parent'=>0]];
  foreach([$changed,$missingHistorical,$clean,$held] as $row)$push($row)->assertOk();
  $push(['op'=>'finish'])->assertOk()->assertJsonPath('status','awaiting_approval')->assertJsonPath('existing',1)->assertJsonPath('quarantined',1)->assertJsonPath('ready',1)->assertJsonPath('held',1);
  $this->assertDatabaseMissing('articles',['website_id'=>$site->id,'legacy_id'=>385]);
  $this->post($index.'/'.$t->id.'/approve',['confirm'=>1])->assertRedirect();
  foreach([$changed,$missingHistorical,$clean,$held] as $row)$push($row)->assertOk();
  $push(['op'=>'finish'])->assertOk()->assertJsonPath('status','completed');
  $items=app(CurrentSite::class)->run($site,fn()=>WordPressTransferItem::where('wordpress_transfer_id',$t->id)->get()->keyBy('legacy_id'));
  $this->assertSame('existing',$items->get(383)->state);
  $this->assertStringContainsString('Source changed',$items->get(383)->report['details']);
  $this->assertSame('quarantined',$items->get(384)->state);
  $this->assertSame('imported_ready',$items->get(385)->state);
  $this->assertSame('imported_held',$items->get(386)->state);
  app(CurrentSite::class)->run($site,function()use($before){
   $this->assertSame($before,Article::where('legacy_id',383)->sole()->getRawOriginal());
   $this->assertFalse(Article::where('legacy_id',384)->exists());
   $this->assertFalse(\App\Models\Category::where('slug','incremental-unknown')->exists());
   $new=Article::where('legacy_id',385)->sole();$this->assertSame('draft',$new->status);$this->assertFalse($new->import_translation);
   $held=Article::where('legacy_id',386)->sole();$this->assertSame('draft',$held->status);$this->assertSame('incremental-known',$held->category->slug);
  });
  $this->post($index.'/'.$t->id.'/release',['items'=>[$items->get(385)->id,$items->get(386)->id],'confirm'=>1])->assertRedirect();
  $this->assertDatabaseHas('articles',['website_id'=>$site->id,'legacy_id'=>385,'status'=>'published']);
  $this->assertDatabaseHas('articles',['website_id'=>$site->id,'legacy_id'=>386,'status'=>'draft']);
  $this->post($index,['mode'=>'incremental','language'=>'en','fallback_category'=>'incremental-known'])->assertOk();
  $next=app(CurrentSite::class)->run($site,fn()=>WordPressTransfer::latest('id')->firstOrFail());
  $this->assertSame(386,$next->incremental_baseline);
 }
}
