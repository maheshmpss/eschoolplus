<?php

declare(strict_types=1);

use App\Support\Money\Money;

it('builds from major-unit strings without float drift', function () {
    expect(Money::ofMajor('1234.50')->minorUnits)->toBe(123450)
        ->and(Money::ofMajor('0.01')->minorUnits)->toBe(1)
        ->and(Money::ofMajor('100')->minorUnits)->toBe(10000);
});

it('adds and subtracts exactly', function () {
    $a = Money::ofMajor('10.10');
    $b = Money::ofMajor('0.20');

    expect($a->add($b)->toMajorString())->toBe('10.30')
        ->and($a->subtract($b)->toMajorString())->toBe('9.90');
});

it('renders minor units back to a major string', function () {
    expect(Money::ofMinor(99)->toMajorString())->toBe('0.99')
        ->and(Money::ofMinor(-5050)->toMajorString())->toBe('-50.50');
});

it('refuses to mix currencies', function () {
    Money::ofMajor('1.00', 'INR')->add(Money::ofMajor('1.00', 'USD'));
})->throws(InvalidArgumentException::class);

it('rejects a float-shaped input that is not a valid decimal string', function () {
    Money::ofMajor('12.3.4');
})->throws(InvalidArgumentException::class);

it('multiplies by an integer quantity exactly', function () {
    expect(Money::ofMajor('19.99')->multiply(3)->toMajorString())->toBe('59.97');
});
