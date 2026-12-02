<?php
namespace App\Editorial;
use Illuminate\Support\Str;
class ArticleText {
 public static function html(string $body):string{
  return Str::markdown($body,['html_input'=>'strip','allow_unsafe_links'=>false,'max_nesting_level'=>12]);
 }
 public static function plain(string $body):string{
  return trim(html_entity_decode(strip_tags(self::html($body)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 }
}
