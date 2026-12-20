<?php
namespace App\Editorial;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

/** Advertisements can use private original video assets without image transcoding. */
final class AdCreative
{
    public const VIDEO_MAX_KB = 20480;
    public const VIDEO_TYPES = ['video/mp4'=>'mp4', 'video/webm'=>'webm'];

    public static function upload(UploadedFile $file): string
    {
        $ext = self::VIDEO_TYPES[$file->getMimeType()] ?? null;
        if (!$ext) return MediaObjects::upload($file, 'library');
        $path = MediaObjects::newPath('library', Str::uuid().'.'.$ext);
        $stream = fopen($file->getRealPath(), 'rb');
        if (!$stream) throw new \RuntimeException('Cannot read uploaded video.');
        try { MediaObjects::put($path, $stream); }
        finally { fclose($stream); }
        // Dimensions are available from the upload before any public video request.
        try {
            if ($dimensions=self::probeFile($file->getRealPath(),$ext)) Cache::store('file')->forever(self::dimensionKey($path),$dimensions);
        } catch (\Throwable) { /* a probe failure must not discard a valid creative */ }
        return $path;
    }

    private static function dimensionKey(string $path): string
    {
        return 'ad-layout-dimensions-v1:'.hash('sha256',$path);
    }

    /** Probe only bounded private originals. No video decode/transcode or external URLs. */
    private static function probeFile(string $file, string $ext): ?array
    {
        if (!is_file($file)) return null;
        if (!in_array($ext,['mp4','webm'],true)) {
            $info=@getimagesize($file);
            return $info && $info[0]>0 && $info[1]>0 ? [(int)$info[0],(int)$info[1]] : null;
        }
        $process=new Process(['ffprobe','-v','error','-protocol_whitelist','file','-f',$ext==='mp4'?'mov':'matroska','-select_streams','v:0','-show_entries','stream=width,height,sample_aspect_ratio:stream_side_data=rotation','-of','json','-i',$file]);
        $process->setTimeout(5);
        $process->mustRun();
        $stream=json_decode($process->getOutput(),true,16,JSON_THROW_ON_ERROR)['streams'][0]??[];
        $w=(int)($stream['width']??0);$h=(int)($stream['height']??0);
        if ($w<1 || $h<1 || $w>32768 || $h>32768) return null;
        if (preg_match('/^(\d+):(\d+)$/D',(string)($stream['sample_aspect_ratio']??''),$sar) && (int)$sar[1]>0 && (int)$sar[2]>0) {
            $w=(int)round($w*(int)$sar[1]/(int)$sar[2]);
        }
        foreach ($stream['side_data_list']??[] as $side) {
            if (abs((int)($side['rotation']??0))%180===90) {[$w,$h]=[$h,$w];break;}
        }
        return $w>0 && $h>0 && $w<=32768 && $h<=32768 ? [$w,$h] : null;
    }

    /** Existing creatives are probed once per private path; cache misses never resize the rail in the browser. */
    private static function storedDimensions(MediaAsset $asset): ?array
    {
        $path=(string)$asset->path;
        if (!MediaObjects::owned($path)) return null;
        try {
            $cache=Cache::store('file');$key=self::dimensionKey($path);
            $meta=$cache->get($key);
            if ($meta!==null) return is_array($meta)?$meta:null;
            $dimensions=$cache->lock($key.':lock',60)->get(function()use($cache,$key,$path,$asset){
                $meta=$cache->get($key);
                if ($meta!==null) return is_array($meta)?$meta:null;
                try {
                    $disk=MediaObjects::disk($path);
                    $ext=strtolower(pathinfo($path,PATHINFO_EXTENSION));
                    $limit=$asset->videoMime()?self::VIDEO_MAX_KB*1024:10*1024*1024;
                    $size=$disk->size($path);
                    if ($size<1 || $size>$limit) throw new \RuntimeException('Unsupported creative size.');
                    if (!MediaObjects::remote($path)) {
                        $result=self::probeFile($disk->path($path),$ext);
                    } else {
                        $temp=tempnam(sys_get_temp_dir(),'ad-layout-');
                        if ($temp===false) throw new \RuntimeException('Cannot create temporary creative.');
                        $in=null;$out=null;
                        try {
                            $in=$disk->readStream($path);$out=fopen($temp,'wb');
                            if (!is_resource($in)||!is_resource($out)||stream_copy_to_stream($in,$out,$limit+1)!==$size) throw new \RuntimeException('Incomplete creative read.');
                            fclose($out);$out=null;
                            $result=self::probeFile($temp,$ext);
                        } finally {
                            if (is_resource($in)) fclose($in);
                            if (is_resource($out)) fclose($out);
                            @unlink($temp);
                        }
                    }
                    if ($result) {$cache->forever($key,$result);return $result;}
                } catch (\Throwable) { /* retry later if storage or the probe is unavailable */ }
                $cache->put($key,false,300);
                return null;
            });
            return is_array($dimensions)?$dimensions:null;
        } catch (\Throwable) {return null;}
    }

    /** Only article placements need a stable first-paint layout. Keep the ordinary image derivatives. */
    public static function articlePresentation(MediaAsset $asset): array
    {
        $data=$asset->videoMime()?['dimensions'=>null,'variants'=>[]]:AdImageDelivery::presentation($asset);
        if (!$data['dimensions']) $data['dimensions']=self::storedDimensions($asset);
        return $data;
    }

    public static function layoutRatio(?array $dimensions, string $placement): float
    {
        if ($dimensions && $dimensions[0]>0 && $dimensions[1]>0) return max(.01,min(100,$dimensions[0]/$dimensions[1]));
        return in_array($placement,\App\Themes\Design::ARTICLE_VERTICAL_SLOTS,true) ? .5 : 12;
    }

    /** A single byte range supports progressive playback on private remote storage too. */
    public static function videoResponse(MediaAsset $asset, array $headers = [])
    {
        $type = $asset->videoMime();
        abort_unless($type && MediaObjects::exists($asset->path), 404);
        $disk = MediaObjects::disk($asset->path);
        $headers = $headers + ['Content-Type'=>$type, 'Accept-Ranges'=>'bytes',
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff'];
        if (!MediaObjects::remote($asset->path)) return response()->file($disk->path($asset->path), $headers);

        $size = $disk->size($asset->path);
        abort_unless($size > 0 && $size <= self::VIDEO_MAX_KB * 1024, 404);
        $start = 0; $end = $size - 1; $status = 200;
        $range = request()->header('Range');
        if ($range !== null && !request()->headers->has('If-Range') && request()->isMethod('GET')) {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $match) || ($match[1] === '' && $match[2] === '')) {
                return response('', 416, $headers + ['Content-Range'=>'bytes */'.$size]);
            }
            if ($match[1] === '') {
                $suffix = (int)$match[2];
                if ($suffix === 0) return response('', 416, $headers + ['Content-Range'=>'bytes */'.$size]);
                $start = max(0, $size - $suffix);
            } else {
                $start = (int)$match[1];
                if ($match[2] !== '') $end = min($end, (int)$match[2]);
            }
            if ($start >= $size || $end < $start) return response('', 416, $headers + ['Content-Range'=>'bytes */'.$size]);
            $status = 206;
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        }
        $length = $end - $start + 1;
        $headers['Content-Length'] = (string)$length;
        if (request()->isMethod('HEAD')) return response('', $status, $headers);
        $stream = $disk->readStream($asset->path);
        abort_unless(is_resource($stream), 503);
        return response()->stream(function () use ($stream, $start, $length) {
            try {
                // Remote S3 streams may not be seekable. Skip bounded chunks, never buffer entire videos.
                $skip = $start;
                while ($skip > 0 && !feof($stream)) {
                    $bytes = fread($stream, min(65536, $skip));
                    if ($bytes === false || $bytes === '') return;
                    $skip -= strlen($bytes);
                }
                if ($skip !== 0) return;
                $remaining = $length;
                while ($remaining > 0 && !feof($stream)) {
                    $bytes = fread($stream, min(65536, $remaining));
                    if ($bytes === false || $bytes === '') break;
                    echo $bytes;
                    $remaining -= strlen($bytes);
                }
            } finally { fclose($stream); }
        }, $status, $headers);
    }
}
