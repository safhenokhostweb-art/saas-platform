<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiskCleanupLog extends Model
{
    protected $fillable = ['user_id','mode','status','deleted_count','freed_bytes','deleted_paths','errors'];
    protected $casts = ['deleted_paths'=>'array','errors'=>'array'];
}