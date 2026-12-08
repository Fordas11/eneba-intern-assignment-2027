<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Seller extends Model
{
    protected $fillable = ['name', 'rating'];

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }
}
