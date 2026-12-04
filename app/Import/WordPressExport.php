<?php
namespace App\Import;

use App\Editorial\ArticleText;
use Illuminate\Support\Str;

final class WordPressExport{
 private const META=['_thumbnail_id','_wp_attached_file','_wp_attachment_metadata','_wp_attachment_image_alt','_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_primary_category','_yoast_wpseo_focuskw','post_views_count','views','image_credit','photo_credit','youtube_id','video_url'];
 public static function allowedMeta(string $key):bool{return in_array($key,self::META,true);}
 private function list(mixed $value,string $field='export',?int $id=null):array{
  $context=$id===null?$field:'Post '.$id.' '.$field;
  if($value===null||$value==='')return [];
  if(is_string($value)){
   try{$value=json_decode($value,true,512,JSON_THROW_ON_ERROR);}
   catch(\JsonException $e){throw new \RuntimeException($context.': invalid JSON in related records.');}
  }
  if($value===null)return [];
  if(is_array($value)&&!array_is_list($value)){
   // PHP filtering can leave numeric keys which json_encode serializes as an object.
   if(count(array_filter(array_keys($value),'is_int'))===count($value))$value=array_values($value);
   elseif(match($field){
    'metadata'=>isset($value['key'])||isset($value['meta_key']),
    'categories_and_tags'=>isset($value['taxonomy'])&&isset($value['name']),
    'comments'=>isset($value['id'])&&array_key_exists('content',$value),
    'historical_statistics'=>isset($value['category'])&&array_key_exists('value',$value),
    default=>false,
   })$value=[$value];
   elseif($field==='metadata'){
    // WordPress get_post_meta can return a map of keys to scalar value lists.
    $rows=[];
    foreach($value as $key=>$values){
     if(!is_string($key)||$key==='')throw new \RuntimeException($context.': invalid metadata key.');
     if(!self::allowedMeta($key))continue;
     $values=is_array($values)&&array_is_list($values)?$values:[$values];
     foreach($values as $v){
      if(!is_scalar($v)&&$v!==null)throw new \RuntimeException($context.': invalid metadata value.');
      $rows[]=['key'=>$key,'value'=>$v];
     }
    }
    $value=$rows;
   }
  }
  if(!is_array($value)||!array_is_list($value))throw new \RuntimeException($context.': expected JSON array of related records.');
  foreach($value as $row)if(!is_array($row))throw new \RuntimeException($context.': invalid related record.');
  return $value;
 }
 private function text(mixed $value,int $max):string{
  if(!is_scalar($value)&&$value!==null)throw new \RuntimeException('Unexpected nested field.');
  return mb_substr(trim(html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8')),0,$max);
 }
 private function date(mixed $value):?string{
  if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$value)||str_starts_with($value,'0000-'))return null;
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
  return $d&&$d->format('Y-m-d H:i:s')===$value?$d->format('Y-m-d\TH:i:sP'):null;
 }
 private function path(mixed $value,bool $legacyFormats=false):?string{
  if(!is_string($value)||$value==='')return null;
  // Legacy exporter may prefix a year/month upload path with http:// but no hostname.
  // Resolve only this exact local path shape; never fetch a remote URL.
  if(preg_match('~^https?://([0-9]{4}/(?:0[1-9]|1[0-2])/[^?#]+)$~iD',$value,$relative))$value=$relative[1];
  if(str_contains($value,'://')){$url=parse_url($value);if(!is_array($url))return null;$value=$url['path']??'';$marker='/wp-content/uploads/';$pos=strpos($value,$marker);if($pos===false)return null;$value=substr($value,$pos+strlen($marker));}
  $value=rawurldecode($value);$value=ltrim($value,'/');
  if(strlen($value)>500||preg_match('/[\x00-\x1f\\\\]/',$value)||preg_match('~(?:^|/)\.\.?(?:/|$)~',$value)||!preg_match($legacyFormats?'~\.(?:jpe?g|png|webp|gif|bmp)$~iD':'~\.(?:jpe?g|png|webp)$~iD',$value))return null;
  return $value;
 }
 private function index(array $rows,string $key):array{$map=[];foreach($rows as $row){if(isset($row[$key]))$map[(string)$row[$key]][]=$row;}return $map;}
 private function fromTables(array $tables):array{
  $posts=$this->index($tables['posts']??[],'ID');$meta=$this->index($tables['postmeta']??[],'post_id');
  $tax=$this->index($tables['term_taxonomy']??[],'term_taxonomy_id');$terms=$this->index($tables['terms']??[],'term_id');
  $relations=$this->index($tables['term_relationships']??[],'object_id');$authors=$this->index($tables['users']??[],'ID');
  $stats=$this->index($tables['statistics_historical']??[],'page_id');
  $comments=$this->index($tables['comments']??[],'comment_post_ID');$primary=$this->index($tables['yoast_primary_term']??[],'post_id');
  $seo=$this->index(array_values(array_filter($tables['yoast_indexable']??[],fn($x)=>($x['object_type']??'')==='post'&&($x['object_sub_type']??'')==='post')),'object_id');
  $rows=[];
  foreach($posts as $id=>$matches){
   if(count($matches)!==1)throw new \RuntimeException('Duplicate WordPress post ID '.$id.'.');
   $p=$matches[0];if(($p['post_type']??'')!=='post'||($p['post_status']??'')!=='publish'||!empty($p['post_password']))continue;
   $p['historical_statistics']=array_map(fn($s)=>['category'=>(string)($s['category']??''),'value'=>(string)($s['value']??'')],$stats[$id]??[]);
   $p['author']=$authors[$p['post_author']??0][0]['display_name']??null;
   $p['metadata']=array_map(fn($m)=>['key'=>$m['meta_key'],'value'=>$m['meta_value']],$meta[$id]??[]);
   $p['categories_and_tags']=[];
   foreach($relations[$id]??[] as $rel){$tx=$tax[$rel['term_taxonomy_id']??0][0]??null;$term=$terms[$tx['term_id']??0][0]??null;if($tx&&$term)$p['categories_and_tags'][]=['id'=>$term['term_id'],'name'=>$term['name'],'slug'=>$term['slug'],'taxonomy'=>$tx['taxonomy'],'parent'=>$tx['parent']??0];}
   $p['comments']=array_map(fn($c)=>['id'=>$c['comment_ID'],'author'=>$c['comment_author'],'content'=>$c['comment_content'],'date'=>$c['comment_date_gmt'],'parent'=>$c['comment_parent']],$comments[$id]??[]);
   foreach($primary[$id]??[] as $pr)if(($pr['taxonomy']??'')==='category')$p['metadata'][]=['key'=>'_yoast_wpseo_primary_category','value'=>$pr['term_id']];
   $seoRow=$seo[$id][0]??[];$p['seo_description']=$seoRow['description']??null;$p['legacy_permalink']=$seoRow['permalink']??null;$p['language']=$seoRow['language']??null;
   $thumb=collect($p['metadata'])->firstWhere('key','_thumbnail_id')['value']??null;
   $attachment=$posts[$thumb??0][0]??null;
   if($attachment&&($attachment['post_type']??'')==='attachment'){
    $p['featured_image']=$attachment['guid']??null;
    foreach($meta[$thumb]??[] as $m){if($m['meta_key']==='_wp_attached_file')$p['featured_image_path']=$m['meta_value'];if($m['meta_key']==='_wp_attachment_metadata')$p['attachment_metadata']=$m['meta_value'];}
    $p['attachment_caption']=$attachment['post_excerpt']??null;
   }
   $rows[]=$p;
  }
  return $rows;
 }
 private function jsonRows(string $raw):array{
  $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
  if(!is_array($data))throw new \RuntimeException('Expected a WordPress JSON export.');
  if(isset($data['data']))return $this->list($data['data']);
  if(isset($data['articles']))return $this->list($data['articles']);
  $data=$this->list($data);$tables=[];$prefix=null;$joined=[];
  foreach($data as $item){
   if(($item['type']??null)==='table'){
    $rows=$this->list($item['data']??[]);
    if($rows&&isset($rows[0]['post_title'])&&array_key_exists('metadata',$rows[0])){$joined=array_merge($joined,$rows);continue;}
    $match=WordPressSql::identify((string)($item['name']??''));if(!$match)continue;[$table,$p]=$match;
    if($prefix!==null&&$prefix!==$p)throw new \RuntimeException('Multiple WordPress prefixes in JSON.');
    $prefix=$p;foreach($rows as $row){$kept=WordPressSql::keep($table,$row);if($kept!==null)$tables[$table][]=$kept;}
   }elseif(isset($item['ID'],$item['post_title']))$joined[]=$item;
  }
  if($joined&&$tables)throw new \RuntimeException('Use either joined article rows or separate table exports, not both.');
  return $joined?:$this->fromTables($tables);
 }
 public function read(string $path,string $format,int $limit,string $fallback='ne'):array{
  if(!is_file($path)||filesize($path)>32*1024*1024)throw new \RuntimeException('Export must be a file up to 32 MB. Split larger archives into batches.');
  $raw=file_get_contents($path);if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);
  $prefix=null;
  if($format==='sql'){$source=app(WordPressSql::class)->read($raw);$prefix=$source['prefix'];$rows=$this->fromTables($source['tables']);}
  elseif($format==='json')$rows=$this->jsonRows($raw);
  elseif($format==='csv'){
   $h=fopen($path,'rb');try{$header=fgetcsv($h,0,',','"','');if(!$header)throw new \RuntimeException('Empty CSV.');
    $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);if(count(array_unique($header))!==count($header)||!in_array('ID',$header,true)||!in_array('post_title',$header,true))throw new \RuntimeException('CSV must include column names from the joined export query.');
    $rows=[];while(($row=fgetcsv($h,0,',','"',''))!==false){if($row===[null])continue;if(count($row)!==count($header))throw new \RuntimeException('CSV column count mismatch.');$rows[]=array_combine($header,$row);}
   }finally{fclose($h);}
  }else throw new \RuntimeException('Supported formats: JSON, CSV and phpMyAdmin SQL.');
  return $this->normalize($rows,$prefix,$limit,$fallback);
 }
 public function readTables(array $tables,string $prefix,string $fallback='ne'):array{
  return $this->normalize($this->fromTables($tables),$prefix,0,$fallback);
 }
 public function readTablesResilient(array $tables,string $prefix,string $fallback='ne',bool $recoverUntitled=false):array{
  return $this->readRowsResilient($this->fromTables($tables),$fallback,$recoverUntitled,$prefix);
 }
 public function readRowsResilient(array $rows,string $fallback='ne',bool $recoverUntitled=false,?string $prefix=null):array{
  $result=['articles'=>[],'available'=>count($rows),'prefix'=>$prefix,'warnings'=>[],'quarantine'=>[]];
  foreach($rows as $row){
   try{$one=$this->normalize([$row],$prefix,0,$fallback,true,$recoverUntitled);$result['articles'][]=$one['articles'][0];$result['warnings']=array_merge($result['warnings'],$one['warnings']);}
   catch(\RuntimeException $e){
    // Only known source-validation errors are quarantined. Infrastructure/programming failures stop the run.
    if(!preg_match('/^(Article \d+ (has an empty title|has an invalid or future UTC publication date|exceeds the 2 MB source body limit)|Invalid or duplicate comment ID for post \d+|Post \d+ has more than 5000 comments)/D',$e->getMessage()))throw $e;
    $result['quarantine'][]=['id'=>(int)$row['ID'],'title'=>$this->text($row['post_title']??'',250),'date'=>(string)($row['post_date_gmt']??''),'status'=>'Quarantined','missing'=>0,'comments'=>count($row['comments']??[]),'category'=>'','language'=>'','details'=>$e->getMessage()];
   }
  }
  return $result;
 }
 public static function metaKeys():array{return self::META;}
 public function readRows(array $rows,string $fallback='ne'):array{return $this->normalize($rows,null,0,$fallback);}
 private function normalize(array $rows,?string $prefix,int $limit,string $fallback,bool $resilient=false,bool $recoverUntitled=false):array{
  $rows=array_values(array_filter($rows,fn($p)=>($p['post_type']??'post')==='post'&&($p['post_status']??'publish')==='publish'&&empty($p['post_password'])));
  usort($rows,fn($a,$b)=>strcmp((string)($b['post_date_gmt']??''),(string)($a['post_date_gmt']??''))?:((int)($b['ID']??0)<=>(int)($a['ID']??0)));
  if(!$rows)throw new \RuntimeException('No public published posts found in export.');
  $available=count($rows);if($limit>0)$rows=array_slice($rows,0,$limit);
  if(count($rows)>10000)throw new \RuntimeException('Choose a batch of up to 10000 articles per export.');
  $normalized=[];$seen=[];$warnings=[];
  foreach($rows as $p){
   $id=filter_var($p['ID']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id||isset($seen[$id]))throw new \RuntimeException('Missing or duplicate article ID.');$seen[$id]=true;
   $fullTitle=$this->text($p['post_title']??'',2000);$title=mb_substr($fullTitle,0,250);if($title!==$fullTitle)$warnings[]='Post '.$id.': headline exceeds the current CMS 250-character limit; original retained in source details.';$rawBody=(string)($p['post_content']??'');
   if(strlen($rawBody)>2000000)throw new \RuntimeException('Article '.$id.' exceeds the 2 MB source body limit.');
   $body=ArticleText::html($rawBody,'html');
   if(!preg_match('/<\/?[a-z][^>]*>/i',$rawBody))$body=ArticleText::editorHtml(html_entity_decode($rawBody,ENT_QUOTES|ENT_HTML5,'UTF-8'),'plain');
   $issues=[];
   if($title===''){
    if(!$resilient||!$recoverUntitled)throw new \RuntimeException('Article '.$id.' has an empty title or sanitized body.');
    $title='Untitled legacy article #'.$id;$issues[]='Missing original headline: replace editorial placeholder before publication.';
   }
   if(trim(str_replace("\xc2\xa0",' ',ArticleText::plain($body,'html')))===''){
    if(!$resilient)throw new \RuntimeException('Article '.$id.' has an empty title or sanitized body.');
    $excerpt=$this->text($p['post_excerpt']??'',2000);
    $body=$excerpt!==''?ArticleText::editorHtml($excerpt,'plain'):'';
    $issues[]=$excerpt!==''?'Empty sanitized body: original excerpt recovered; verify completeness.':'Empty sanitized body: no original text available.';
   }
   $published=$this->date($p['post_date_gmt']??null);
   if(!$published||strtotime($published)>now()->timestamp)throw new \RuntimeException('Article '.$id.' has an invalid or future UTC publication date.');
   $meta=[];foreach($this->list($p['metadata']??null,'metadata',$id) as $m){$k=(string)($m['key']??$m['meta_key']??'');if(self::allowedMeta($k)&&is_scalar($m['value']??$m['meta_value']??null))$meta[$k]=mb_substr((string)($m['value']??$m['meta_value']),0,2000);}
   $tax=[];foreach($this->list($p['categories_and_tags']??null,'categories_and_tags',$id) as $t){
    if(!in_array($t['taxonomy']??null,['category','post_tag'],true))continue;
    $tid=(int)($t['id']??$t['term_id']??0);$name=$this->text($t['name']??'',255);if($tid<=0||$name==='')continue;
    $tax[]=['id'=>$tid,'name'=>$name,'slug'=>$this->text($t['slug']??'',200),'taxonomy'=>$t['taxonomy'],'parent'=>(int)($t['parent']??0)];
   }
   $categories=array_values(array_filter($tax,fn($t)=>$t['taxonomy']==='category'));usort($categories,fn($a,$b)=>$a['id']<=>$b['id']);
   $primary=collect($categories)->first(fn($c)=>$c['id']===(int)($meta['_yoast_wpseo_primary_category']??0))??($categories[0]??null);
   $catSlug=$primary?Str::slug(rawurldecode($primary['slug'])):'uncategorized';if($catSlug===''||strlen($catSlug)>100)$catSlug='wp-category-'.($primary['id']??0);
   $slug=(string)($p['post_name']??'');$targetSlug=preg_match('/^[a-zA-Z0-9_-]{1,200}$/D',$slug)?$slug:'wp-'.$id;
   if($targetSlug!==$slug)$warnings[]='Post '.$id.': internal slug mapped to '.$targetSlug.'; numeric archive permalink retained when applicable.';
   $lang=(string)($p['language']??'');$sample=$title.' '.mb_substr(ArticleText::plain($body,'html'),0,600);$ne=preg_match_all('/\p{Devanagari}/u',$sample);$en=preg_match_all('/\p{Latin}/u',$sample);$inferred=$ne>=5&&$ne>=max(1,$en)*0.1?'ne':($en>=20?'en':$fallback);$language=preg_match('/^en(?:[-_]|$)/i',$lang)?'en':(preg_match('/^ne(?:[-_]|$)/i',$lang)?'ne':$inferred);
   $comments=[];$commentIds=[];
   foreach($this->list($p['comments']??null,'comments',$id) as $c){
    $cid=filter_var($c['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$cid||isset($commentIds[$cid]))throw new \RuntimeException('Invalid or duplicate comment ID for post '.$id.'.');$commentIds[$cid]=true;
    $comment=$this->text($c['content']??'',15000);if($comment==='')continue;
    $comments[]=['id'=>$cid,'parent'=>max(0,(int)($c['parent']??0)),'name'=>$this->text($c['author']??'',150)?:'Legacy reader','body'=>$comment,'date'=>$this->date($c['date']??null)];
   }
   if(count($comments)>5000)throw new \RuntimeException('Post '.$id.' has more than 5000 comments; split or review separately.');
   $image=$this->path($p['featured_image_path']??null,$resilient)??$this->path($p['featured_image']??null,$resilient);
   $hasImage=!empty($p['featured_image'])||!empty($p['featured_image_path'])||!empty($meta['_thumbnail_id']);
   if($hasImage&&!$image)$warnings[]='Post '.$id.': featured image path cannot be resolved.';
   $inline=[];$unresolvedInline=0;$doc=new \DOMDocument('1.0','UTF-8');$doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$rawBody.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
   foreach($doc->getElementsByTagName('img') as $img){$src=$img->getAttribute('src');$local=$this->path($src,$resilient);if($local)$inline[]=['path'=>$local,'alt'=>$this->text($img->getAttribute('alt'),255)];else {$unresolvedInline++;$warnings[]='Post '.$id.': unsupported inline image reference.';}}
   $video=null;$candidate=$meta['youtube_id']??$meta['video_url']??'';if(preg_match('/^[A-Za-z0-9_-]{11}$/D',$candidate))$video=$candidate;
   elseif(preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~i',$candidate.' '.$rawBody,$m))$video=$m[1];
   $views=filter_var($meta['post_views_count']??$meta['views']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>2147483647]]);
   // Preserve only vetted source references; do not expose arbitrary plugin metadata.
   $safeMeta=array_intersect_key($meta,array_flip(['_thumbnail_id','_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_primary_category','_yoast_wpseo_focuskw','post_views_count','views','image_credit','photo_credit','youtube_id']));
   $normalized[]=['legacy_id'=>$id,'slug'=>$targetSlug,'title'=>$title,'body'=>$body,'source_language'=>$language,'published_at'=>$published,'author_name'=>$this->text($p['author']??'',150),'category_slug'=>$catSlug,'category_name'=>$primary['name']??'Uncategorized','seo_description'=>$this->text($p['seo_description']??$meta['_yoast_wpseo_metadesc']??$p['post_excerpt']??'',320),'image'=>$image,'has_image'=>$hasImage,'inline'=>$inline,'unresolved_inline'=>$unresolvedInline,'image_credit'=>$this->text($meta['image_credit']??$meta['photo_credit']??'',255),'youtube_id'=>$video,'views'=>$views===false?0:$views,'comments'=>$comments,'legacy_data'=>['source'=>'wordpress','original_title'=>$fullTitle,'original_slug'=>$this->text($slug,200),'guid'=>$this->text($p['guid']??'',500),'permalink'=>$this->text($p['legacy_permalink']??'',500),'modified_at'=>$this->date($p['post_modified_gmt']??null),'taxonomy'=>$tax,'metadata'=>$safeMeta,'image_path'=>$image,'inline_images'=>$inline,'historical_statistics'=>array_values(array_filter($this->list($p['historical_statistics']??null,'historical_statistics',$id),fn($s)=>is_scalar($s['category']??null)&&is_numeric($s['value']??null)))]];
   if($resilient){
    $last=array_key_last($normalized);
    if($issues)$normalized[$last]['migration_issues']=$issues;
    if($image)$normalized[$last]['media_candidates']=LegacyMedia::candidates($image,$p['attachment_metadata']??null);
   }
  }
  return ['articles'=>$normalized,'available'=>$available,'prefix'=>$prefix,'warnings'=>array_slice($warnings,0,200)];
 }
}
