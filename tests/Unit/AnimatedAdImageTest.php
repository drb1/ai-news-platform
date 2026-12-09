<?php
namespace Tests\Unit;

use App\Editorial\AnimatedAdImage;
use PHPUnit\Framework\TestCase;

final class AnimatedAdImageTest extends TestCase
{
    private function fixture(int $frames,int $loop=0):string
    {
        $gif="GIF89a".pack('vvCCC',2,1,128,0,0)."\x00\x00\x00\xff\xff\xff";
        $gif.="\x21\xff\x0bNETSCAPE2.0\x03\x01".pack('v',$loop)."\0";
        for($i=0;$i<$frames;$i++){
            $gif.="\x21\xf9\x04\x00".pack('v',$i%2?5:10)."\0\0";
            $gif.="\x2c".pack('vvvvC',0,0,2,1,0)."\x02\x02\x44\x0a\0";
        }
        return $gif."\x3b";
    }
    public function test_long_gif_metadata_is_bounded_and_preserves_loop_and_timing():void
    {
        $path=tempnam(sys_get_temp_dir(),'ad-gif-');
        try{
            file_put_contents($path,$this->fixture(400,2));
            $this->assertSame(['width'=>2,'height'=>1,'frames'=>400,'duration'=>30000,'loop'=>3],AnimatedAdImage::gifMetadata($path));
            file_put_contents($path,$this->fixture(2001));
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('GIF animation exceeds frame or pixel budget.');
            AnimatedAdImage::gifMetadata($path);
        }finally{unlink($path);}
    }
    public function test_truncated_gif_is_rejected():void
    {
        $path=tempnam(sys_get_temp_dir(),'ad-gif-');
        try{
            file_put_contents($path,substr($this->fixture(2),0,-4));
            $this->expectException(\RuntimeException::class);
            AnimatedAdImage::gifMetadata($path);
        }finally{unlink($path);}
    }
}
