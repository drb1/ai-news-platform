<?php
namespace App\Editorial;

use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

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
        return $path;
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
