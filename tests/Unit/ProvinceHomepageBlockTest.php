<?php
namespace Tests\Unit;

use App\Themes\HomepageBuilder;
use PHPUnit\Framework\TestCase;

final class ProvinceHomepageBlockTest extends TestCase{
 public function test_province_component_is_optional_and_singleton():void{
  $this->assertContains('province',HomepageBuilder::SINGLETONS);
  $this->assertArrayHasKey('province',HomepageBuilder::TYPES);
  $this->assertNotContains('province',array_column(HomepageBuilder::suggested([]),'type'));
  $this->assertContains('province',array_column(HomepageBuilder::suggested(['province_news_enabled'=>true]),'type'));
  $block=['id'=>str_repeat('a',24),'type'=>'province','title'=>'प्रदेश समाचार','title_en'=>'Province News'];
  $this->assertSame([$block],HomepageBuilder::normalize([$block]));
 }
}
