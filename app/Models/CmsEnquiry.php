<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsEnquiry extends Model {
 use \App\Tenancy\BelongsToWebsite;
 protected $fillable=['name','email','message','status'];
}
