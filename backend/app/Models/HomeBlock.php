<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeBlock extends Model
{
    protected $fillable = ['position', 'type', 'title', 'source', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
