<?php
namespace App\Tenancy;
use App\Models\Website;
use LogicException;
final class CurrentSite {
 private ?Website $site=null;
 public function set(Website $site):void {$this->site=$site;}
 public function clear():void {$this->site=null;}
 public function get():Website {return $this->site??throw new LogicException('No website context.');}
 public function id():int {return $this->get()->id;}
 public function run(Website $site, callable $callback):mixed {$previous=$this->site;$this->site=$site;try{return $callback();}finally{$this->site=$previous;}}
}
