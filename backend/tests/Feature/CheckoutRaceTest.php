<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductKey;
use App\Models\User;
use App\Services\Checkout;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\CreatesProducts;
use Tests\TestCase;
use Throwable;

/**
 * Real concurrency: these tests run checkouts in parallel processes, each with its own database
 * connection, all at the same instant. That needs data the other processes can see, i.e. committed
 * data, so this class uses DatabaseTruncation (real commits, tables emptied between tests) instead of
 * RefreshDatabase (which wraps each test in a transaction that is never committed).
 */
class CheckoutRaceTest extends TestCase
{
    use CreatesProducts, DatabaseTruncation;

    protected function tearDown(): void
    {
        // Leave the test database empty for the RefreshDatabase test classes that run after this one.
        DB::statement('TRUNCATE users, personal_access_tokens, sellers, products, offers, product_keys, orders, order_items RESTART IDENTITY CASCADE');
        parent::tearDown();
    }

    public function test_two_buyers_one_key_left_only_one_gets_it(): void
    {
        $offer = $this->offerWithKeys(1);

        $outcomes = $this->race($offer, buyers: 2);

        $this->assertSame(['sold_out' => 1, 'won' => 1], $this->tally($outcomes));
        $this->assertSame(1, Order::count());
        $this->assertSame(1, OrderItem::count());
        $key = ProductKey::where('offer_id', $offer->id)->sole();
        $this->assertSame(['reserved', Order::value('id')], [$key->status, $key->order_id]);
    }

    public function test_twenty_buyers_five_keys_exactly_five_win_and_no_key_is_reserved_twice(): void
    {
        $offer = $this->offerWithKeys(5);

        $outcomes = $this->race($offer, buyers: 20);

        $this->assertSame(['sold_out' => 15, 'won' => 5], $this->tally($outcomes));
        $this->assertSame(5, Order::count());
        // Every key belongs to exactly one order, and every order got a different key.
        $this->assertSame(5, OrderItem::distinct()->count('product_key_id'));
        $this->assertSame(5, ProductKey::where('status', 'reserved')->distinct()->count('order_id'));
    }

    public function test_a_key_locked_by_another_checkout_is_skipped_instead_of_waited_for(): void
    {
        $offer = $this->offerWithKeys(1);
        $buyer = User::factory()->create();

        // If the checkout query ever waited for a row lock (e.g. SKIP LOCKED removed), fail after 2s instead of hanging.
        DB::statement("SET lock_timeout = '2s'");

        // A second connection plays "another buyer whose checkout is half-way through": it has locked
        // the last key inside an open transaction and not committed yet.
        config(['database.connections.other_buyer' => config('database.connections.pgsql')]);
        $other = DB::connection('other_buyer');
        $other->beginTransaction();
        $other->select('SELECT id FROM product_keys WHERE offer_id = ? FOR UPDATE', [$offer->id]);

        $started = microtime(true);
        try {
            app(Checkout::class)->reserve($buyer, [['offer_id' => $offer->id, 'qty' => 1]]);
            $this->fail('Took a key that another checkout had locked.');
        } catch (InsufficientStockException $e) {
            $this->assertSame(0, $e->available);
        }
        $this->assertLessThan(1.0, microtime(true) - $started, 'Checkout waited for the lock instead of skipping it.');

        // The other buyer gives up (rollback releases the lock): now the key is free again.
        $other->rollBack();
        $order = app(Checkout::class)->reserve($buyer, [['offer_id' => $offer->id, 'qty' => 1]]);
        $this->assertSame(1, $order->items()->count());
    }

    /**
     * Forks one OS process per buyer. Each opens its own DB connection, waits for a shared start time,
     * then calls the real Checkout::reserve() for one key. Returns each buyer's outcome.
     *
     * @return list<string>
     */
    private function race(Offer $offer, int $buyers): array
    {
        $users = User::factory()->count($buyers)->create();
        $dir = sys_get_temp_dir().'/race-'.uniqid();
        mkdir($dir);
        $startAt = microtime(true) + 1.0; // the start line, far enough ahead for every fork to be ready

        DB::disconnect(); // children must not share the parent's database socket
        $pids = [];

        foreach ($users as $user) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                // --- child process: one buyer ---
                try {
                    DB::purge();
                    DB::connection()->getPdo(); // connect before the start line so all start together
                    time_sleep_until($startAt);
                    app(Checkout::class)->reserve($user, [['offer_id' => $offer->id, 'qty' => 1]]);
                    $outcome = 'won';
                } catch (InsufficientStockException) {
                    $outcome = 'sold_out';
                } catch (Throwable $e) {
                    $outcome = 'error: '.$e->getMessage();
                }
                file_put_contents("$dir/{$user->id}", $outcome);
                // Exit at once, skipping PHPUnit's shutdown handlers (they belong to the parent).
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();

        $outcomes = array_map(fn ($file) => file_get_contents($file), glob("$dir/*"));
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);

        $this->assertCount($buyers, $outcomes, 'Some buyer processes did not report back.');

        return $outcomes;
    }

    private function tally(array $outcomes): array
    {
        $counts = array_count_values($outcomes);
        ksort($counts);

        return $counts;
    }
}
