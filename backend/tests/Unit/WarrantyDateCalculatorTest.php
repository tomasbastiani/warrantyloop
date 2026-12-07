<?php

namespace Tests\Unit;

use App\Services\WarrantyDateCalculator;
use PHPUnit\Framework\TestCase;

class WarrantyDateCalculatorTest extends TestCase
{
    /** @dataProvider cases */
    public function test_end_date(string $purchase, int $months, string $expected): void
    {
        $this->assertSame($expected, (new WarrantyDateCalculator())->end($purchase, $months)->toDateString());
    }

    public static function cases(): array
    {
        return [
            'simple year' => ['2026-03-15', 12, '2027-03-14'],
            '18 months' => ['2026-01-10', 18, '2027-07-09'],
            '6 months' => ['2026-07-01', 6, '2026-12-31'],
            'end of month: 31 jan + 1 month clamps to 28 feb' => ['2026-01-31', 1, '2026-02-27'],
            'end of month: 31 mar + 6 months clamps to 30 sep' => ['2026-03-31', 6, '2026-09-29'],
            'month with 31 days' => ['2026-08-31', 12, '2027-08-30'],
            'leap day + 12 months -> 28 feb' => ['2024-02-29', 12, '2025-02-27'],
            'leap day + 48 months -> leap day' => ['2024-02-29', 48, '2028-02-28'],
            'into a leap february' => ['2027-02-28', 12, '2028-02-27'],
            'jan 31 into leap february' => ['2028-01-31', 1, '2028-02-28'],
            'first of month' => ['2026-03-01', 12, '2027-02-28'],
            'first of month into leap year' => ['2027-03-01', 12, '2028-02-29'],
            'with extensions (12 + 6)' => ['2026-05-20', 18, '2027-11-19'],
            'year end' => ['2026-12-31', 12, '2027-12-30'],
        ];
    }
}
