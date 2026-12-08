# Decisions

Each decision has a one-line reason and the alternative that was rejected.

## Stack and hosting

| Decision | Why | Rejected |
|---|---|---|
| React + TypeScript + Vite | The brief prefers TS. Vite is the fastest zero-config React setup. | Next.js: SSR isn't needed, and it adds concepts to learn. |
| Laravel (PHP) | A conventional, batteries-included framework (migrations, validation, auth, tests). | Plain PHP: we'd have to rebuild routing, ORM and auth. Go: unfamiliar. |
| REST | Simple to explain, debug with curl, and cache. | GraphQL: extra schema/tooling for no gain at this size. |
| PostgreSQL on Neon | Free tier, real Postgres, and `pg_trgm` is available. | MySQL: no trigram search. SQLite: no `SKIP LOCKED`, and lost on redeploy. |
| Backend as Docker on Render | Render has no native PHP runtime. Docker gives the same image locally and in prod. | Railway/Fly: no longer reliably free. Shared PHP hosting: no Docker, no CLI. |
| `php artisan serve` with `PHP_CLI_SERVER_WORKERS` in the container | One process that's easy to explain. Enough for demo traffic. | nginx + php-fpm image: more moving parts for no visible benefit here. |
| Frontend on Vercel | Free, builds Vite out of the box, git-push deploys. | Serving the frontend from Laravel: couples deploys, and Render cold starts would hit page loads too. |
| One repo (`frontend`, `backend`, `docs`, `ai-logs`) | One link for reviewers, and history shows how the whole thing evolved. | Separate repos: more overhead, harder to review. |
| PHP/Composer run only inside Docker | No local PHP install. Dev uses the same image as prod. | Installing PHP on the host: version drift from prod. |

## Data model

| Decision | Why | Rejected |
|---|---|---|
| `products` → `offers` (per seller) → `product_keys` | Mirrors a marketplace: one game, many sellers, each with its own key stock. | Stock counter on the offer: can't prove which exact key was sold, and counters race. |
| Stock = count of available keys | One source of truth, so it can't drift. | Stored `stock` column: has to be kept in sync on every change. |
| Money as integer cents (EUR only) | No float rounding errors. One currency keeps scope small. | Decimal/float: rounding risk. Multi-currency: out of scope. |
| `sellers` table stays separate from `users`, linked by a nullable unique `sellers.user_id`; `users.role` is `buyer` or `seller` | Seeded sellers have no account and keep working unchanged; a seller account owns exactly one store. | Merging sellers into users: every seeded seller would need a fake login. A roles/permissions package: two roles don't need one. |
| `order_items` row per key | The order shows exactly which keys it got. Trivial to render. | Item row with qty + separate key link table: one more join for no benefit. |
| CHECK constraints on `orders.status` and `product_keys.status` | The database rejects an invalid state even if application code has a bug. | Trusting application code only: one typo could create an unknown state. |
| `order_items.product_key_id` is not unique; `product_keys.order_id` is the authoritative holder | An expired order's key can be re-reserved by another order, so the old receipt row must be allowed to point at it. | Unique key on order_items: would break re-reservation of expired keys. |
| Seed data is deterministic (`mt_srand(2027)`) with fake `XXXXX-XXXXX-XXXXX` key codes | Same catalogue every run, so tests and demos are repeatable. Fake keys can't be mistaken for real ones. | Random unseeded data: results differ per run. |
| Homepage = `home_blocks` table (position, type, title, is_active). `GET /home/layout` lists the active blocks in order; `GET /home/blocks/{id}` returns one block's content, built by the plain class for its `type` in `app/HomeBlocks` (banner, bestsellers, deals, new_releases). The frontend fetches the layout, then every block fetches its own content and maps type to a component | Matches the brief's "each block has its own service": every block has its own endpoint and class. Blocks load and fail independently, so a slow or broken block shows a small error in its own spot and the rest of the page works. Reordering or disabling a block is a table edit. | One `/home` endpoint returning every block (tried first): one failing query takes the whole homepage down, and the blocks can't load separately. A `source` URL column per block: duplicated `type`, so it was dropped. |
| The blocks' "See all" links go to the store with a matching sort, so the store got two sorts: `bestselling` (most sold keys) and `discount` (biggest relative discount) | The row and the page it links to then show the same order. Both reuse the scopes the blocks use. | Linking to `/store` unsorted: the "See all" page wouldn't match the row. |
| Bestsellers from sold keys, deals from `msrp_cents` vs cheapest offer | Derived from real data, so they change as orders happen. | Manually flagged products: static, less convincing. |

## Catalog

| Decision | Why | Rejected |
|---|---|---|
| A product's price = cheapest offer that has a free key; products with no in-stock offer are hidden from the store | Price filter, sort and card price all use the same number, and a buyer never sees a price they can't buy at. | Cheapest offer regardless of stock: shows prices nobody can get. Showing sold-out products: clutter for little gain. |
| Price filter and sort run on that cheapest in-stock price, via a grouped subquery joined to `products` | One SQL query does filter + sort + pagination in the database. | Computing prices in PHP after loading: breaks pagination. |
| Multi-select filters as comma-separated values (`platform=Steam,Xbox`); prices in cents in the URL | Simple to parse and validate, and the URL matches the API exactly. | `platform[]=` arrays: noisier URLs. Euros in the URL: needs conversion on both sides. |
| Store filter state lives in the URL query string | Shareable links, Back button works, no extra state code. | React state/context: lost on reload. |
| Product page hides sold-out offers | A buyer can only act on offers with stock. | Showing them greyed out: extra UI for no purchase path. |
| No genre filter | Brief names platform, region and price. Genre is first to drop in the trim order. | Genre sidebar group: more UI, no brief requirement. |
| Placeholder covers (gradient from the title) | No real cover art is bundled or licensed. | Hotlinking images from other sites: unreliable and copyright-unclear. |

## Search (deep)

| Decision | Why | Rejected |
|---|---|---|
| `pg_trgm` word similarity (`q <% title`) OR `ILIKE '%q%'`, ranked by `word_similarity(q, title)` | Word similarity compares the query with the best-matching stretch of the title, so typos ("witchr") and words anywhere in a long title ("witcher", "zelda tears") match. ILIKE covers short prefixes ("elde") that have too few trigrams to score well. Runs in the existing DB. | Plain `similarity()`: compares against the whole title, so a short query against a long title always scores low. Postgres full-text search: no typo tolerance. Meilisearch/Algolia: an extra service to host and sync. |
| Word-similarity threshold **0.55** | Measured on the seeded catalogue with 28 typo/partial queries and 5 that should match nothing. 0.50 found 28/28 but added 33 unrelated rows ("banana" → Bannerlord, "stardew" → Star Wars, "skyrm" → Skylines). 0.55 found 27/28 and the unrelated rows dropped to 17, all of them legitimate substring hits like "the". 0.60 (pg_trgm's default) found 26/28 with the same 17 unrelated rows as 0.55, so it removes no noise and also lost "witcher steam" (0.57). The one miss at 0.55 is "sekro" → Sekiro (0.50): two letters wrong in a six-letter word, rare enough to accept. | 0.60 default: misses multi-word queries that include a platform. 0.50 or lower: wrong games show up for clean queries. |
| Threshold set with `set_config(..., true)` inside a transaction, per search | The `<%` operator reads `pg_trgm.word_similarity_threshold`; transaction-local means it can't leak or get lost behind Neon's connection pooler. | `SET` on the session: unreliable with a transaction-mode pooler. `word_similarity(q, title) >= 0.55` in WHERE: correct but can't use the GIN index. |
| Default sort with `q` = relevance; equal relevance → cheaper first; explicit `sort=` still wins | Best match first is what a searcher expects; for the same game on two platforms, the cheaper one is more useful. | Always "newest": a typo match could outrank the exact title. |
| GIN `gin_trgm_ops` index on `title` | Both `<%` and `ILIKE '%…%'` can use it instead of scanning every row. | No index: fine for 150 rows, wrong habit. |
| `GET /search/suggest`: 2+ characters, max 8, same matching and `ProductResource` as `/products` | One letter matches almost everything. Reusing the resource means the dropdown and store agree on title and cheapest price. | A slimmer custom payload: saves a few bytes on 8 rows, costs a second response shape. |
| Header search box: 200 ms debounce, each keystroke clears the pending timer and aborts the in-flight request; ARIA combobox with arrow keys (wrapping), Enter, Escape, "See all results" option | Typing "witchr" quickly sends one request (verified in a headless browser), and an old slow response can never replace a newer one. | Request on every keystroke: wasteful. Ignoring stale responses without aborting: still wastes requests. |
| Search results page = store with `?q=` | Filters and sort work on search results for free. | Separate search page: duplicated UI. |

## Checkout (deep)

| Decision | Why | Rejected |
|---|---|---|
| Popups (add to cart, confirm reveal) share one `Modal` component on the native `<dialog>` element, with Escape and click-outside to close | The browser gives the backdrop, focus trapping and Escape for free, so there's no extra library or hand-rolled focus code. | A modal library: another dependency for two popups. A hand-built `div` overlay: has to reimplement focus trapping and keyboard handling. |
| Reserve keys with `SELECT … FOR UPDATE SKIP LOCKED` in one transaction | Two buyers can never hold the same key, and concurrent buyers take *different* keys instead of queueing on the same row. Verified both ways: without any lock, 2 buyers both "won" the one key and 20 buyers all "won" 5 keys; with plain `FOR UPDATE` results were still correct but a second checkout waited on the first one's row lock. | Read then update without a lock: sells a key twice (shown by the race test). Plain `FOR UPDATE`: correct but buyers wait in line. Table lock: blocks every checkout. A `stock` counter: still racy and can't say which key was sold. |
| The whole reservation is one transaction; any shortfall throws and rolls everything back | An order is all-or-nothing: if the second item is short, the first item's keys are not kept either (tested). | Reserving item by item with manual cleanup: easy to leak keys on an error path. |
| Lock keys in offer-id order | Every transaction takes locks in the same order, the standard way to avoid deadlocks. SKIP LOCKED already avoids waiting on keys; this keeps it safe if that ever changes. | Cart order: two buyers with the same items in different order could deadlock under plain `FOR UPDATE`. |
| Explicit order states `pending → paid / failed / expired`, enforced by a CHECK constraint | Every order is in a known state; `pay()` only acts on `pending`, so paying twice or paying a failed order is a 409. | Boolean `is_paid`: can't tell failed from abandoned. |
| Reservations last 15 min and expire lazily: an expired reservation counts as free stock, and expired orders are marked when read or paid | Render free has no cron or workers, and correctness doesn't depend on a cleanup job running on time. | Scheduled cleanup job: needs a worker. No expiry: abandoned checkouts lock stock forever. |
| `pay()` locks the order row, then re-checks expiry and that the order still holds every key | Two pay clicks run one after the other. A late payment can't sell a key that expired and went to someone else (tested). | Trusting the order status alone: could sell a key twice. |
| Failed payment puts the keys back on sale; only keys whose `order_id` is still this order are released | Fail = stock returns at once. A key already re-reserved by another buyer stays theirs. | Releasing by `order_items`: would steal back keys that now belong to someone else. |
| Price is copied from the offer at reservation; prices sent by the client are ignored | The server decides what things cost. `order_items.price_cents` is the receipt even if the offer price changes later. | Trusting cart prices from localStorage: editable by the buyer. |
| Key codes only in `GET /orders/{id}` of a paid order owned by the caller; `ProductKey` hides `code` from JSON by default | A code can't leak through any other endpoint by accident. | Including codes in every order response and hiding them in the UI: anyone with dev tools sees them. |
| Someone else's order answers 404 (not 403) | Doesn't confirm that an order id exists. | 403: reveals valid ids. |
| 409 responses (`InsufficientStockException`, `OrderNotPayableException`) are not written to the error log | They are expected business outcomes. Logging them would bury real errors. | Default reporting: a full stack trace for every sold-out click. |
| Simulated payment (`outcome: success / fail`) on a separate payment page with a countdown | The brief allows it, and both outcomes can be demoed on purpose. | Stripe test mode: setup time spent outside the two deep areas. |
| Race test: fork real OS processes (`pcntl`), each with its own DB connection, all calling `Checkout::reserve()` at the same instant | Proves the behaviour under real parallelism (2 buyers / 1 key, 20 buyers / 5 keys), and fails if the lock is removed. A second test holds a lock from another connection and checks checkout skips it in under a second. | Two requests one after the other: never overlap, so they'd pass without any lock. SQLite tests: no `SKIP LOCKED`, prove nothing. |
| Race tests commit real data (`DatabaseTruncation`) and empty the tables afterwards | Separate processes can only see committed rows. | `RefreshDatabase`: the data lives in an uncommitted transaction no other connection can see. |
| Keys are hidden after payment until the buyer reveals them: `order_items.revealed_at`, set by `POST /orders/{order}/items/{item}/reveal` (owner only, paid orders only, repeating it is harmless) | Revealed keys aren't refundable, so the reveal is recorded server side. The order endpoint returns the code only when `revealed_at` is set, so hiding it in the frontend alone could be bypassed by reading the API response. The UI opens a modal (native `<dialog>`) showing platform, region and the warning, and the buyer must tick a checkbox before "Confirm and reveal" works. | Hiding the code in the frontend only: anyone can read it from the network tab. A `revealed` flag on `product_keys`: a key's history belongs to the order line, because a key can be re-reserved after an expired order. |
| After the reveal the key is shown masked (`•••••-•••••-Y96HW`) with Show/Hide and Copy; Copy works while masked. The orders list never includes codes, only the order page does | Stops a key being read off the screen by someone nearby. Masking is frontend only on purpose: the browser already holds the code once revealed, and the server-side reveal is the part that matters for refunds. | Re-fetching the code on every Show: extra requests with no security gain. Keys in the orders list: more places a code can leak. |
| Automatic activation on Steam and other platforms is out of scope | Real platforms need partner API access, so the buyer redeems the key manually. | Faking an activation call: it would pretend to do something that doesn't exist. |
| Cart in `localStorage`, one line per offer (seller); server sees it only at order creation | Cart needs no auth and no table; each seller has its own price and stock. Reservation only happens at checkout. | Server-side cart: more endpoints, and anonymous carts would need merging after login. One line per product: can't say which seller's price you're buying at. |
| On a 409 the checkout page shrinks the cart line to what is left and explains why | The buyer sees what happened and can retry right away. | A generic "checkout failed": the buyer doesn't know what to change. |
| Cart is cleared only after a successful payment | After a failed or expired payment the buyer can retry without re-adding everything. | Clearing at order creation: a failed payment would empty the cart. |

### Checkout: the reservation transaction, step by step

`app/Services/Checkout.php::reserve()`. Postgres runs at its default isolation level, READ COMMITTED.

1. **Sort the items by offer id.** Every checkout touches offers in the same order.
2. **`BEGIN`** (`DB::transaction`). Everything until COMMIT is all-or-nothing.
3. **Load the offers** to get their current prices. The client's prices are never used.
4. **Insert the order** as `pending`, with `expires_at = now + 15 min`. It's inserted first because the keys need its id. It isn't visible to anyone else until COMMIT.
5. **For each item, pick and lock free keys:**
   ```sql
   SELECT id FROM product_keys
   WHERE offer_id = :offer
     AND (status = 'available' OR (status = 'reserved' AND reserved_until < :now))
   ORDER BY id
   LIMIT :qty
   FOR UPDATE SKIP LOCKED
   ```
   - The `WHERE` clause is the single definition of "free" (`ProductKey::free()`). A key whose reservation has expired counts as free. That is the lazy expiry.
   - `FOR UPDATE` row-locks the keys it returns until this transaction ends. Another transaction can't change or lock them meanwhile.
   - `SKIP LOCKED` means that if another checkout already holds the lock on a key, this one skips it and takes the next free key, without waiting.
6. **Got fewer keys than asked?** Throw `InsufficientStockException`. The transaction rolls back: the order row disappears, the locks are released, and nothing changed. The API answers 409 with how many were available.
7. **Mark the locked keys** `reserved`, with `order_id = this order` and `reserved_until = expires_at`. No re-check is needed, because we hold their locks.
8. **Insert one `order_items` row per key** with the offer's price, and set the order total.
9. **`COMMIT`.** The keys are now visibly reserved for everyone and the row locks are released. Any other checkout now sees them as not free.

**Two buyers, one key left, clicking at the same moment.** Both transactions run the SELECT. Whichever gets there first locks the key. The other skips it (SKIP LOCKED), finds no other free key, throws and rolls back, and gets a 409. There's never a moment when both could hold the key. If the first buyer's transaction fails and rolls back, the key was never changed and is free for the next checkout.

**Paying** (`pay()`) is a second, separate transaction:
1. Lock the order row (`FOR UPDATE`), so two pay clicks run one at a time.
2. If the order isn't `pending`, return 409.
3. If it has expired, mark it `expired`, release its keys, commit, and return 409.
4. Lock the keys it still holds, and check that it holds all of them.
5. On success, set keys `sold` and the order `paid`. On failure, set keys back to `available` and the order `failed`.

## Auth

| Decision | Why | Rejected |
|---|---|---|
| Sanctum bearer tokens | Frontend and API are on different domains, and tokens avoid cross-site cookie/CSRF issues. | Sanctum cookie/session SPA auth: needs a shared top-level domain. JWT package: non-standard for Laravel. |
| Token stored in `localStorage` (accepted XSS trade-off) | Any script injected into the page could read the token. Accepted because a cross-site httpOnly cookie (Vercel ↔ Render are different sites) needs `SameSite=None` + CSRF handling and is increasingly blocked as a third-party cookie. Mitigations: React escapes all output, no `dangerouslySetInnerHTML`, no third-party scripts, tokens expire after 7 days, logout deletes the token server-side. | httpOnly cookie via Sanctum SPA mode: safe from XSS but needs API and frontend on the same top-level domain (e.g. a custom domain for both), which the free tiers don't give us. |
| Wrong login returns 422 on the `email` field with one generic message (same for unknown email and wrong password) | Laravel's convention, so the form shows it under the field. A generic message doesn't reveal which emails have accounts. | 401: fine too, but needs separate handling to show field errors. Separate messages per case: leaks who is registered. |
| Register/login limited to 10 requests per minute per IP, with `trustProxies('*')` | Slows password guessing. Behind Render's proxy the visitor's IP is only visible through X-Forwarded-For; without trusting it everyone would share one limit. | No limit: free brute-forcing. Trusting proxies without a limit on who: acceptable here because the app is only reachable through Render's proxy. |
| Frontend guard = a route wrapper (`RequireAuth`) that redirects to `/login` with the wanted URL in router state | One place protects every guarded route, and login can send people back. | Checking in each page: easy to forget one. Query param `?next=`: can be abused as an open redirect. |
| Any 401 on a signed-in request clears the token and signs out | An expired or revoked token (7-day expiry) never leaves the UI in a half-signed-in state. | Waiting for the user to notice: confusing errors. |
| Register/login/logout only | The brief needs sign-in to gate checkout and orders, nothing more. | Password reset / email verification: needs mail setup, not in brief. |

## Frontend and styling

| Decision | Why | Rejected |
|---|---|---|
| One `Button` component (primary yellow, secondary purple) with one height, padding and radius, used for every action: popups, add to cart, apply, checkout, pay, pagination, header. Primary is on the right in popups. Text links (Remove, Sign out, See all) stay links | Buttons had drifted apart because each page styled its own. One component can't drift, and `className` is only for placement. | Per-page button classes (what we had): different sizes in one popup. A size prop: invites the same unevenness back. |
| GETs are retried for up to 90 s on a network error or a 502/503/504, and a "waking up the server" message shows while that happens. POSTs are not retried | Render's free tier needs up to a minute to wake, and its proxy answers meanwhile without CORS headers, so the browser reports a network error. A retried GET is harmless; a retried POST could create an order twice. | Giving up on the first error (what we had). Retrying everything: double orders. |
| CORS allows the configured `FRONTEND_URL` (trailing slash and spaces stripped) plus this project's other Vercel URLs by pattern, and preflights are cached for a day | Vercel serves each deployment from its own URL; opening one of those got CORS errors on every call. The API uses bearer tokens, no cookies, so extra origins expose nothing new. Pattern is `FRONTEND_URL_PATTERN`. | `*`: allows any site. Listing each preview URL by hand: they change on every deploy. |
| The store sidebar shows an error when `/api/filters` fails, instead of hiding platform and region | A silently missing filter looks like a store with no filters. | Hiding it (what we had). |
| Plain `fetch` wrapper + React Router, no state library | Few screens. Easy to explain line by line. | TanStack Query / Redux: more concepts than the app needs. |
| CSS variables theme + CSS Modules | Eneba look is centralised in one file. Scoped styles with no build setup. | Tailwind / component library: harder to match a specific design. |
| Eneba styling on every screen: simple but on brand | The brief requires it on every screen of the purchase flow, so it is not a cut candidate. | Polishing a few screens and leaving the rest default: breaks the brief. |
| Colours and font taken from Eneba's public CSS (`#4618ac` bg, `#fad318` yellow, Metropolis); font self-hosted via `@fontsource/metropolis` | Matches the brief's "colors, typography" with real values. Self-hosting means no hotlinking Eneba's files and no third-party requests at runtime. Colours and font were read from eneba.com's public CSS; Eneba's logo and name were not copied. | Guessing a similar palette: less faithful. Hotlinking Eneba's font files: depends on their server and their asset terms. |
| Eneba-like look, own wordmark ("KeyBazaar"), "demo, not affiliated" notice | The app is public with a sign-in form, so it mustn't pass for the real site. | Copying Eneba logo/assets: brand and impersonation risk. |

## Sellers and reviews

Seller accounts, the seller dashboard and seller reviews are an extension beyond the assignment brief (added on request, after the brief's parts were done). Nothing in the brief depends on them: the buyer flow works the same with only seeded sellers.

| Decision | Why | Rejected |
|---|---|---|
| Sellers can only offer existing products, with one offer per product (the existing `unique(product_id, seller_id)`) | Product data stays consistent for search and the homepage; no moderation needed. | Sellers creating products: needs moderation, out of scope. |
| Seller-created offers are ordinary `offers` rows and go through the unchanged `Checkout::reserve()` | The race-tested reservation code covers them with no new path to get wrong. `SellerCheckoutTest` buys one end to end. | A separate seller checkout path. |
| A seller can't buy their own offer: checked in `CreateOrderRequest` (422 on `items.N.offer_id`) before `reserve()` runs | Buying your own keys fakes sales and would let you review yourself. Keeping it in validation leaves `Checkout.php` untouched. The product page shows "Your offer" instead of the button. | A check inside `Checkout.php`: touches the race-tested code. |
| Buyers get 403 on seller routes; another seller's offer is 404 | 403 tells a signed-in buyer what's wrong; 404 for foreign offers doesn't confirm they exist (same as orders). The offer is looked up among my own offers at route-binding time, before validation, so a bad body can't turn the 404 into a 422. | 403 for foreign offers: confirms the id exists. Checking ownership in the controller: validation runs first and leaks existence. |
| Key upload: one `INSERT ... ON CONFLICT (code) DO NOTHING RETURNING code`, partial success with a list of rejected lines (`duplicate` / `invalid`), max 500 per paste | The unique index is the single judge, also for two uploads racing; one round trip tells exactly which codes went in. Partial success: one duplicate in 100 keys shouldn't throw the other 99 away. The message doesn't say whose key a duplicate is. | Check-then-insert: racy. All-or-nothing: one typo blocks the paste. Saying which seller owns the code: leaks other sellers' stock. |
| Price edits affect only future checkouts | `order_items.price_cents` is copied at reservation, so a pending order pays what the buyer saw. `SellerCheckoutTest` edits the price mid-payment to prove it. | Reading the live offer price at payment: the seller could change the price under a buyer. |
| Revenue = `order_items.price_cents` of paid orders; sold = keys with status `sold` | Both come from data checkout already writes; pending reservations are not sales yet. | A stored counter: drifts. |
| One review per order item (unique `order_item_id`), only for paid orders, not for your own offer | Ties every review to a real purchase. The unique index also stops a double submit. | One review per seller per buyer: a repeat buyer couldn't rate a later purchase. Reviews without a purchase: easy to fake. |
| Rating = average of real reviews; the seeded rating only while a seller has none; null ("New seller") for a new store | Computed on read (`withAvg`), so it can't drift; the seeded value keeps the demo meaningful. | Storing the average: must be updated on every review. Mixing seeded and real ratings: real buyers' opinion gets diluted by made-up numbers. |
| The public seller page (`/sellers/:id`, linked from the product page's offers table and the order page) shows a header (rating with a word like "Excellent", selling since, keys sold, offers in stock), a grid of the seller's in-stock offers with their own prices, and the latest reviews. The seller dashboard shows the same reviews (`ReviewResource` / `ReviewList`) | Buyers see who they buy from before and after buying; sellers see exactly what buyers see. Modelled on Eneba's vendor page: header with a few key figures, then the seller's offers. Eneba shows the rating as a 0-10 score with a word ("9.63 Excellent rating"); we keep 1-5 stars because reviews are 1-5 stars, and add the word (cut-offs are ours: 4.5 Excellent, 4 Very good, 3 Good, else Fair). | A "positive feedback %": Eneba doesn't show one, so there's nothing to match. Verified badge, invoices, tickets ratio and dispute time: we have no data for them. Cashback: not in scope. |
| The public seller page shows the buyer's first name only | Buyers didn't agree to publish their full name. | Full name; anonymous (less trustworthy). |

Out of scope on purpose: payouts, moderation, editing products, seller verification, editing or deleting reviews.

## Cut on purpose

No admin UI. No password reset. No multi-currency. No wishlist. No facet counts on filters. Tests cover the API (checkout incl. concurrency, search, auth, homepage, sellers, reviews); there are no frontend unit tests.

## If time runs short, trim in this order

1. **Seller side:** the dashboard stays minimal (no charts, no key list, no offer deletion).
2. **Homepage:** drop new releases first, then keep banner, bestsellers and deals, each from its own class. No more block types.
3. **Filters:** platform, region and price + sort. Drop genre first.
4. **Styling:** stays on brand on every screen (one theme file). Trim only the polish, such as hover states, animations and fine responsive tweaks.
5. **Auth:** register/login/logout only.
6. **Tests:** checkout concurrency + one search test.

**Never cut:** search depth, the atomic reservation, the cart, the deploy.
