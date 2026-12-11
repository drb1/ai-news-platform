<?php
namespace Tests\Feature;
use App\Editorial\{CategoryArchiveBudget,CategoryClassificationCodec};
use PHPUnit\Framework\TestCase;
final class CategoryArchiveBudgetTest extends TestCase{
 public function test_pilot_cost_in_millionths_of_usd():void{
  $this->assertSame(5537,CategoryArchiveBudget::actual(6132,2002,250000,2000000));
 }
 public function test_reservation_covers_sample():void{
  $this->assertGreaterThan(5537,CategoryArchiveBudget::reserve(40000,12000,250000,2000000));
 }
 public function test_invalid_rate_rejected():void{
  $this->expectException(\RuntimeException::class);
  CategoryArchiveBudget::reserve(40000,12000,0,2000000);
 }
 public function test_generic_news_is_removed_from_additional_categories():void{
  $data=['results'=>[['article_id'=>1,'primary'=>'uk','additional'=>['news','politics'],'requires_review'=>false,'reason'=>'UK event']]];
  $response=['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
  $this->assertSame(['politics'],CategoryClassificationCodec::decode($response,[1],['uk','news','politics'])[1]['additional']);
 }
}
