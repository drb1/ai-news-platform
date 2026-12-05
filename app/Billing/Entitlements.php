<?php
namespace App\Billing;
use App\Models\Licence;use App\Tenancy\CurrentSite;
class Entitlements {
 public function licence():?Licence{return app(CurrentSite::class)->get()->organisation->licence()->with('plan')->first();}
 public function permits(string $feature):bool {$l=$this->licence();return $l!==null&&$l->isActive()&&$l->plan!==null&&app(\App\Hosting\RemoteLease::class)->permits($l,$feature)&&in_array($feature,$l->plan->features??[],true);}
 public function require(string $feature):void {abort_unless($this->permits($feature),403,'Feature not available under the current licence.');}
 public function requireAi(string $kind):Licence {$l=$this->licence();abort_unless($l&&$l->isActive()&&app(\App\Hosting\RemoteLease::class)->permits($l,'ai.'.($kind==='thumbnail'?'editor':($kind==='audio_en'?'audio':$kind)))&&in_array('ai.'.($kind==='thumbnail'?'editor':($kind==='audio_en'?'audio':$kind)),$l->plan?->features??[],true),403,'AI feature not licensed.');abort_unless(($l->ai_mode==='platform'&&$l->kind==='complimentary')||$l->ai_mode==='byok'||$l->ai_mode==='gateway'||($l->ai_mode==='prepaid'&&app()->environment('local','testing')&&config('billing.test_enabled')&&config('billing.allow_test_ai')),403,'AI billing is not enabled for this licence.');return $l;}
}
