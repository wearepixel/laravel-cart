<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Models\StoredCart;

class DatabaseDriver implements CartDriver
{
    /**
     * @var array<string, Model>
     */
    private array $records = [];

    /**
     * @param  class-string<Model>  $model  A model with a unique "key" column and a "content" column cast to an array.
     */
    public function __construct(private string $model = StoredCart::class) {}

    public function get(string $key): array
    {
        return $this->record($key)->getAttribute('content') ?? [];
    }

    public function put(string $key, array $carts): void
    {
        try {
            $this->record($key)->setAttribute('content', $carts)->save();
        } catch (UniqueConstraintViolationException) {
            // Another request stored this key's first cart between our read and our write.
            unset($this->records[$key]);

            $this->record($key)->setAttribute('content', $carts)->save();
        }
    }

    public function forget(string $key): void
    {
        $this->record($key)->delete();

        unset($this->records[$key]);
    }

    private function record(string $key): Model
    {
        return $this->records[$key] ??= $this->model::query()->firstOrNew(['key' => $key]);
    }
}
