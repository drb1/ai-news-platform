<?php
namespace App\Cms;

final class ContentLanguage{
 // BCP 47 language, optional script and region, optional variants. Canonical
 // lowercase URL identity; no fixed list of languages or countries.
 public const PATTERN='[a-z]{2,3}(?:-[a-z]{4})?(?:-(?:[a-z]{2}|[0-9]{3}))?(?:-(?:[a-z0-9]{5,8}|[0-9][a-z0-9]{3}))*';
 public static function valid(mixed $value):bool{return is_string($value)&&strlen($value)<=35&&preg_match('/^'.self::PATTERN.'$/D',$value)===1;}
 public static function name(string $locale):string{
  $name=\Locale::getDisplayName($locale,'en');
  return $name?:$locale;
 }
 public static function native(string $locale):string{return \Locale::getDisplayName($locale,$locale)?:$locale;}
 public static function direction(string $locale):string{
  $parts=explode('-',$locale);$script=isset($parts[1])&&strlen($parts[1])===4?$parts[1]:null;
  if($script!==null)return in_array($script,['arab','hebr','thaa','nkoo','adlm','rohg','syrc','samr','mand'],true)?'rtl':'ltr';
  return in_array($parts[0],['ar','fa','he','ur','ps','sd','yi','dv','ug','ckb'],true)?'rtl':'ltr';
 }
 public static function rules():array{return ['required','string','max:35','regex:/^'.self::PATTERN.'$/D'];}
}
