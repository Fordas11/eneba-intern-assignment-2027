<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Typo-tolerant product search with pg_trgm.
 *
 * A title matches when either:
 *  - it contains the query as a plain substring (ILIKE), which covers short and partial input like "el", or
 *  - the query is "word-similar" to some part of the title (the `<%` operator), which covers typos like "witchr".
 * Both conditions can use the GIN trigram index on products.title.
 *
 * Results are ranked by word_similarity(query, title): 1.0 when the query appears whole in the title,
 * lower the more trigrams differ.
 */
class ProductSearch
{
    /**
     * Minimum word_similarity for a fuzzy match. Measured against the seeded catalogue with 28 typo/partial
     * queries and 5 queries that should match nothing (docs/decisions.md, "Search"):
     *   0.50 finds 28/28 but adds 33 unrelated rows ("banana" -> Bannerlord, "stardew" -> Star Wars)
     *   0.55 finds 27/28 (misses "sekro" -> Sekiro) and the unrelated rows drop to legitimate substring hits
     *   0.60 (pg_trgm's default) finds 26/28 (also misses "witcher steam") with the same 17 unrelated rows, so it gains nothing
     */
    public const THRESHOLD = 0.55;

    /** Restrict $query to products matching $term and add a `relevance` column for ordering. */
    public function apply(Builder $query, string $term): void
    {
        // Escape LIKE wildcards so "%" or "_" typed by a user are searched for literally.
        $like = '%'.addcslashes($term, '\\%_').'%';

        $query->where(function (Builder $q) use ($term, $like) {
            $q->where('products.title', 'ilike', $like)
                ->orWhereRaw('? <% products.title', [$term]);
        })->selectRaw('word_similarity(?, products.title) as relevance', [$term]);
    }

    /**
     * Runs $callback with our threshold in effect. `<%` reads the threshold from the setting
     * pg_trgm.word_similarity_threshold. set_config(..., true) changes it only until the transaction ends,
     * so it can't leak to other requests, even through a connection pooler that shares sessions.
     */
    public function withThreshold(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            DB::select("select set_config('pg_trgm.word_similarity_threshold', ?, true)", [(string) self::THRESHOLD]);

            return $callback();
        });
    }
}
