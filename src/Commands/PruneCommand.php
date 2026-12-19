<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Commands;

use Illuminate\Console\Command;
use Wearepixel\Cart\Models\StoredCart;

class PruneCommand extends Command
{
    protected $signature = 'cart:prune {--days= : Delete carts not changed for this many days. Defaults to cart.prune_after_days}';

    protected $description = 'Delete carts in the database that have not changed for a while.';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('cart.prune_after_days', 30);

        if (! is_numeric($days) || (int) $days < 1) {
            $this->error('The number of days must be 1 or more.');

            return self::FAILURE;
        }

        $model = config('cart.drivers.database.model') ?? StoredCart::class;

        $deleted = $model::query()->where('updated_at', '<', now()->subDays((int) $days))->delete();

        $this->info("Deleted {$deleted} ".($deleted === 1 ? 'cart' : 'carts').'.');

        return self::SUCCESS;
    }
}
