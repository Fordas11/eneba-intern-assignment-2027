# KeyBazaar

KeyBazaar is a game-key marketplace demo, built in the style of Eneba for the Eneba intern assignment. Buyers search and filter a catalogue, compare offers from several sellers, check out, pay (simulated) and receive a key. It is a demo project, not affiliated with Eneba: the name and logo are my own, and no real payments are made and all keys are fake.

## Live

- **Frontend:** https://eneba-intern-assignment-2027.vercel.app
- **API:** https://eneba-api-z4wd.onrender.com (`/api/health` for a status check)

The API runs on Render's free tier, which sleeps when idle. **The first load after a quiet period can take about 50 seconds.** The site shows a "waking up the server" message and retries on its own, so just wait for it.

**Demo account:** there isn't one, just register. The register form lets you sign up as a buyer or as a seller. You need to be signed in to check out and to see your orders.

## What the brief asked for, and how it's done

| Brief part | How it's done |
|---|---|
| Store with platform, region and price filters, sort and search | `/store`. Filters and sort live in the URL, so links and the Back button work. Price range in euros. Sorts: best match, newest, price, best selling, biggest discount. 24 products per page. |
| Homepage built from blocks, each with its own backend source | `home_blocks` table, `GET /api/home/layout` lists the blocks, `GET /api/home/blocks/{id}` serves each one from its own PHP class (banner, best sellers, deals, new releases). Nothing on the page is hardcoded. |
| Search from anywhere, tolerant of typos and partial names | Search box in every page header with autocomplete, debounced, cancels stale requests, keyboard navigable. Postgres `pg_trgm`. See below. |
| Product page with offers from several sellers | `/product/:slug`: offers table sorted by price with seller, rating, stock and a per-offer "Add to cart". The seller name links to the seller's page. |
| Checkout: cart, pay (simulated), receive the key | Cart in `localStorage`, then checkout, a payment page with "simulate success / failure", then the order page. Keys are reserved for 15 minutes. |
| Register and sign in; checkout and order history for signed-in users only | Laravel Sanctum bearer tokens. The API answers 401 without a token, and the frontend sends signed-out visitors to the login page and back. |
| Eneba styling on every screen | Colours and font read from eneba.com's public CSS, all in one file (`frontend/src/theme.css`). Own wordmark, no Eneba logo or name. |

## Where I went deep

**Search.** `pg_trgm` with a GIN trigram index on product titles. A title matches if it contains the query, or if the query is word-similar to part of the title (`witchr` finds *The Witcher*, `elden` finds *Elden Ring*). Results are ranked by similarity. I measured the similarity threshold against the seeded catalogue with 28 typo and partial queries plus 5 that should match nothing:

| Threshold | Typo/partial queries found | Unrelated rows returned |
|---|---|---|
| 0.50 | 28 / 28 | 33 |
| **0.55 (chosen)** | 27 / 28 | 17, all legitimate substring hits |
| 0.60 (pg_trgm default) | 26 / 28 (also loses “witcher steam”) | 17, same as 0.55 |

0.55 loses one query (`sekro` for *Sekiro*) but stops "banana" from matching *Bannerlord*, which 0.50 let through. 0.60 has the same 17 unrelated rows as 0.55, so it gains nothing and loses a second query (`witcher steam`). The threshold is set per transaction with `set_config(..., true)`, so it is safe behind Neon's connection pooler. Details in [docs/decisions.md](docs/decisions.md).

**Checkout.** A key can never be sold twice.
- Keys are reserved inside one database transaction with `SELECT ... FOR UPDATE SKIP LOCKED`: two buyers racing for the same key take different keys instead of queueing, and if there aren't enough keys the whole order rolls back with a 409.
- Reservations last 15 minutes and expire lazily (a reserved key whose time ran out counts as available again), so there is no cron job.
- Paying re-locks the order's keys and only succeeds if the order still holds every key and hasn't expired. Order states are explicit: `pending`, `paid`, `failed`, `expired`.
- A price edit by a seller never changes an order already placed: the price is copied into the order at checkout.
- **Race tests** fork real parallel PHP processes, each with its own database connection (2 buyers for 1 key, 20 buyers for 5 keys). I checked that they fail when the lock line is removed (both buyers "win" the single key), so they test the lock rather than passing by accident.
- The reservation transaction is explained step by step in [docs/decisions.md](docs/decisions.md).

**Key reveal.** Keys are not shown after payment. The buyer first sees the platform and region with a warning that a revealed key can't be refunded, ticks a confirmation and clicks reveal. The reveal is recorded on the server (`order_items.revealed_at`), and the API only returns the code after it, so it can't be bypassed by reading the network tab. After the reveal the key is masked (`•••••-•••••-Y96HW`) with Show/Hide and Copy.

## Beyond the brief

These were added on top of the assignment and nothing in the brief depends on them:
- **Seller accounts:** register as a seller with a store name.
- **Seller dashboard:** my offers with stock, sales and revenue, create an offer for an existing product, set the price, paste keys one per line (duplicates are rejected and listed), and see my reviews. Sellers can't create products, can't see or change other sellers' offers and can't buy their own offers.
- **Seller reviews:** a buyer can review the seller once per paid order item (1-5 stars and an optional comment) from the order page.
- **Public seller page** (`/sellers/:id`): rating, keys sold, member since, a grid of the seller's in-stock offers and their reviews.
- **Add-to-cart popup** with a cart total and "go to checkout".

**Ratings:** the seeded sellers come with a seeded rating that stands in for their existing reputation. A registered seller has no rating ("New seller") and gets one only from real buyer reviews. Once a seeded seller receives a review, the rating becomes the average of real reviews.

## Architecture

```
Browser
  │  React + TypeScript (Vite)                    hosted on Vercel
  ▼
Laravel 13 REST API (PHP 8.4, Docker)             hosted on Render (free tier)
  │  /api/...   Sanctum bearer tokens
  ▼
PostgreSQL + pg_trgm                              hosted on Neon
```

The homepage is a layout plus independent blocks:

```
GET /api/home/layout          -> [{id, type, title}, ...] active blocks in order
GET /api/home/blocks/{id}     -> that block's content, built by its own class (app/HomeBlocks)
```

The frontend asks for the layout and then every block fetches its own content, with its own loading and error state. A block that fails shows a small error in its place and the rest of the page keeps working.

Backend code follows plain Laravel conventions: thin controllers, Form Requests for validation, API Resources for JSON, and plain service classes for the two parts that touch several tables (`Checkout`, `ProductSearch`). Money is stored as integer cents.

## Run it locally

Needs Docker or Podman and Node 20+. PHP and Composer are not needed on your machine. (With Podman, replace `docker compose` with `podman compose`.)

```bash
# backend and a local Postgres
docker compose up --build                                   # API on http://localhost:8000
docker compose exec api php artisan migrate:fresh --seed    # ~150 products, ~500 offers, ~15k fake keys

# frontend
cd frontend
cp .env.example .env        # VITE_API_URL=http://localhost:8000
npm install
npm run dev                 # http://localhost:5173
```

Seeding also creates a local-only buyer `demo@example.com` / `password`. On the live site there is no demo account.

## Run the tests

```bash
docker compose exec api php artisan test     # backend, includes the race tests
cd frontend && npm run lint && npm run build
```

The backend tests run against the local Postgres (an `eneba_test` database, created by `docker compose`). They cover search, catalogue, auth, homepage, checkout, the race tests, the key reveal, CORS, sellers and reviews. The race tests need the `pcntl` extension (already in the Docker image) and commit real data, so they empty the test tables when they finish. There are no frontend unit tests.

## Scope: what I cut, and why

- **No admin UI, no payouts, no seller verification, no moderation:** out of scope for a one-day demo.
- **No password reset, no multi-currency, no wishlist.**
- **No genre filter or facet counts:** the filters are platform, region, price and sort.
- **Payment is simulated:** there is no provider. The payment page lets you choose success or failure.
- **No automatic activation on Steam or other platforms:** real platforms need partner API access, so buyers redeem keys themselves.
- **Auth token in `localStorage`:** a known XSS trade-off, accepted for simplicity. The app never uses `dangerouslySetInnerHTML` and loads no third-party scripts.

Every decision, the reason for it and the alternative I rejected are listed in [docs/decisions.md](docs/decisions.md). Project conventions for contributors are in [CLAUDE.md](CLAUDE.md).

## How I used AI

TODO (to be written by me).

The chat history is in [ai-logs/](ai-logs/).
