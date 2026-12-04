<?php
namespace Tests\Feature;
use App\Import\{WordPressExport,LegacyMedia};
use Tests\TestCase;
final class ResilientWordPressExportTest extends TestCase{
 public function test_empty_content_is_held_and_bad_date_quarantined_without_inventing_text():void{
  $row=['ID'=>158,'post_type'=>'post','post_status'=>'publish','post_password'=>'','post_title'=>'Original headline','post_content'=>'','post_excerpt'=>'','post_name'=>'original','post_date_gmt'=>'2012-10-16 12:06:35'];
  $tables=['posts'=>[$row,array_replace($row,['ID'=>159,'post_title'=>'Valid','post_content'=>'<p>Real text</p>','post_name'=>'valid']),array_replace($row,['ID'=>160,'post_date_gmt'=>'0000-00-00 00:00:00'])]];
  $data=app(WordPressExport::class)->readTablesResilient($tables,'wp_','en');
  $rows=array_column($data['articles'],null,'legacy_id');
  $this->assertSame('',$rows[158]['body']);$this->assertNotEmpty($rows[158]['migration_issues']);$this->assertArrayNotHasKey('migration_issues',$rows[159]);
  $this->assertSame(160,$data['quarantine'][0]['id']);
  $this->expectExceptionMessage('empty title or sanitized body');app(WordPressExport::class)->readTables(['posts'=>[$row]],'wp_','en');
 }
 public function test_derivatives_require_matching_metadata_and_safe_paths():void{
  $meta=serialize(['file'=>'2012/11/original.jpg','sizes'=>['small'=>['file'=>'original-150x150.jpg','width'=>150,'height'=>150],'large'=>['file'=>'original-600x400.jpg','width'=>600,'height'=>400],'bad'=>['file'=>'../secret.jpg','width'=>1000,'height'=>1000]]]);
  $this->assertSame(['2012/11/original-600x400.jpg','2012/11/original-150x150.jpg'],LegacyMedia::candidates('2012/11/original.jpg',$meta));
  $this->assertSame([],LegacyMedia::candidates('2012/11/different.jpg',$meta));
 }
}
