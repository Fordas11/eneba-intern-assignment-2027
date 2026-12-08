<?php

namespace App\HomeBlocks;

/** One kind of homepage block. Each implementation owns the query that feeds it. */
interface HomeBlockSource
{
    /** The block's content as plain arrays (ready for JSON). Empty means "nothing to show". */
    public function items(): array;

    /** Where "See all" leads (a frontend path with the matching sort or filter), or null for none. */
    public function seeAll(): ?string;
}
