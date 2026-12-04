<?php
namespace App\Import;

/** Parse phpMyAdmin INSERT dumps as data; never execute source SQL. */
final class WordPressSql{
 private const COLUMNS=[
  'posts'=>'ID post_author post_date post_date_gmt post_content post_title post_excerpt post_status comment_status ping_status post_password post_name to_ping pinged post_modified post_modified_gmt post_content_filtered post_parent guid menu_order post_type post_mime_type comment_count',
  'postmeta'=>'meta_id post_id meta_key meta_value',
  'terms'=>'term_id name slug term_group',
  'term_taxonomy'=>'term_taxonomy_id term_id taxonomy description parent count',
  'term_relationships'=>'object_id term_taxonomy_id term_order',
  'users'=>'ID user_login user_pass user_nicename user_email user_url user_registered user_activation_key user_status display_name',
  'comments'=>'comment_ID comment_post_ID comment_author comment_author_email comment_author_url comment_author_IP comment_date comment_date_gmt comment_content comment_karma comment_approved comment_agent comment_type comment_parent user_id',
  'yoast_primary_term'=>'id post_id term_id taxonomy created_at updated_at blog_id',
  'yoast_indexable'=>'id permalink permalink_hash object_id object_type object_sub_type author_id post_parent title description breadcrumb_title post_status is_public is_protected has_public_posts number_of_pages canonical primary_focus_keyword primary_focus_keyword_score readability_score is_cornerstone is_robots_noindex is_robots_nofollow is_robots_noarchive is_robots_noimageindex is_robots_nosnippet twitter_title twitter_image twitter_description twitter_image_id twitter_image_source open_graph_title open_graph_description open_graph_image open_graph_image_id open_graph_image_source open_graph_image_meta link_count incoming_link_count prominent_words_version created_at updated_at blog_id language region schema_page_type schema_article_type has_ancestors estimated_reading_time_minutes version object_last_modified object_published_at inclusive_language_score',
  'statistics_historical'=>'ID category page_id uri value',
 ];
 private const KEEP=[
  'posts'=>'ID post_author post_date post_date_gmt post_content post_title post_excerpt post_status post_password post_name post_modified post_modified_gmt post_parent guid post_type post_mime_type',
  'postmeta'=>'post_id meta_key meta_value','terms'=>'term_id name slug',
  'term_taxonomy'=>'term_taxonomy_id term_id taxonomy parent',
  'term_relationships'=>'object_id term_taxonomy_id term_order','users'=>'ID display_name',
  'comments'=>'comment_ID comment_post_ID comment_author comment_date_gmt comment_content comment_approved comment_type comment_parent',
  'yoast_primary_term'=>'post_id term_id taxonomy','yoast_indexable'=>'object_id object_type object_sub_type permalink description language',
  'statistics_historical'=>'category page_id value',
 ];
 public static function keep(string $table,array $row):?array{
  if($table==='postmeta'&&!WordPressExport::allowedMeta((string)($row['meta_key']??'')))return null;
  if($table==='comments'&&((string)($row['comment_approved']??'')!=='1'||!in_array($row['comment_type']??'',['','comment'],true)))return null;
  return array_intersect_key($row,array_flip(explode(' ',self::KEEP[$table])));
 }
 public static function identify(string $name):?array{
  foreach(array_keys(self::KEEP) as $suffix)if(str_ends_with($name,'_'.$suffix))return [$suffix,substr($name,0,-strlen($suffix))];
  return null;
 }
 public function read(string $sql):array{
  $sets=[];$prefix=null;
  if(preg_match('/SET\s+SQL_MODE\s*=\s*[^;]*NO_BACKSLASH_ESCAPES/i',$sql))throw new \RuntimeException('NO_BACKSLASH_ESCAPES dumps are unsupported.');
  foreach($this->statements($sql) as $statement){
   if(!preg_match('/^\s*INSERT\s+INTO\s+\x60?([A-Za-z0-9_]+)\x60?\s*(?:\(([^)]*)\))?\s+VALUES\s*(.*)$/isD',$statement,$m))continue;
   $match=self::identify($m[1]);if(!$match)continue;[$table,$foundPrefix]=$match;
   if($prefix!==null&&$prefix!==$foundPrefix)throw new \RuntimeException('Multiple WordPress table prefixes detected; export one site at a time.');
   $prefix=$foundPrefix;
   if(trim($m[2]??'')===''&&!isset(self::COLUMNS[$table]))throw new \RuntimeException('Export '.$table.' with complete INSERT column names.');
   $columns=trim($m[2]??'')!==''?array_map(fn($c)=>trim($c," \t\r\n".chr(96)),explode(',',$m[2])):explode(' ',self::COLUMNS[$table]);
   if(count(array_unique($columns))!==count($columns))throw new \RuntimeException('Duplicate SQL column names.');
   foreach($this->tuples($m[3]) as $values){
    if(count($columns)!==count($values))throw new \RuntimeException('Column count mismatch in '.$table.'. Export with complete INSERT column names.');
    $row=self::keep($table,array_combine($columns,$values));if($row!==null)$sets[$table][]=$row;
   }
  }
  if(empty($sets['posts']))throw new \RuntimeException('No WordPress posts INSERT data found. Structure-only SQL cannot be imported.');
  return ['prefix'=>$prefix,'tables'=>$sets];
 }
 private function statements(string $sql):\Generator{
  $length=strlen($sql);$start=0;$i=0;$quote=null;
  while($i<$length){
   $c=$sql[$i];
   if($quote!==null){
    if($c==='\\'&&$quote!==chr(96)){$i+=2;continue;}
    if($c===$quote){if(($sql[$i+1]??'')===$quote){$i+=2;continue;}$quote=null;}
    $i++;continue;
   }
   if(in_array($c,["'",'"',chr(96)],true)){$quote=$c;$i++;continue;}
   if((substr($sql,$i,2)==='--'&&ctype_space($sql[$i+2]??' '))||$c==='#'){
    $end=strpos($sql,"\n",$i);$end=$end===false?$length:$end+1;
    if(trim(substr($sql,$start,$i-$start))==='')$start=$end;
    $i=$end;continue;
   }
   if(substr($sql,$i,2)==='/*'){$end=strpos($sql,'*/',$i+2);if($end===false)throw new \RuntimeException('Unterminated SQL comment.');$end+=2;if(trim(substr($sql,$start,$i-$start))==='')$start=$end;$i=$end;continue;}
   if($c===';'){yield substr($sql,$start,$i-$start);$start=$i+1;}
   $i++;
  }
  if($quote!==null)throw new \RuntimeException('Unterminated SQL string.');
  if(trim(substr($sql,$start))!=='')yield substr($sql,$start);
 }
 private function tuples(string $sql):\Generator{
  $i=0;$n=strlen($sql);
  $space=static function()use(&$i,$n,$sql){while($i<$n&&ctype_space($sql[$i]))$i++;};
  while(true){
   $space();if($i===$n)return;
   if($sql[$i++]!=='(')throw new \RuntimeException('Unsupported SQL VALUES syntax.');
   $values=[];
   while(true){
    $space();$c=$sql[$i]??'';
    if($c==="'"){
     $i++;$value='';$closed=false;
     while($i<$n){$c=$sql[$i++];if($c==='\\'){
      if($i===$n)throw new \RuntimeException('Incomplete SQL escape.');
      $next=$sql[$i++];$value.=match($next){'0'=>"\0",'n'=>"\n",'r'=>"\r",'t'=>"\t",'b'=>"\x08",'Z'=>"\x1a",default=>$next};continue;
     }if($c==="'"){if(($sql[$i]??'')==="'"){$i++;$value.="'";continue;}$closed=true;break;}$value.=$c;}
     if(!$closed)throw new \RuntimeException('Unterminated SQL value.');$values[]=$value;
    }elseif(preg_match('/\G(?:NULL|[-+]?\d+(?:\.\d+)?)(?=\s*[,\)])/i',$sql,$m,0,$i)){
     $i+=strlen($m[0]);$values[]=strcasecmp($m[0],'NULL')===0?null:$m[0];
    }else throw new \RuntimeException('Unsupported SQL value. Export plain INSERT VALUES with quoted text.');
    $space();$delimiter=$sql[$i++]??'';if($delimiter===')')break;if($delimiter!==',')throw new \RuntimeException('Invalid SQL tuple.');
   }
   yield $values;$space();if($i===$n)return;if($sql[$i++]!==',')throw new \RuntimeException('Unsupported SQL suffix.');
  }
 }
}
