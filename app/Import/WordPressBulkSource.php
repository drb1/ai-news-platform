<?php
namespace App\Import;
use PDO;

/** Read editorial records only, in primary-key batches, from a separate source. */
final class WordPressBulkSource implements CmsBulkSource{
 private const COLS=[
  'posts'=>'ID post_author post_date_gmt post_title post_content post_excerpt post_status post_password post_name post_modified_gmt guid post_type',
  'postmeta'=>'post_id meta_key meta_value','terms'=>'term_id name slug',
  'term_taxonomy'=>'term_taxonomy_id term_id taxonomy parent','term_relationships'=>'object_id term_taxonomy_id',
  'users'=>'ID display_name','comments'=>'comment_ID comment_post_ID comment_author comment_date_gmt comment_content comment_approved comment_type comment_parent',
  'yoast_primary_term'=>'post_id term_id taxonomy','yoast_indexable'=>'object_id object_type object_sub_type permalink description language',
  'statistics_historical'=>'category page_id value',
 ];
 private array $columns=[];
 public function __construct(private PDO $db,private string $prefix,private bool $recoverUntitled=false){
  if(!preg_match('/^[A-Za-z0-9_]{1,50}_$/D',$prefix))throw new \RuntimeException('Invalid WordPress table prefix.');
  foreach(self::COLS as $table=>$columns){
   $name=$this->name($table);
   if($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'){
    $actual=array_column($db->query('PRAGMA table_info('.$name.')')->fetchAll(PDO::FETCH_ASSOC),'name');
   }else{
    try{$actual=array_column($db->query('SHOW COLUMNS FROM '.$name)->fetchAll(PDO::FETCH_ASSOC),'Field');}
    catch(\PDOException $e){if($e->getCode()!=='42S02')throw $e;$actual=[];}
   }
   if(!$actual){
    if(in_array($table,['yoast_primary_term','yoast_indexable','statistics_historical'],true))continue;
    throw new \RuntimeException('Required source table missing: '.$table.'.');
   }
   $expected=explode(' ',$columns);
   $required=$table==='yoast_indexable'?array_diff($expected,['language']):$expected;
   if(array_diff($required,$actual))throw new \RuntimeException('Required source columns missing in '.$table.'.');
   $this->columns[$table]=array_values(array_intersect($expected,$actual));
  }
 }
 private function name(string $table):string{return chr(96).$this->prefix.$table.chr(96);}
 private function select(string $table):string{return 'SELECT '.implode(',',array_map(fn($c)=>chr(96).$c.chr(96),$this->columns[$table])).' FROM '.$this->name($table);}
 private function query(string $sql,array $args=[]):array{
  $s=$this->db->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);
 }
 private function placeholders(array $items):string{return implode(',',array_fill(0,count($items),'?'));}
 private function related(string $table,string $key,array $ids,string $extra='',array $args=[]):array{
  if(!$ids||!isset($this->columns[$table]))return [];
  $rows=$this->query($this->select($table).' WHERE '.$key.' IN ('.$this->placeholders($ids).')'.$extra,array_merge($ids,$args));
  return array_values(array_filter(array_map(fn($r)=>WordPressSql::keep($table,$r),$rows),fn($r)=>$r!==null));
 }
 private function publicPosts():string{return "post_type='post' AND post_status='publish' AND post_password=''";}
 public function identity():string{return 'wordpress';}
 public function countThrough(int $through):int{return (int)$this->query('SELECT COUNT(*) AS n FROM '.$this->name('posts').' WHERE '.$this->publicPosts().' AND ID <= ?',[$through])[0]['n'];}
 public function normalize(array $page,string $language):array{return app(WordPressExport::class)->readTables($page['tables'],$this->prefix,$language);}
 public function normalizeResilient(array $page,string $language):array{return app(WordPressExport::class)->readTablesResilient($page['tables'],$this->prefix,$language,$this->recoverUntitled);}
 public function through():int{return (int)($this->query('SELECT MAX(ID) AS max_id FROM '.$this->name('posts').' WHERE '.$this->publicPosts())[0]['max_id']??0);}
 public function batch(int $after,int $through,int $limit):array{
  if($limit<1||$limit>50)throw new \RuntimeException('Batch size must be between 1 and 50.');
  $posts=$this->query($this->select('posts').' WHERE '.$this->publicPosts().' AND ID > ? AND ID <= ? ORDER BY ID ASC LIMIT '.$limit,[$after,$through]);
  if(!$posts)return ['last'=>$after,'tables'=>[]];
  $ids=array_column($posts,'ID');$last=(int)end($ids);$keys=WordPressExport::metaKeys();
  $meta=$this->related('postmeta','post_id',$ids,' AND meta_key IN ('.$this->placeholders($keys).')',$keys);
  $thumbs=[];foreach($meta as $m)if($m['meta_key']==='_thumbnail_id'&&ctype_digit((string)$m['meta_value'])&&(int)$m['meta_value']>0)$thumbs[]=(int)$m['meta_value'];
  $attachments=$this->related('posts','ID',array_values(array_unique($thumbs))," AND post_type='attachment'");
  $meta=array_merge($meta,$this->related('postmeta','post_id',array_column($attachments,'ID')," AND meta_key IN ('_wp_attached_file','_wp_attachment_metadata')"));
  $relations=$this->related('term_relationships','object_id',$ids);
  $tax=$this->related('term_taxonomy','term_taxonomy_id',array_values(array_unique(array_column($relations,'term_taxonomy_id'))));
  return ['last'=>$last,'tables'=>[
   'posts'=>array_merge($posts,$attachments),'postmeta'=>$meta,'term_relationships'=>$relations,'term_taxonomy'=>$tax,
   'terms'=>$this->related('terms','term_id',array_values(array_unique(array_column($tax,'term_id')))),
   'users'=>$this->related('users','ID',array_values(array_unique(array_column($posts,'post_author')))),
   'comments'=>$this->related('comments','comment_post_ID',$ids," AND comment_approved='1' AND comment_type IN ('','comment')"),
   'yoast_primary_term'=>$this->related('yoast_primary_term','post_id',$ids," AND taxonomy='category'"),
   'yoast_indexable'=>$this->related('yoast_indexable','object_id',$ids," AND object_type='post' AND object_sub_type='post'"),
   'statistics_historical'=>$this->related('statistics_historical','page_id',$ids),
  ]];
 }
}
