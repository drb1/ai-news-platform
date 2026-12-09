<?php
namespace App\Editorial;

use Symfony\Component\Process\Process;

/** GIF-specific offline encoder. Bound source, canvas, frames, process resources and output. */
final class AnimatedAdImage
{
    private const MAX_BYTES=10485760;
    private const MAX_FRAMES=2000;
    private const MAX_PIXELS=1000000000;

    private static function read(string $bytes,int &$offset,int $length):string
    {
        if($length<0 || $offset+$length>strlen($bytes))throw new \RuntimeException('Truncated animation.');
        $value=substr($bytes,$offset,$length);$offset+=$length;return $value;
    }
    private static function u16(string $s):int{return unpack('v',$s)[1];}
    private static function subBlocks(string $bytes,int &$offset):void
    {
        while(($size=ord(self::read($bytes,$offset,1)))!==0)self::read($bytes,$offset,$size);
    }

    /** Inspect container metadata without allocating decoded frames. */
    public static function gifMetadata(string $path):array
    {
        $size=filesize($path);
        if(!$size||$size>self::MAX_BYTES)throw new \RuntimeException('GIF source exceeds byte budget.');
        $bytes=file_get_contents($path);$p=0;
        if(!is_string($bytes)||!in_array(self::read($bytes,$p,6),['GIF87a','GIF89a'],true))throw new \RuntimeException('Invalid GIF.');
        $screen=self::read($bytes,$p,7);
        $w=self::u16(substr($screen,0,2));$h=self::u16(substr($screen,2,2));$packed=ord($screen[4]);
        if(!$w||!$h||$w>4096||$h>4096)throw new \RuntimeException('GIF canvas exceeds budget.');
        if($packed&128)self::read($bytes,$p,3*(2**(($packed&7)+1)));
        $count=0;$duration=0;$delay=0;$loop=1;
        while(true){
            $type=ord(self::read($bytes,$p,1));
            if($type===0x3b)break;
            if($type===0x21){
                $label=ord(self::read($bytes,$p,1));
                if($label===0xf9){
                    if(self::read($bytes,$p,1)!=="\x04")throw new \RuntimeException('Invalid GIF frame delay.');
                    $gce=self::read($bytes,$p,4);$delay=self::u16(substr($gce,1,2))*10;
                    if(self::read($bytes,$p,1)!=="\0")throw new \RuntimeException('Invalid GIF control terminator.');
                }elseif($label===0xff){
                    $n=ord(self::read($bytes,$p,1));
                    if(!$n)continue;
                    $app=self::read($bytes,$p,$n);
                    if(in_array($app,['NETSCAPE2.0','ANIMEXTS1.0'],true)){
                        if(self::read($bytes,$p,1)!=="\x03")throw new \RuntimeException('Invalid GIF loop extension.');
                        $data=self::read($bytes,$p,3);
                        if($data[0]!=="\x01")throw new \RuntimeException('Invalid GIF loop count.');
                        $n=self::u16(substr($data,1));$loop=$n===0?0:min(65535,$n+1);
                    }
                    self::subBlocks($bytes,$p);
                }else{
                    if($label===0x01)throw new \RuntimeException('GIF text extension is unsupported.');
                    self::subBlocks($bytes,$p);
                }
                continue;
            }
            if($type!==0x2c)throw new \RuntimeException('Invalid GIF frame block.');
            $frame=self::read($bytes,$p,9);
            $x=self::u16(substr($frame,0,2));$y=self::u16(substr($frame,2,2));
            $fw=self::u16(substr($frame,4,2));$fh=self::u16(substr($frame,6,2));
            if(!$fw||!$fh||$x+$fw>$w||$y+$fh>$h)throw new \RuntimeException('GIF frame exceeds canvas.');
            if(++$count>self::MAX_FRAMES||$count*$w*$h>self::MAX_PIXELS)throw new \RuntimeException('GIF animation exceeds frame or pixel budget.');
            $duration+=$delay<=10?100:$delay;$delay=0;
            if($duration>1800000)throw new \RuntimeException('GIF duration exceeds budget.');
            $packed=ord($frame[8]);if($packed&128)self::read($bytes,$p,3*(2**(($packed&7)+1)));
            self::read($bytes,$p,1);self::subBlocks($bytes,$p);
        }
        if(!$count)throw new \RuntimeException('GIF has no frames.');
        return ['width'=>$w,'height'=>$h,'frames'=>$count,'duration'=>$duration,'loop'=>$loop];
    }

    /** Check container timing rather than demanding identical encoded frame count. */
    public static function validAnimation(string $path,array $source):bool
    {
        $size=filesize($path);
        if(!$size||$size>self::MAX_BYTES)return false;
        $bytes=file_get_contents($path);
        if(!is_string($bytes)||strlen($bytes)<12||substr($bytes,0,4)!=='RIFF'||substr($bytes,8,4)!=='WEBP'||unpack('V',substr($bytes,4,4))[1]+8!==strlen($bytes))return false;
        $p=12;$frames=0;$duration=0;$loop=null;
        while($p<strlen($bytes)){
            $kind=self::read($bytes,$p,4);
            $n=unpack('V',self::read($bytes,$p,4))[1];
            $chunk=self::read($bytes,$p,$n);
            if($n%2)self::read($bytes,$p,1);
            if($kind==='ANIM'){
                if($n!==6||$loop!==null)return false;
                $loop=self::u16(substr($chunk,4,2));
            }elseif($kind==='ANMF'){
                if($n<16)return false;
                $frames++;
                $duration+=unpack('V',substr($chunk,12,3)."\0")[1];
            }
        }
        if($source['frames']===1)return $frames===0;
        return $frames>=2 && $loop===$source['loop'] && $duration===$source['duration'];
    }

    private static function run(array $args,int $timeout):void
    {
        $process=new Process(array_merge(['prlimit','--as=536870912','--fsize=33554432','--cpu=85','--'],$args));
        $process->setTimeout($timeout);
        $process->mustRun();
    }

    public static function convert(string $source,string $target,int $width,array $meta):bool
    {
        $resized=$target.'.gif';
        try{
            $input=$source;
            if($meta['width']>$width){
                self::run(['gifsicle','--conserve-memory','--resize-fit',$width.'x4096','--resize-method','mix','--output',$resized,$source],90);
                $scaled=self::gifMetadata($resized);
                if($scaled['frames']!==$meta['frames']||$scaled['duration']!==$meta['duration']||$scaled['loop']!==$meta['loop'])return false;
                $input=$resized;
            }
            self::run(['gif2webp','-lossy','-q','72','-m','3','-metadata','icc',$input,'-o',$target],90);
            return self::validAnimation($target,$meta);
        }finally{if(is_file($resized))unlink($resized);}
    }
}
