<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\ServiceProvider;
use Wearepixel\Cart\Commands\DebugCommand;
use Wearepixel\Cart\Commands\InstallCommand;
use Wearepixel\Cart\Commands\MakeCouponCommand;
use Wearepixel\Cart\Commands\MakeDriverCommand;
use Wearepixel\Cart\Commands\MakeShippingCommand;
use Wearepixel\Cart\Commands\MakeTaxCommand;
use Wearepixel\Cart\Commands\PruneCommand;

class CartServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app['events']->listen(Login::class, function (Login $event) {
            $manager = $this->app['cart.manager'];

            if ($event->guard === $manager->guard()) {
                $manager->mergeGuestCartInto($event->user);
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/config.php' => config_path('cart.php'),
            ], 'cart-config');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'cart-migrations');

            $this->commands([
                InstallCommand::class,
                MakeCouponCommand::class,
                MakeTaxCommand::class,
                MakeShippingCommand::class,
                MakeDriverCommand::class,
                DebugCommand::class,
                PruneCommand::class,
            ]);
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/config.php', 'cart');

        // Scoped, so a long-lived worker builds them again for each request and nothing is carried over.
        $this->app->scoped('cart.manager', fn ($app) => new CartManager($app));

        $this->app->scoped('cart', fn ($app) => $app['cart.manager']->cart());
    }

    public function provides(): array
    {
        return [];
    }
}
