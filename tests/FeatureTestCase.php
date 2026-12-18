<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Tests\Fixtures\CartRecord;
use Wearepixel\Cart\CartServiceProvider;
use Wearepixel\Cart\Facades\CartFacade as Cart;

abstract class FeatureTestCase extends BaseTestCase
{
    public const EMAIL = 'shopper@example.com';

    protected const PASSWORD = 'password';

    public string $cartDriver = 'session';

    private string $storagePath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir().'/laravel-cart-'.bin2hex(random_bytes(8));
        mkdir($this->storagePath.'/sessions', 0755, true);
        touch($this->storagePath.'/database.sqlite');

        parent::setUp();

        $this->createTables();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->storagePath);
    }

    protected function getPackageProviders($app): array
    {
        return [CartServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->storagePath.'/database.sqlite',
            'session.driver' => 'file',
            'session.files' => $this->storagePath.'/sessions',
            'auth.providers.users.model' => User::class,
            'cart.driver' => $this->cartDriver,
            'cart.storage.database' => [
                'model' => CartRecord::class,
                'id' => 'session_id',
                'items' => 'items',
                'conditions' => 'conditions',
            ],
        ]);
    }

    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(function ($router) {
            $router->post('/cart/items', function () {
                Cart::add(1, 'Shirt', 30.00, 1);

                return response()->noContent();
            });

            $router->post('/login', function (Request $request) {
                abort_unless(Auth::attempt(['email' => self::EMAIL, 'password' => self::PASSWORD]), 401);

                $request->session()->regenerate();

                return response()->noContent();
            });

            $router->get('/cart', fn () => [
                'user' => Auth::user()?->email,
                'items' => Cart::getContent()->pluck('name')->values()->all(),
            ]);
        });
    }

    /**
     * Sends the request to a newly built application, as a browser holding only the session cookie would.
     */
    public function browse(string $method, string $uri, ?string $sessionId = null): TestResponse
    {
        $this->refreshApplication();
        $this->defineRoutes($this->app['router']);

        $this->defaultCookies = $sessionId === null ? [] : [config('session.cookie') => $sessionId];

        return $this->call($method, $uri, cookies: $this->prepareCookiesForRequest());
    }

    public function sessionIdFrom(TestResponse $response): string
    {
        return $response->getCookie(config('session.cookie'))->getValue();
    }

    private function createTables(): void
    {
        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('carts', function ($table) {
            $table->id();
            $table->string('session_id')->unique();
            $table->json('items')->nullable();
            $table->json('conditions')->nullable();
            $table->timestamps();
        });

        User::forceCreate([
            'name' => 'Shopper',
            'email' => self::EMAIL,
            'password' => Hash::make(self::PASSWORD),
        ]);
    }
}
