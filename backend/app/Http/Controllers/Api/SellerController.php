<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\AddKeysRequest;
use App\Http\Requests\Seller\ProductPickerRequest;
use App\Http\Requests\Seller\StoreOfferRequest;
use App\Http\Requests\Seller\UpdateOfferRequest;
use App\Http\Resources\ReviewResource;
use App\Http\Resources\SellerOfferResource;
use App\Models\Seller;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductKey;
use App\Services\KeyUpload;
use App\Services\ProductSearch;
use Illuminate\Http\Request;

/** The seller dashboard. Every route here runs behind auth:sanctum + EnsureSeller (routes/api.php). */
class SellerController extends Controller
{
    public function __construct(private ProductSearch $search, private KeyUpload $keys) {}

    /** My offers with stock, sales and revenue, plus totals and my reviews. */
    public function dashboard(Request $request)
    {
        $offers = $this->offersWithStats($request->user()->seller->offers()->getQuery())
            ->with('product')
            ->orderByDesc('id')
            ->get();

        // withRating() adds the review average and count that displayRating() needs.
        $seller = Seller::withRating()->findOrFail($request->user()->seller->id);
        $latest = $seller->reviews()->with(['user', 'orderItem.offer.product'])->latest('id')->limit(SellerProfileController::REVIEWS)->get();

        return SellerOfferResource::collection($offers)->additional([
            'totals' => [
                'offers' => $offers->count(),
                'stock' => $offers->sum('stock'),
                'sold' => $offers->sum('sold'),
                'revenue_cents' => (int) $offers->sum('revenue_cents'),
            ],
            // The same reviews buyers see on the public page, with the same rating rule.
            'reviews' => [
                'rating' => $seller->displayRating(),
                'count' => (int) $seller->reviews_count,
                'latest' => ReviewResource::collection($latest)->resolve(),
            ],
        ]);
    }

    /**
     * Product picker for "new offer". Same search as the store, but without the in-stock filter:
     * a seller may want to sell a game nobody has in stock. Says which ones I already offer.
     */
    public function products(ProductPickerRequest $request)
    {
        $term = trim($request->validated('q'));
        $sellerId = $request->user()->seller->id;

        $products = $this->search->withThreshold(function () use ($term) {
            $query = Product::query()->select('products.*');
            $this->search->apply($query, $term);

            return $query->orderByDesc('relevance')->orderBy('products.id')->limit(10)->get();
        });
        $mine = Offer::where('seller_id', $sellerId)->whereIn('product_id', $products->pluck('id'))->pluck('id', 'product_id');

        return response()->json(['data' => $products->map(fn (Product $p) => [
            'id' => $p->id,
            'title' => $p->title,
            'platform' => $p->platform,
            'region' => $p->region,
            'msrp_cents' => $p->msrp_cents,
            'my_offer_id' => $mine[$p->id] ?? null,
        ])]);
    }

    public function storeOffer(StoreOfferRequest $request)
    {
        $offer = $request->user()->seller->offers()->create($request->validated());

        return (new SellerOfferResource($this->reload($offer)))->response()->setStatusCode(201);
    }

    /**
     * New price for future checkouts. Orders already reserved keep the price copied into
     * order_items.price_cents at checkout, so a pending order can't change while it's being paid.
     */
    public function updateOffer(UpdateOfferRequest $request, Offer $myOffer)
    {
        $offer = $myOffer; // only ever one of mine: see Route::bind('myOffer') in routes/api.php
        $offer->update($request->validated());

        return new SellerOfferResource($this->reload($offer));
    }

    /** Paste keys, one per line. Returns how many went in and which lines were rejected (and why). */
    public function addKeys(AddKeysRequest $request, Offer $myOffer)
    {
        $offer = $myOffer;
        $result = $this->keys->add($offer, $request->validated('keys'));

        return response()->json(['data' => $result + ['offer' => new SellerOfferResource($this->reload($offer))]]);
    }

    private function reload(Offer $offer): Offer
    {
        return $this->offersWithStats(Offer::whereKey($offer->id))->with('product')->firstOrFail();
    }

    /**
     * stock = keys a buyer could reserve now (same rule as checkout), sold = sold keys,
     * revenue = what paid orders paid for this offer (each paid order item is one sold key).
     */
    private function offersWithStats($query)
    {
        return $query->withCount([
            'keys as stock' => fn ($keys) => $keys->free(),
            'keys as sold' => fn ($keys) => $keys->where('status', ProductKey::SOLD),
        ])->withSum(['items as revenue_cents' => fn ($items) => $items->whereHas('order', fn ($o) => $o->where('status', Order::PAID))], 'price_cents');
    }
}
