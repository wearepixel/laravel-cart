<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Commands;

use Illuminate\Console\Command;

class MakeDriverCommand extends Command
{
    protected $signature = 'cart:make:driver {name : The class name of the custom cart driver}';

    protected $description = 'Create a new CartDriver implementation in app/Cart/Drivers.';

    public function handle(): int
    {
        $name = $this->argument('name');

        if (! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)) {
            $this->error("Invalid class name: [{$name}]. Must be a valid PHP class name.");

            return self::FAILURE;
        }

        $directory = app_path('Cart/Drivers');
        $path = "{$directory}/{$name}.php";

        if (file_exists($path)) {
            $this->error("Driver already exists: app/Cart/Drivers/{$name}.php");

            return self::FAILURE;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        if (file_put_contents($path, static::stub($name)) === false) {
            $this->error("Failed to write file: {$path}");

            return self::FAILURE;
        }

        $this->info("Driver created: app/Cart/Drivers/{$name}.php");
        $this->line("  Register it with <comment>Cart::extend()</comment> in a service provider's boot() method, then set 'driver' to its name in config/cart.php.");

        return self::SUCCESS;
    }

    public static function stub(string $className): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Cart\Drivers;

use Wearepixel\Cart\Drivers\Contracts\CartDriver;

class {$className} implements CartDriver
{
    public function get(string \$key): array
    {
        // TODO: return what put() stored under this key, or [] when there is nothing
        return [];
    }

    public function put(string \$key, array \$carts): void
    {
        // TODO: store the array under this key
    }

    public function forget(string \$key): void
    {
        // TODO: delete what is stored under this key
    }
}
PHP;
    }
}
