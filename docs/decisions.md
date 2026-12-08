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
| `sellers` table, separate from `users` | Sellers are seeded data, and no seller UI is in scope. | Sellers as users with roles: needs a seller UI to be meaningful. |
| `order_items` row per key | The order shows exactly which keys it got. Trivial to render. | Item row with qty + separate key link table: one more join for no benefit. |
| CHECK constraints on `orders.status` and `product_keys.status` | The database rejects an invalid state even if application code has a bug. | Trusting application code only: one typo could create an unknown state. |
| `order_items.product_key_id` is not unique; `product_keys.order_id` is the authoritative holder | An expired order's key can be re-reserved by another order, so the old receipt row must be allowed to point at it. | Unique key on order_items: would break re-reservation of expired keys. |
| Seed data is deterministic (`mt_srand(2027)`) with fake `XXXXX-XXXXX-XXXXX` key codes | Same catalogue every run, so tests and demos are repeatable. Fake keys can't be mistaken for real ones. | Random unseeded data: results differ per run. |
| Homepage = `home_blocks` table (type, title, source) + per-block endpoints | Meets "each block from its own source, nothing hardcoded". Reordering is a data change. | One `/home` endpoint returning everything: violates the brief. Hardcoded blocks in React: same. |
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
| `pg_trgm` word similarity (`q <% title`) + `ILIKE` substring, ranked by `word_similarity` | Handles typos ("witchr") and partial names ("witcher" in a long title). Runs in the existing DB. | Postgres full-text search: no typo tolerance. Meilisearch/Algolia: an extra service to host and keep in sync. |
| GIN `gin_trgm_ops` index on `title` | Keeps trigram queries indexed instead of scanning every row. | No index: fine for 100 rows, wrong habit. |
| Autocomplete endpoint separate from catalog search | Small payload (title, image, min price), capped at 8, fast. | Reusing `/products`: heavier response than a dropdown needs. |
| Frontend: 200 ms debounce + `AbortController` + keyboard navigation | Fewer requests, and out-of-order responses can't show stale results. | Request on every keystroke: wasteful and flickers. |
| Search results page = catalog with `?q=` | Filters and sort work on search results for free. | Separate search page: duplicated UI. |

## Checkout (deep)

| Decision | Why | Rejected |
|---|---|---|
| Reserve keys with `SELECT … FOR UPDATE SKIP LOCKED` in one transaction | Two buyers can never get the same key. Concurrent buyers skip each other's locked rows instead of waiting. | Optimistic "check stock then update": races. Table lock: blocks everyone. |
| Explicit order states `pending → paid / failed / expired` | Every order is in a known state, and transitions are checked. | Boolean `is_paid`: can't tell failed from abandoned. |
| Reservations expire after 15 min, freed lazily (expired reservation counts as available) | Render free has no cron/workers. Correct without a background job. | Scheduled cleanup job: needs a worker. No expiry: abandoned carts lock stock forever. |
| Payment re-checks key ownership under lock before marking `sold` | Handles "reservation expired and someone else took the key" safely. | Trusting the order status alone: could sell a key twice. |
| Simulated payment (`outcome: success / fail`) | The brief allows it. Lets us demo the failure path deterministically. | Stripe test mode: setup time spent outside the two deep areas. |
| Concurrency test on real Postgres with two connections | Actually proves the lock behaviour. | SQLite in-memory tests: can't run `SKIP LOCKED`, so they'd prove nothing. |
| Cart in `localStorage`; server sees it only at order creation | Cart needs no auth and no table. Reservation only happens at checkout. | Server-side cart: more endpoints, and anonymous carts would need merging after login. |

## Auth

| Decision | Why | Rejected |
|---|---|---|
| Sanctum bearer tokens | Frontend and API are on different domains, and tokens avoid cross-site cookie/CSRF issues. | Sanctum cookie/session SPA auth: needs a shared top-level domain. JWT package: non-standard for Laravel. |
| Token stored in `localStorage` (accepted XSS trade-off) | Any script injected into the page could read the token. Accepted because a cross-site httpOnly cookie (Vercel ↔ Render are different sites) needs `SameSite=None` + CSRF handling and is increasingly blocked as a third-party cookie. Mitigations: React escapes all output, no `dangerouslySetInnerHTML`, no third-party scripts, tokens expire after 7 days, logout deletes the token server-side. | httpOnly cookie via Sanctum SPA mode: safe from XSS but needs API and frontend on the same top-level domain (e.g. a custom domain for both), which the free tiers don't give us. |
| Register/login/logout only | The brief needs sign-in to gate checkout and orders, nothing more. | Password reset / email verification: needs mail setup, not in brief. |

## Frontend and styling

| Decision | Why | Rejected |
|---|---|---|
| Plain `fetch` wrapper + React Router, no state library | Few screens. Easy to explain line by line. | TanStack Query / Redux: more concepts than the app needs. |
| CSS variables theme + CSS Modules | Eneba look is centralised in one file. Scoped styles with no build setup. | Tailwind / component library: harder to match a specific design. |
| Eneba styling on every screen: simple but on brand | The brief requires it on every screen of the purchase flow, so it is not a cut candidate. | Polishing a few screens and leaving the rest default: breaks the brief. |
| Colours and font taken from Eneba's public CSS (`#4618ac` bg, `#fad318` yellow, Metropolis); font self-hosted via `@fontsource/metropolis` | Matches the brief's "colors, typography" with real values. Self-hosting means no hotlinking Eneba's files and no third-party requests at runtime. Colours and font were read from eneba.com's public CSS; Eneba's logo and name were not copied. | Guessing a similar palette: less faithful. Hotlinking Eneba's font files: depends on their server and their asset terms. |
| Eneba-like look, own wordmark ("KeyBazaar"), "demo, not affiliated" notice | The app is public with a sign-in form, so it mustn't pass for the real site. | Copying Eneba logo/assets: brand and impersonation risk. |

## Cut on purpose

No seller/admin UI (data is seeded). No password reset. No multi-currency. No reviews or wishlist. No facet counts on filters. Tests cover only checkout concurrency and search.

## If time runs short, trim in this order

1. **Seller/admin side:** stays seeded-only.
2. **Homepage:** keep 3 blocks (banner, bestsellers, deals), each from its own source. No more block types.
3. **Filters:** platform, region and price + sort. Drop genre first.
4. **Styling:** stays on brand on every screen (one theme file). Trim only the polish, such as hover states, animations and fine responsive tweaks.
5. **Auth:** register/login/logout only.
6. **Tests:** checkout concurrency + one search test.

**Never cut:** search depth, the atomic reservation, the cart, the deploy.
