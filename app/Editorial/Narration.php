<?php
namespace App\Editorial;
use App\Models\Article;
final class Narration{
 public const VOICES=['ne'=>['ne-NP-HemkalaNeural'=>'Hemkala (female)','ne-NP-SagarNeural'=>'Sagar (male)'],'en'=>['en-GB-SoniaNeural'=>'Sonia (female)','en-GB-RyanNeural'=>'Ryan (male)']];
 public static function isAudio(string $kind):bool{return in_array($kind,['audio','audio_en'],true);}
 public static function english(string $kind):bool{return $kind==='audio_en';}
 public static function available(Article $a,bool $en):bool{return $a->hasEdition($en)&&!$a->retainedEdition($en);}
 public static function text(Article $a,bool $en):array{
  if(!self::available($a,$en))throw new \RuntimeException('narration_edition_unavailable');
  $title=trim($a->editionTitle($en));$body=trim(ArticleText::plain($a->editionBody($en),$a->editionFormat($en)));
  return [$title,$body];
 }
 public static function hash(Article $a,bool $en):string{return hash('sha256',json_encode(self::text($a,$en),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
 public static function matches(Article $a,string $kind,array $payload):bool{
  $en=self::english($kind);
  if(!self::available($a,$en))return false;
  // Existing approved Nepali audio remains compatible until regenerated.
  return isset($payload['narration_hash'])?($payload['language']??null)===($en?'en':'ne')&&hash_equals(self::hash($a,$en),(string)$payload['narration_hash']):$kind==='audio';
 }
 public static function ssml(string $title,string $body,bool $en,string $voice):string{
  $lang=$en?'en':'ne';if(!isset(self::VOICES[$lang][$voice]))throw new \RuntimeException('invalid_narration_voice');
  $locale=$en?'en-GB':'ne-NP';$escape=static fn($s)=>htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$s),ENT_XML1|ENT_QUOTES,'UTF-8');
  $paragraphs=preg_split('/\R+/u',$body,-1,PREG_SPLIT_NO_EMPTY);
  $ssml='<speak version="1.0" xmlns="http://www.w3.org/2001/10/synthesis" xml:lang="'.$locale.'"><voice name="'.$voice.'"><prosody rate="-4%">'.$escape($title).'<break time="650ms"/>';
  foreach($paragraphs as $i=>$p){if($i)$ssml.='<break time="360ms"/>';$ssml.=$escape(trim($p));}
  return $ssml.'</prosody></voice></speak>';
 }
}
