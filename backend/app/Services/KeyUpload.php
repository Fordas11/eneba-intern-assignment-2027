<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\ProductKey;
use Illuminate\Support\Facades\DB;

/** Adds pasted key codes to a seller's offer. Codes are unique across the whole store. */
class KeyUpload
{
    public const MAX_KEYS = 500;

    /** A code: 4-100 characters, no spaces. Anything else is almost certainly a paste mistake. */
    private const VALID = '/^\S{4,100}$/';

    /**
     * @return array{added: int, rejected: list<array{code: string, reason: string}>}
     */
    public function add(Offer $offer, string $pasted): array
    {
        $rejected = [];
        $candidates = [];

        foreach (preg_split('/\R/', $pasted) as $line) {
            $code = trim($line);
            if ($code === '') {
                continue; // blank lines are just formatting
            }
            if (! preg_match(self::VALID, $code)) {
                $rejected[] = ['code' => $code, 'reason' => 'invalid'];
            } elseif (isset($candidates[$code])) {
                $rejected[] = ['code' => $code, 'reason' => 'duplicate']; // twice in the same paste
            } else {
                $candidates[$code] = true;
            }
        }

        $inserted = $candidates === [] ? [] : $this->insertNew($offer, array_keys($candidates));

        // Anything not inserted already existed somewhere in the store. We deliberately don't say whose key it is.
        foreach (array_diff(array_keys($candidates), $inserted) as $code) {
            $rejected[] = ['code' => $code, 'reason' => 'duplicate'];
        }

        return ['added' => count($inserted), 'rejected' => $rejected];
    }

    /**
     * One INSERT ... ON CONFLICT DO NOTHING RETURNING code: the unique index on product_keys.code decides,
     * so two sellers pasting the same code at the same moment can't both get it, and we learn exactly
     * which codes went in, in one round trip. (Raw SQL: the query builder can't combine ignore + returning.)
     *
     * @param  list<string>  $codes
     * @return list<string> the codes that were inserted
     */
    private function insertNew(Offer $offer, array $codes): array
    {
        $now = now();
        $values = implode(',', array_fill(0, count($codes), '(?, ?, ?, ?, ?)'));
        $bindings = [];
        foreach ($codes as $code) {
            array_push($bindings, $offer->id, $code, ProductKey::AVAILABLE, $now, $now);
        }

        $rows = DB::select(
            "insert into product_keys (offer_id, code, status, created_at, updated_at) values $values
             on conflict (code) do nothing returning code",
            $bindings,
        );

        return array_column($rows, 'code');
    }
}
