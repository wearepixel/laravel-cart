<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property array<string, array<string, mixed>>|null $content
 */
class StoredCart extends Model
{
    protected $table = 'stored_carts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
