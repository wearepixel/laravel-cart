<?php

use Wearepixel\Cart\Commands\MakeDriverCommand;

describe('MakeDriverCommand', function () {
    test('stub contains the given class name', function () {
        $stub = MakeDriverCommand::stub('RedisDriver');
        expect($stub)->toContain('class RedisDriver implements CartDriver');
    });

    test('stub uses the App\\Cart\\Drivers namespace', function () {
        $stub = MakeDriverCommand::stub('RedisDriver');
        expect($stub)->toContain('namespace App\\Cart\\Drivers');
    });

    test('stub imports the CartDriver interface', function () {
        $stub = MakeDriverCommand::stub('RedisDriver');
        expect($stub)->toContain('use Wearepixel\\Cart\\Drivers\\Contracts\\CartDriver');
    });

    test('stub declares all CartDriver interface methods', function () {
        $stub = MakeDriverCommand::stub('RedisDriver');
        expect($stub)->toContain('public function get(string $key): array');
        expect($stub)->toContain('public function put(string $key, array $carts): void');
        expect($stub)->toContain('public function forget(string $key): void');
    });
});
