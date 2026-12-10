<?php
namespace App\Editorial;

use App\Models\MediaAsset;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/** Private, disposable presentation derivatives. Never converts on HTTP requests. */
final class AdImageDelivery
{
    public const WIDTHS = [360, 720, 1440];
    public const LOGO_WIDTHS = [160, 320];
    private const VERSION = 'ad-webp-v1';

    private static function directory(MediaAsset $asset, bool $logo=false): ?string
    {
        if (!MediaObjects::owned($asset->path)) return null;
        $signature = [$asset->path, (string)$asset->updated_at, self::VERSION, $logo?'logo':'ad'];
        if (!MediaObjects::remote($asset->path)) {
            $disk = Storage::disk('local');
            if (!$disk->exists($asset->path)) return null;
            $signature[] = $disk->size($asset->path);
            $signature[] = $disk->lastModified($asset->path);
        }
        return 'sites/'.app(CurrentSite::class)->id().'/ad-derivatives/'.hash('sha256', json_encode($signature, JSON_THROW_ON_ERROR));
    }

    /** Read dimensions without fetching remote originals in a page render. */
    public static function dimensions(?string $path): ?array
    {
        if (!$path || !MediaObjects::owned($path) || MediaObjects::remote($path)) return null;
        try {
            $info = @getimagesize(Storage::disk('local')->path($path));
            return $info && $info[0]>0 && $info[1]>0 ? [(int)$info[0], (int)$info[1]] : null;
        } catch (\Throwable) { return null; }
    }

    public static function manifest(MediaAsset $asset, bool $logo=false): ?array
    {
        try {
            $dir = self::directory($asset,$logo);
            $disk = Storage::disk('local');
            if (!$dir || !$disk->exists($dir.'/manifest.json')) return null;
            $data = json_decode($disk->get($dir.'/manifest.json'), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($data) || !is_int($data['width']??null) || !is_int($data['height']??null) || $data['width']<1 || $data['height']<1 || !is_array($data['variants']??null)) return null;
            $variants=[];
            foreach ($logo?self::LOGO_WIDTHS:self::WIDTHS as $width) {
                if (isset($data['variants'][$width]) && is_int($data['variants'][$width]) && $data['variants'][$width]>0 && $data['variants'][$width]<=$width && $disk->exists($dir.'/'.$width.'.webp')) $variants[$width]=$data['variants'][$width];
            }
            if(count($variants)!==count($data['variants']))return null;
            return ['width'=>$data['width'],'height'=>$data['height'],'variants'=>$variants,'directory'=>$dir,'original_bytes'=>is_int($data['original_bytes']??null)&&$data['original_bytes']>0?$data['original_bytes']:null];
        } catch (\Throwable) { return null; }
    }

    public static function logoWidth(MediaAsset $asset): ?int
    {
        $meta=self::manifest($asset,true);
        foreach(array_reverse(self::LOGO_WIDTHS) as $width)if(isset($meta['variants'][$width]))return $width;
        return null;
    }

    public static function presentation(MediaAsset $asset): array
    {
        $meta=self::manifest($asset);
        $dimensions=$meta?[$meta['width'],$meta['height']]:self::dimensions($asset->path);
        return ['dimensions'=>$dimensions,'variants'=>$meta['variants']??[]];
    }

    /** Only call after the live advertisement visibility and tenant checks. */
    public static function variant(MediaAsset $asset, mixed $width, bool $logo=false): ?string
    {
        if (!is_string($width) || !in_array($width,array_map('strval',$logo?self::LOGO_WIDTHS:self::WIDTHS),true)) return null;
        $meta=self::manifest($asset,$logo);
        return isset($meta['variants'][(int)$width]) ? Storage::disk('local')->path($meta['directory'].'/'.$width.'.webp') : null;
    }

    private static function process(array $args, int $timeout=40): string
    {
        $p=new Process($args);
        $p->setTimeout($timeout);
        $p->mustRun();
        return $p->getOutput();
    }

    private static function limits(): array
    {
        return ['-limit','memory','96MiB','-limit','map','128MiB','-limit','disk','256MiB','-limit','thread','1','-limit','time','30'];
    }

    /** CLI only; retain the original, animation, and exact aspect ratio. */
    public static function prepare(MediaAsset $asset, bool $force=false, bool $logo=false): string
    {
        $dir=self::directory($asset,$logo);
        if (!$dir) return 'missing';
        if (!$force && (self::manifest($asset,$logo)['variants']??[])) return 'existing';
        $disk=Storage::disk('local');
        $disk->makeDirectory($dir);
        $folder=$disk->path($dir);
        if (!is_dir($folder) || disk_free_space($folder)<1024*1024*1024) throw new \RuntimeException('Insufficient derivative storage.');
        $lock=fopen($folder.'/.lock','c');
        if (!$lock) throw new \RuntimeException('Cannot lock derivative directory.');
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) return 'busy';
            if (!$force && (self::manifest($asset,$logo)['variants']??[])) return 'existing';
            return MediaObjects::withFile($asset->path,function(string $source) use($folder,$logo,$asset) {
                $info=@getimagesize($source);
                $bytes=filesize($source);
                if (!$info || !$bytes || $bytes>10*1024*1024 || $info[0]>4096 || $info[1]>4096 || $info[0]<1 || $info[1]<1) throw new \RuntimeException('Unsupported advertisement dimensions or size.');
                $format=match($info[2]) {IMAGETYPE_GIF=>'gif',IMAGETYPE_PNG=>'png',IMAGETYPE_JPEG=>'jpeg',IMAGETYPE_WEBP=>'webp',default=>null};
                if (!$format) throw new \RuntimeException('Unsupported advertisement format.');
                $input=$format.':'.$source;
                $gif=$format==='gif'?AnimatedAdImage::gifMetadata($source):null;
                $frames=$gif?null:trim(self::process(array_merge(['identify'],self::limits(),['-ping','-format','%n:%T\n',$input]),20));
                $count=$gif?$gif['frames']:(int)strtok($frames,":");
                if (!$gif && ($count<1 || $count>300)) throw new \RuntimeException('Unsupported advertisement frame count.');
                $manifest=['width'=>$info[0],'height'=>$info[1],'original_bytes'=>$bytes,'variants'=>[]];
                $previous=self::manifest($asset,$logo);
                $seen=[];$failed=0;$reason=null;
                foreach($logo?self::LOGO_WIDTHS:self::WIDTHS as $width) {
                    $actual=min($width,$info[0]);
                    if (isset($seen[$actual]) || (!$logo && $width===360 && $info[0]/$info[1]>3)) continue;
                    $seen[$actual]=true;
                    $tmp=$folder.'/'.bin2hex(random_bytes(12)).'.webp';
                    try {
                        if($gif){
                            if(!AnimatedAdImage::convert($source,$tmp,$width,$gif))continue;
                            $convertedFrames=null;
                        }else{
                        $args=array_merge(['convert'],self::limits(),[$input]);
                        if ($count>1) $args[]='-coalesce';
                        $args=array_merge($args,['-resize',$width.'x>','-quality','76','-define','webp:method=4','webp:'.$tmp]);
                        self::process($args);
                        $convertedFrames=trim(self::process(array_merge(['identify'],self::limits(),['-ping','-format','%n:%T\n','webp:'.$tmp]),20));
                        }
                        $out=@getimagesize($tmp);
                        if (!$out || $out[2]!==IMAGETYPE_WEBP || $out[0]!==$actual || abs($out[1]-round($info[1]*$actual/$info[0]))>1 || (!$gif && $convertedFrames!==$frames) || filesize($tmp)>=$bytes) continue;
                        if (!rename($tmp,$folder.'/'.$width.'.webp')) throw new \RuntimeException('Cannot publish derivative.');
                        $manifest['variants'][$width]=$out[0];
                    } catch (\Throwable $e) { $failed++;$reason=$e instanceof \Symfony\Component\Process\Exception\ProcessTimedOutException?'encoder timeout':($e instanceof \Symfony\Component\Process\Exception\ProcessFailedException?'encoder process failed':'validation or storage error'); } finally { if (is_file($tmp)) unlink($tmp); }
                }
                if(!$manifest['variants'] && $failed)throw new \RuntimeException('All variants failed: '.$reason);
                // Keep prior accepted widths when a forced retry cannot improve them.
                if($previous)$manifest['variants'] += $previous['variants'];
                if(!$manifest['variants'] && is_file($folder.'/manifest.json'))return 'original retained';
                $tmp=$folder.'/'.bin2hex(random_bytes(12)).'.json';
                try {
                    if (file_put_contents($tmp,json_encode($manifest,JSON_THROW_ON_ERROR))===false || !rename($tmp,$folder.'/manifest.json')) throw new \RuntimeException('Cannot save derivative metadata.');
                } finally { if (is_file($tmp)) unlink($tmp); }
                return $manifest['variants']?'prepared':'original retained';
            });
        } finally { fclose($lock); }
    }
}
