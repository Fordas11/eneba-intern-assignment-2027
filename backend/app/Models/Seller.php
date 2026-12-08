<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Seller extends Model
{
    protected $fillable = ['name', 'rating', 'user_id'];

    /** Local scope: adds reviews_avg_rating and reviews_count, which displayRating() needs. */
    public function scopeWithRating(Builder $query): void
    {
        $query->withAvg('reviews', 'rating')->withCount('reviews');
    }

    /**
     * The rating buyers see: the average of real reviews, or the seeded rating while there are none
     * (null for a new seller without reviews). Needs withRating().
     */
    public function displayRating(): ?float
    {
        if ($this->reviews_count > 0) {
            return round((float) $this->reviews_avg_rating, 1);
        }

        return $this->rating === null ? null : (float) $this->rating;
    }

    /** The account behind this store. Null for the seeded sellers. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }
}
