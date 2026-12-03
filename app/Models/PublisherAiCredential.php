<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PublisherAiCredential extends Model {
 protected $fillable=['organisation_id','openai_key','speech_key','speech_region','speech_voice','speech_voice_en'];
 protected $hidden=['openai_key','speech_key'];
 protected function casts():array{return ['openai_key'=>'encrypted','speech_key'=>'encrypted'];}
}
