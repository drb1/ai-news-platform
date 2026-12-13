<?php
namespace App\Cms;
use App\Models\Website;

final class WebsiteTypes {
 public const LABELS=['news'=>'News & Media','business'=>'Business & Corporate','blog'=>'Blog & Personal','education'=>'Education','travel'=>'Travel & Tourism','community'=>'Community & Non-profit','professional'=>'Professional Services','directory'=>'Directory & Listings'];
 public const MODULES=[
  'business'=>['page','service','team','portfolio','testimonial'],
  'blog'=>['page','post','team'],
  'education'=>['page','course','team','event'],
  'travel'=>['page','tour','destination','testimonial'],
  'community'=>['page','event','team','announcement'],
  'professional'=>['page','service','team','portfolio','testimonial'],
  'directory'=>['page','listing'],
 ];
 public const TITLES=['page'=>'Pages','service'=>'Services','team'=>'Team','portfolio'=>'Portfolio','testimonial'=>'Testimonials','post'=>'Posts','course'=>'Courses','event'=>'Events','tour'=>'Tour packages','destination'=>'Destinations','announcement'=>'Announcements','listing'=>'Listings'];
 public const FIELDS=[
  'page'=>[],'service'=>['price'=>'Indicative price'],'team'=>['role'=>'Role / designation'],
  'portfolio'=>['client'=>'Client','year'=>'Year'],'testimonial'=>['attribution'=>'Attribution'],'post'=>['author'=>'Author'],
  'course'=>['duration'=>'Duration','requirements'=>'Entry requirements','fee'=>'Course fee'],
  'event'=>['date'=>'Date and time','location'=>'Location'],'tour'=>['duration'=>'Duration','destination'=>'Destination','price'=>'Indicative price'],
  'destination'=>['region'=>'Region'],'announcement'=>['date'=>'Date'],'listing'=>['location'=>'Location','category'=>'Category','website'=>'Website (display text)'],
 ];
 public static function enabled(Website $site):bool{return !config('remote.mode')&&!$site->remote_server_id&&isset(self::MODULES[$site->website_type??'news']);}
 public static function modules(Website $site):array{return self::MODULES[$site->website_type??'news']??[];}
 public static function label(Website $site):string{return self::LABELS[$site->website_type??'news']??self::LABELS['news'];}
 public static function theme(Website $site):string{
  $theme=$site->publisher_profile['cms_theme']??'editorial';
  return in_array($theme,['editorial','modern','classic'],true)?$theme:'editorial';
 }
}
