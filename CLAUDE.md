# CLAUDE.md

Eneba-style game-key marketplace. Intern homework assignment.
Decisions and their reasons are listed in [docs/decisions.md](docs/decisions.md).

## Stack

- **Frontend:** React and TypeScript with Vite, React Router, and plain `fetch`. Hosted on Vercel.
- **Backend:** PHP 8.4 and Laravel, as a REST JSON API with Sanctum bearer tokens. Hosted on Render as a Docker container (free tier).
- **Database:** PostgreSQL on Neon, with the `pg_trgm` extension for search. Locally it runs as Postgres in docker compose.
- **Payment:** simulated, with no provider.

## Repo layout

```
/frontend   Vite app (src/api, src/pages, src/components, src/theme.css)
/backend    Laravel app (API only) + Dockerfile
/docs       decisions.md, other notes
/ai-logs    exported AI chat transcripts (a deliverable)
docker-compose.yml   local backend + postgres
render.yaml          Render blueprint for the backend
```

## Scope

Every part of the brief works end to end, but most parts are kept minimal. Two parts go deep:

1. **Search.** It tolerates typos and partial names using `pg_trgm`, and the header has autocomplete.
2. **Checkout.** Key reservation is atomic, so a key can never be sold twice. Order states are explicit, and a test proves it.

Eneba styling applies to every screen. It is simple but on brand, and every token comes from `frontend/src/theme.css`. It is not a cut candidate. The trim order for when time is short is in `docs/decisions.md`.

These parts are deliberately minimal. (Seller accounts and seller reviews are an extension beyond the assignment brief; the brief's buyer flow doesn't depend on them.)
- Sellers: register as a seller, then a dashboard to offer existing products, set prices and paste keys. No payouts, moderation, product editing or seller verification. No admin UI. The seeded sellers have no account.
- Reviews: one per paid order item, 1-5 stars and an optional comment. No editing or moderation.
- Filters cover platform, region, price and sort (no genre filter).
- Auth is register, login and logout only.

## Data model

Money is stored as integer cents in EUR. Every table has `id` and `created_at`/`updated_at`.

| table | columns | notes |
|---|---|---|
| users | name, email, password, role | role: `buyer` \| `seller` (CHECK) |
| sellers | name (unique for new stores), rating?, user_id? | `user_id` null for seeded sellers; `rating` = seeded fallback, null for new stores |
| products | slug, title, platform, region, genre, image_url, description, release_date, msrp_cents | GIN `gin_trgm_ops` index on `title` |
| offers | product_id, seller_id, price_cents | stock = count of available keys |
| product_keys | offer_id, code, status, order_id?, reserved_until? | status: `available` \| `reserved` \| `sold` |
| orders | user_id, status, total_cents, expires_at, paid_at? | status: `pending` → `paid` \| `failed` \| `expired` |
| order_items | order_id, offer_id, product_key_id, price_cents, revealed_at? | one row per key; price copied at checkout |
| reviews | order_item_id (unique), seller_id, user_id, rating, comment? | rating 1-5 (CHECK); one review per bought key |
| home_blocks | position, type, title, is_active | homepage layout. `type` = banner \| bestsellers \| deals \| new_releases, and names the class in `app/HomeBlocks` that builds the block |
| banners | title, subtitle, image_url, link_url, position, is_active | data for the banner block |

The homepage data is derived as follows:
- **Bestsellers** are the products with the most `sold` keys.
- **Deals** are the products whose cheapest offer is furthest below `msrp_cents` (only ones really below it).
- **New releases** are the most recently released products.
- Every product block only contains products with an in-stock offer. Disabled blocks and unknown types are not in the layout. A block with no content renders nothing.

### Checkout invariants (do not break)

- A reservation lasts **15 minutes**. Both `orders.expires_at` and `product_keys.reserved_until` are set to now + 15 min.
- Keys are reserved inside one DB transaction with `SELECT ... FOR UPDATE SKIP LOCKED`. If there aren't enough keys, the order rolls back and the API returns 409.
- A key counts as available when `status = 'available'` OR (`status = 'reserved'` AND `reserved_until < now()`). Expired reservations are freed "lazily" this way, with no cron job.
- Paying locks the order's keys again. Payment succeeds only if every key still has `order_id = this order` and the order hasn't expired. Only then does it set keys → `sold` and the order → `paid`.
- `product_keys.order_id` says who holds a key. `order_items` is only the receipt, and an expired order's items may point at a key now held by another order.
- A `sold` key never changes again. Key codes are returned only for `paid` orders that belong to the requesting user, and only for items the buyer has revealed (`order_items.revealed_at`).

## API (`/api`)

```
GET  /health
GET  /home/layout                       active blocks in order: [{id, type, title}]
GET  /home/blocks/{id}                  one block's content {id, type, title, see_all, items}, built by its class in app/HomeBlocks; 404 if disabled or unknown
GET  /products?q=&platform=&region=&min_price=&max_price=&sort=&page=
                                        platform/region: comma-separated (Steam,Xbox); prices in cents;
                                        sort: relevance (default with q) | newest (default) | price_asc | price_desc | bestselling | discount;
                                        24 per page (Laravel paginator JSON)
                                        only products with an in-stock offer; price = cheapest in-stock offer
GET  /products/{slug}                   product + in-stock offers (seller, price, stock), cheapest first
GET  /search/suggest?q=                 autocomplete: 2+ chars, max 8, same matching/shape as /products
GET  /filters                           distinct platforms and regions
GET  /sellers/{id}                      public seller page: name, rating, reviews_count, since, keys_sold, in-stock offers (product-card shape, the seller's own price, max 24, cheapest first), latest 20 reviews (buyer first name only)
POST /auth/register | /auth/login       -> {data:{user, token}}; 422 with field errors; 10 requests/min per IP
                                        register: account_type buyer (default) | seller, store_name required for sellers
POST /auth/logout                       (auth) 204, revokes the token used
GET  /me                                (auth) -> {data:{id,name,email,role,seller_id}}
POST /orders  {items:[{offer_id,qty}]}  (auth) reserve keys, 201 pending order; 409 {offer_id, available} if short;
                                        422 on items.N.offer_id if a seller orders their own offer
GET  /orders                            (auth) own orders (expired ones are marked on read)
GET  /orders/{id}                       (auth, owner else 404) items; a key code only when the order is paid AND the item was revealed
POST /orders/{id}/items/{item}/reveal  (auth, owner else 404) 409 unless paid; sets order_items.revealed_at, returns the item with its code
POST /orders/{id}/pay {outcome}         (auth) simulated: "success" | "fail"; 409 if not pending or expired
POST /orders/{id}/items/{item}/review {rating, comment?}
                                        (auth, owner else 404) 409 unless paid or if already reviewed; 403 on your own offer

Seller dashboard (auth + seller account; buyers get 403, another seller's offer is 404):
GET   /seller/dashboard                 my offers with stock, sold, revenue_cents + totals + reviews {rating, count, latest 20}
GET   /seller/products?q=               product picker: same search, no in-stock filter, my_offer_id per product
POST  /seller/offers {product_id, price_cents}   existing products only; one offer per product (422)
PATCH /seller/offers/{id} {price_cents}           affects future checkouts only
POST  /seller/offers/{id}/keys {keys}             one per line, max 500; -> {added, rejected:[{code, reason}]}
```

### Search

Search lives in `app/Services/ProductSearch.php`. A title matches when it contains `q` (ILIKE) or `q <% title` (pg_trgm word similarity ≥ 0.55). Results are ranked by `word_similarity`. Wrap queries that use `apply()` in `withThreshold()`, which sets the threshold for one transaction. Before changing the threshold, see the measurements in decisions.md.

### Auth

Sanctum bearer tokens. Every route that touches accounts or orders goes inside the `auth:sanctum` group in `routes/api.php`, which answers 401 JSON without a valid token. Frontend: `auth/AuthContext.tsx` holds the user and token, `auth/RequireAuth.tsx` guards routes (sends signed-out visitors to `/login` with `state.from`, and the login page returns them there), and any 401 on a signed-in request logs the user out (`api/client.ts`).

### Checkout

The logic lives in `app/Services/Checkout.php` (`reserve`, `pay`, `expireIfDue`). The step-by-step walkthrough is in decisions.md. The frontend cart is `src/cart/` (localStorage, one line per offer).

Flow: `/product/:slug` → `/cart` → `/checkout` (guarded) → `/orders/:id/pay` → `/orders/:id` (reveal keys, review sellers).
Seller pages: `/seller` (guarded by `RequireAuth` + `RequireSeller`), public `/sellers/:id`.

Tests:
- `CheckoutTest` covers the API flows.
- `CheckoutRaceTest` forks real parallel processes. It needs `pcntl` (in the Dockerfile) and commits data, so it truncates tables when done.

### Sellers and reviews

- A seller account is a `users` row with `role = seller` plus its `sellers` row (`user_id`), created together at register.
- Seller routes sit behind the `seller` middleware (`app/Http/Middleware/EnsureSeller.php`). Offer ids in seller routes use `{myOffer}`, bound in `routes/api.php` to the signed-in seller's own offers: another seller's offer is 404, and the lookup runs before validation so a bad body can't reveal that it exists.
- Seller-created offers are ordinary `offers` rows: checkout (`Checkout.php`) is unchanged and treats them like any other. `CreateOrderRequest` refuses a seller's own offers before `reserve()` runs.
- Key upload (`app/Services/KeyUpload.php`) is one `INSERT ... ON CONFLICT (code) DO NOTHING RETURNING code`: the unique index decides, so duplicates (in the paste, in the store, or from a concurrent upload) are rejected and listed. The response never says whose key a duplicate is.
- Dashboard numbers: stock = free keys (same rule as checkout), sold = `sold` keys, revenue = `order_items.price_cents` of paid orders.
- Rating = average of reviews, else the seeded `sellers.rating`, else null ("New seller"): `Seller::withRating()` + `displayRating()`. Not stored, so it can't drift.
- A price edit never changes an order already placed: `order_items.price_cents` is copied at checkout.

Tests: `SellerRegistrationTest`, `SellerDashboardTest` (permissions, key upload), `SellerCheckoutTest` (end to end, own offer, price edit vs pending order), `ReviewTest`.

## Conventions

- **Backend:** follow plain Laravel conventions with no custom abstractions.
  - **Controllers** stay thin. They live in `app/Http/Controllers/Api`.
  - **Validation** goes in **Form Requests**: classes that validate input before the controller runs.
  - **JSON shape** comes from **API Resources**: classes that turn a model into JSON.
  - **Logic** that touches several tables, such as checkout and search, goes in `app/Services/*`. Each one is a plain class.
  - **Schema changes** are made only through migrations.
- **Raw SQL** is allowed only where Eloquent can't express it cleanly (trigram operators, `SKIP LOCKED`, the key upload's `ON CONFLICT ... RETURNING`). Always use bound parameters.
- **Frontend:**
  - All HTTP goes through `src/api/client.ts`.
  - The cart lives in React context and is saved to `localStorage`.
  - Every button is `components/Button.tsx` (`variant` primary or secondary, `to` for links). Don't style buttons per page.
  - GETs retry through a Render cold start (`api/client.ts`); don't add your own retry or timeout logic.
  - Theme tokens (colours, fonts, spacing) are CSS variables in `src/theme.css`, and components use CSS Modules.
  - Nothing on the homepage is hardcoded. It renders whatever `/home/layout` returns. `pages/HomePage.tsx` gets the layout, then each `home/HomeBlock.tsx` fetches its own content (own loading and error state) and maps its type to a component.
- **Auth token:** stored in `localStorage`, an accepted XSS trade-off (see decisions). Never use `dangerouslySetInnerHTML` and never add third-party scripts.
- **Branding:** the look is Eneba-like, but the app uses its own wordmark ("KeyBazaar") and shows a "demo, not affiliated, no real payments" notice.
- **Comments:** explain *why*, not *what*.

## How to run

Prerequisites: Docker or Podman, and Node 20+. PHP and Composer are not needed on the host, so ignore any scaffold instructions that say otherwise. On this machine the Docker socket needs root, so use `podman compose` wherever these docs say `docker compose`; the commands are otherwise the same.

```bash
# backend + local postgres
docker compose up --build            # API on http://localhost:8000
docker compose exec api php artisan migrate:fresh --seed   # ~150 products, ~500 offers, ~15k fake keys (wipes the DB)
docker compose exec api php artisan test

# frontend
cd frontend && npm install && npm run dev   # http://localhost:5173
```

Run Composer and Artisan inside the container, for example: `docker compose exec api composer require ...`.

### Seeding the production database (Neon)

Render runs `migrate --force` on every start, so the schema appears on its own. Seeders are NOT run by Render. Run them once from your machine, pointing the local container at Neon. Setting `APP_ENV=production` matters: it stops the seeder creating the demo user.

```bash
read -rs NEON_URL   # paste the Neon connection string (with ?sslmode=require), then Enter; keeps it out of shell history
podman compose run --rm -e APP_ENV=production -e DB_URL="$NEON_URL" api php artisan db:seed --force
unset NEON_URL
```

The seeders are not idempotent: running `db:seed` twice fails on the unique product slugs. To reset Neon, use `migrate:fresh --seed --force` with the same command (this wipes it).

### Environment

The backend reads `backend/.env` (copy it from `.env.example`). It needs these variables:
- `DB_URL`: a Neon connection string with `sslmode=require`, used in production.
- `FRONTEND_URL`: the allowed CORS origin (comma-separated for several). This project's other `*.vercel.app` URLs are allowed by `FRONTEND_URL_PATTERN`, which has a default in `config/cors.php`.
- `APP_KEY`

The frontend needs `VITE_API_URL`, the backend base URL.

### Deploy

- **Backend:** Render reads `render.yaml`. Secrets are set in the Render dashboard. The container runs migrations on start.
- **Frontend:** a Vercel project with root directory `frontend` and `VITE_API_URL` set.
- **Render free tier:** the service sleeps when idle, so the frontend pings `/api/health` on load and shows a "waking server" state.

## AI logs

The full chat history is a deliverable. Export each session into `/ai-logs` with Claude Code's `/export` command, or copy the JSONL transcript from `~/.claude/projects/`.
