<?php

namespace App\Models;

use App\HomeBlocks\BannerBlock;
use App\HomeBlocks\BestsellersBlock;
use App\HomeBlocks\DealsBlock;
use App\HomeBlocks\HomeBlockSource;
use App\HomeBlocks\NewReleasesBlock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class HomeBlock extends Model
{
    protected $fillable = ['position', 'type', 'title', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** `type` => the class that builds that block's content. A type missing here is ignored. */
    public const SOURCES = [
        'banner' => BannerBlock::class,
        'bestsellers' => BestsellersBlock::class,
        'deals' => DealsBlock::class,
        'new_releases' => NewReleasesBlock::class,
    ];

    /** Blocks that are switched on and have a class to build them, in page order. */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_active', true)->whereIn('type', array_keys(self::SOURCES))->orderBy('position')->orderBy('id');
    }

    public function source(): HomeBlockSource
    {
        $class = self::SOURCES[$this->type];

        return new $class;
    }
}
