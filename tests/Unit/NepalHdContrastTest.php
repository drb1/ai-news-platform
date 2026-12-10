<?php
namespace Tests\Unit;

use App\Themes\Design;
use PHPUnit\Framework\TestCase;

final class NepalHdContrastTest extends TestCase{
 public function test_filled_control_background_supports_white_text():void{
  foreach(['#e8172d','#ff0000','#ffffff','#113e68','#000000','#de1c3e','#ffff00'] as $original){
   $background=Design::whiteInkBackground($original);
   $luminance=0;
   foreach([1=>.2126,3=>.7152,5=>.0722] as $i=>$weight){
    $v=hexdec(substr($background,$i,2))/255;
    $luminance+=$weight*($v<=.04045?$v/12.92:pow(($v+.055)/1.055,2.4));
   }
   $this->assertGreaterThanOrEqual(4.5,1.05/($luminance+.05),$original);
   $this->assertSame('#ffffff',Design::ink($background));
  }
  $this->assertSame('#113e68',Design::whiteInkBackground('#113e68'));
  $this->assertSame('#000000',Design::whiteInkBackground('#000000'));
 }
}
