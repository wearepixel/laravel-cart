<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class CartRecord extends Model
{
    protected $table = 'carts';

    protected $fillable = ['session_id', 'items', 'conditions'];

    protected $casts = [
        'items' => 'array',
        'conditions' => 'array',
    ];
}
