# Money

Exact money handling (B.1#5). Amounts are integer **minor units** (e.g. paise);
no float ever participates in a financial calculation. All arithmetic and
rounding is centralised here.

## Usage

```php
use App\Support\Money\Money;

$fee = Money::ofMajor('1234.50');     // from a decimal string (never a float)
$total = $fee->add(Money::ofMinor(50))->multiply(3);
$total->toMajorString();              // "3703.50"

// Eloquent cast — stores BIGINT `amount` + CHAR(3) `amount_currency`:
protected function casts(): array { return ['amount' => MoneyCast::class]; }
```

`Money` is immutable, refuses to mix currencies, and rejects non-decimal input.

**Files:** `Money`, `MoneyCast`.
