<?php
namespace App\Hosting;

/** Explicit remapping for reviewed relational and structured editorial references. */
final class TenantReturnMapping{
 private const REFERENCES=['category_id'=>'categories','user_id'=>'users','article_id'=>'articles','video_featured_id'=>'articles','advertisement_id'=>'advertisements','media_asset_id'=>'media_assets','asset_id'=>'media_assets','logo_id'=>'media_assets','recovery_placeholder_asset_id'=>'media_assets','reader_account_id'=>'reader_accounts','reader_comment_id'=>'reader_comments','parent_id'=>'reader_comments','wordpress_transfer_id'=>'wordpress_transfers','job_id'=>'wordpress_imports'];
 private const JSON_COLUMNS=['inline_media','retained_translation','snapshot','draft','published','payload','pending_payload','report','legacy_data','details','additional_placements','additional_category_ids'];
 public function __construct(private array $maps,private array $paths,private int $source,private int $target){}
 public function id(string $table,mixed $id):int{
  if(!is_numeric($id)||!isset($this->maps[$table][(int)$id]))throw new \RuntimeException('Unresolved reference to '.$table.'.');
  return $this->maps[$table][(int)$id];
 }
 public function structured(mixed $value,?string $key=null):mixed{
  if($value===null)return null;
  if(in_array($key,['menu','additional_category_ids'],true)&&is_array($value))return array_map(fn($id)=>$this->id('categories',$id),$value);
  if(isset(self::REFERENCES[$key??''])&&!is_array($value))return $this->id(self::REFERENCES[$key],$value);
  if(is_array($value)){foreach($value as $k=>$v)$value[$k]=$this->structured($v,is_string($k)?$k:null);return $value;}
  if(is_string($value)&&isset($this->paths[$value]))return $this->paths[$value];
  if(is_string($value)&&str_starts_with($value,'sites/'))throw new \RuntimeException('Unresolved structured media path.');
  return $value;
 }
 public function row(string $table,array $row):array{
  if(isset($row['id']))$row['id']=$this->id($table,$row['id']);
  if(isset($row['website_id'])){
   if((int)$row['website_id']!==$this->source)throw new \RuntimeException('Cross-tenant row.');
   $row['website_id']=$this->target;
  }
  foreach(self::REFERENCES as $key=>$relation)if(isset($row[$key]))$row[$key]=$this->id($relation,$row[$key]);
  foreach(['image_path','path'] as $key)if(isset($row[$key])&&$row[$key]!=='')$row[$key]=$this->structured($row[$key]);
  foreach(self::JSON_COLUMNS as $key)if(isset($row[$key])){
   // WordPress legacy IDs and historical source metadata are not target DB identities.
   if($key==='legacy_data')continue;
   $value=json_decode($row[$key],true,512,JSON_THROW_ON_ERROR);
   $row[$key]=json_encode($this->structured($value,$key==='additional_category_ids'?$key:null),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  }
  return $row;
 }
}
