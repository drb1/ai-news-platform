<?php
namespace Tests\Feature;
use App\Editorial\CategoryClassificationCodec;
use PHPUnit\Framework\TestCase;
final class CategoryClassificationSafeguardsTest extends TestCase{
 private function classificationFixture():array{
  return [1=>['article_id'=>1,'primary'=>'news','additional'=>[],'requires_review'=>false,'reason'=>'Test classification']];
 }
 public function test_empty_content_is_flagged():void{
  $r=CategoryClassificationCodec::guard($this->classificationFixture(),[['id'=>1,'title'=>'News','body'=>' ']],['news']);
  $this->assertTrue($r[1]['requires_review']);
 }
 public function test_date_only_headline_is_flagged():void{
  $r=CategoryClassificationCodec::guard($this->classificationFixture(),[['id'=>1,'title'=>'August 28, 2014','body'=>'Some text']],['news']);
  $this->assertTrue($r[1]['requires_review']);
 }
 public function test_placeholder_is_flagged():void{
  $r=CategoryClassificationCodec::guard($this->classificationFixture(),[['id'=>1,'title'=>'News','body'=>'Lorem ipsum dolor']],['news']);
  $this->assertTrue($r[1]['requires_review']);
 }
 public function test_photo_feature_is_retained():void{
  $r=CategoryClassificationCodec::guard($this->classificationFixture(),[['id'=>1,'title'=>'समाचार (फोटो फिचर)','body'=>'काठमाडौंको कार्यक्रम']],['news','fata-facara']);
  $this->assertContains('fata-facara',$r[1]['additional']);
 }
 public function test_truncation_alone_does_not_force_review():void{
  $r=CategoryClassificationCodec::guard($this->classificationFixture(),[['id'=>1,'title'=>'News','body'=>'Some text','truncated'=>true]],['news']);
  $this->assertFalse($r[1]['requires_review']);
 }
 public function test_existing_model_review_is_preserved():void{
  $input=$this->classificationFixture();$input[1]['requires_review']=true;
  $r=CategoryClassificationCodec::guard($input,[['id'=>1,'title'=>'News','body'=>'Some text']],['news']);
  $this->assertTrue($r[1]['requires_review']);
 }
}
