<?php
namespace Tests\Unit;

use App\Themes\Design;
use PHPUnit\Framework\TestCase;

final class PublisherBrandContrastPolicyTest extends TestCase{
 public function test_white_brand_ink_is_template_default_or_explicit_publisher_opt_in():void{
  $this->assertTrue(Design::prefersWhiteBrandInk(['template'=>'nepal-hd']));
  $this->assertTrue(Design::prefersWhiteBrandInk(['template'=>'lead'],['white_brand_ink'=>true]));
  $this->assertTrue(Design::prefersWhiteBrandInk(['template'=>'classic'],['white_brand_ink'=>true]));
  $this->assertFalse(Design::prefersWhiteBrandInk(['template'=>'lead']));
  $this->assertFalse(Design::prefersWhiteBrandInk(['template'=>'lead'],['white_brand_ink'=>false]));
 }
}
