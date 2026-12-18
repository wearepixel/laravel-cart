<?php

declare(strict_types=1);

use Tests\FeatureTestCase;

/** @return array{guest: string, loggedIn: string} */
function addShirtThenLogIn(FeatureTestCase $test): array
{
    $guest = $test->sessionIdFrom($test->browse('POST', '/cart/items')->assertNoContent());
    $loggedIn = $test->sessionIdFrom($test->browse('POST', '/login', $guest)->assertNoContent());

    return ['guest' => $guest, 'loggedIn' => $loggedIn];
}

test('items added as a guest are still in the cart after logging in', function (string $driver) {
    $this->cartDriver = $driver;

    $sessions = addShirtThenLogIn($this);

    expect($sessions['loggedIn'])->not->toBe($sessions['guest']);

    $this->browse('GET', '/cart', $sessions['loggedIn'])->assertExactJson([
        'user' => FeatureTestCase::EMAIL,
        'items' => ['Shirt'],
    ]);
})->with(['session', 'database']);

test('the session cookie from before login does not reach the cart', function (string $driver) {
    $this->cartDriver = $driver;

    $sessions = addShirtThenLogIn($this);

    $this->browse('GET', '/cart', $sessions['guest'])->assertExactJson([
        'user' => null,
        'items' => [],
    ]);
})->with(['session', 'database']);

test('a guest cart is kept between requests', function (string $driver) {
    $this->cartDriver = $driver;

    $guest = $this->sessionIdFrom($this->browse('POST', '/cart/items'));

    $this->browse('GET', '/cart', $guest)->assertExactJson([
        'user' => null,
        'items' => ['Shirt'],
    ]);
})->with(['session', 'database']);

test('a visitor without the session cookie gets an empty cart', function (string $driver) {
    $this->cartDriver = $driver;

    $this->browse('POST', '/cart/items');

    $this->browse('GET', '/cart')->assertExactJson([
        'user' => null,
        'items' => [],
    ]);
})->with(['session', 'database']);
