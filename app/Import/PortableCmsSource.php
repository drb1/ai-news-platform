<?php
namespace App\Import;

/** Portable NDJSON adapter for CMS exports mapped to the documented editorial schema.
 * One ascending positive numeric article ID per line; no whole-file decode or network reads.
 */
final class PortableCmsSource implements CmsBulkSource{
 private $handle;
 private int $max=0;
 private int $total=0;
 private int $cursor=0;
 private ?array $held=null;
 private ?array $stamp=null;
 public function __construct(string $file,private string $sourceId){
  if(!preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$sourceId))throw new \RuntimeException('Invalid portable CMS source ID.');
  $path=realpath($file);if(!$path||!is_file($path))throw new \RuntimeException('Portable CMS export must be a local NDJSON file.');
  $this->handle=fopen($path,'rb');if(!$this->handle)throw new \RuntimeException('Cannot open portable CMS export.');
  $this->stamp=fstat($this->handle);
  while($row=$this->next()){
   $id=$this->id($row);
   if($id<=$this->max)throw new \RuntimeException('Portable CMS IDs must be strictly ascending and unique.');
   $this->max=$id;$this->total++;
  }
  rewind($this->handle);
 }
 public function __destruct(){if(is_resource($this->handle))fclose($this->handle);}
 public function identity():string{return 'portable:'.$this->sourceId;}
 public function through():int{return $this->max;}
 public function countThrough(int $through):int{
  if($through===$this->max)return $this->total;
  $position=ftell($this->handle);rewind($this->handle);$n=0;
  try{while(($row=$this->next())&&$this->id($row)<=$through)$n++;}
  finally{fseek($this->handle,$position);}
  return $n;
 }
 private function id(array $row):int{
  $id=filter_var($row['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$id)throw new \RuntimeException('Portable CMS article requires a positive numeric ID.');
  return $id;
 }
 private function next():?array{
  while(($line=fgets($this->handle,8*1024*1024+1))!==false){
   if(strlen($line)>=8*1024*1024)throw new \RuntimeException('Portable CMS article line exceeds 8 MB.');
   if(trim($line)==='')continue;
   try{$r=json_decode($line,true,512,JSON_THROW_ON_ERROR);}
   catch(\JsonException){throw new \RuntimeException('Invalid portable CMS JSON line.');}
   if(!is_array($r)||array_is_list($r))throw new \RuntimeException('Portable CMS line must be an article object.');
   return $r;
  }
  if(!feof($this->handle))throw new \RuntimeException('Portable CMS file read failed.');
  return null;
 }
 public function batch(int $after,int $through,int $limit):array{
  $now=fstat($this->handle);if($now['size']!==$this->stamp['size']||$now['mtime']!==$this->stamp['mtime'])throw new \RuntimeException('Portable CMS export changed during migration.');
  if($limit<1||$limit>50)throw new \RuntimeException('Batch size must be between 1 and 50.');
  if($after!==$this->cursor){rewind($this->handle);$this->held=null;}
  $rows=[];$last=$after;
  while(count($rows)<$limit){
   $r=$this->held??$this->next();$this->held=null;if(!$r)break;
   $id=$this->id($r);if($id<=$after)continue;if($id>$through){$this->held=$r;break;}
   $rows[]=$r;$last=$id;
  }
  $this->cursor=$last;return ['last'=>$last,'tables'=>$rows];
 }
 public function normalize(array $page,string $language):array{
  $rows=[];
  foreach($page['tables'] as $r){
   $id=$this->id($r);
   foreach(['title','slug','body_html','published_at'] as $key)if(!is_string($r[$key]??null)||$r[$key]==='')throw new \RuntimeException('Portable CMS post '.$id.': missing '.$key.'.');
   $date=static function($v)use($id){if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$v))throw new \RuntimeException('Portable CMS post '.$id.': use UTC YYYY-MM-DD HH:MM:SS.');return $v;};
   $rows[]=['ID'=>$id,'post_type'=>'post','post_status'=>'publish','post_title'=>$r['title'],'post_name'=>$r['slug'],'post_content'=>$r['body_html'],'post_date_gmt'=>$date($r['published_at']),'post_modified_gmt'=>$date($r['modified_at']??$r['published_at']),'author'=>$r['author']??'','language'=>$r['language']??'','metadata'=>$r['metadata']??[],'categories_and_tags'=>$r['categories_and_tags']??[],'comments'=>$r['comments']??[],'featured_image_path'=>$r['featured_image_path']??null,'legacy_permalink'=>$r['permalink']??null,'seo_description'=>$r['seo_description']??null,'historical_statistics'=>$r['historical_statistics']??[]];
  }
  $normalized=app(WordPressExport::class)->readRows($rows,$language);
  foreach($normalized['articles'] as &$article){
   $article['legacy_data']['source']=$this->identity();
   if($article['slug']==='wp-'.$article['legacy_id'])$article['slug']='cms-'.substr(hash('sha256',$this->sourceId),0,12).'-'.$article['legacy_id'];
  }
  unset($article);return $normalized;
 }
}
