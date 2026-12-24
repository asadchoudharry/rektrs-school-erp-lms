<?php

namespace App\Domain\PlatformBilling\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

final class SubscriptionProrationCalculator
{
    /**
     * @return array{
     *   period_starts_at:CarbonImmutable,
     *   period_ends_at:CarbonImmutable,
     *   total_seconds:int,
     *   remaining_seconds:int,
     *   delta_minor:int
     * }
     */
    public function calculate(
        int $fromPriceMinor,
        int $toPriceMinor,
        string $cycle,
        CarbonImmutable $anchor,
        CarbonImmutable $at,
    ): array {
        if ($fromPriceMinor < 0 || $toPriceMinor < 0) {
            throw new InvalidArgumentException('Subscription plan prices cannot be negative.');
        }

        if (! in_array($cycle, ['month', 'year'], true)) {
            throw new InvalidArgumentException('Only monthly and yearly subscription cycles can be prorated.');
        }

        [$periodStart, $periodEnd] = $this->periodContaining($anchor, $at, $cycle);
        $totalSeconds = $periodEnd->getTimestamp() - $periodStart->getTimestamp();

        if ($totalSeconds <= 0) {
            throw new InvalidArgumentException('Subscription billing period must have a positive duration.');
        }

        $remainingSeconds = $at <= $periodStart
            ? $totalSeconds
            : max(0, $periodEnd->getTimestamp() - $at->getTimestamp());
        $delta = $toPriceMinor - $fromPriceMinor;

        return [
            'period_starts_at' => $periodStart,
            'period_ends_at' => $periodEnd,
            'total_seconds' => $totalSeconds,
            'remaining_seconds' => $remainingSeconds,
            'delta_minor' => $this->prorateMinorUnits($delta, $remainingSeconds, $totalSeconds),
        ];
    }

    /**
     * Anchor-relative arithmetic avoids cumulative month-end drift (for
     * example, January 31 -> February 28 -> March 31, not March 28).
     *
     * @return array{CarbonImmutable,CarbonImmutable}
     */
    private function periodContaining(
        CarbonImmutable $anchor,
        CarbonImmutable $at,
        string $cycle,
    ): array {
        if ($at < $anchor) {
            return [$anchor, $this->addCycle($anchor, $cycle)];
        }

        $index = $cycle === 'month'
            ? (($at->year - $anchor->year) * 12) + ($at->month - $anchor->month)
            : $at->year - $anchor->year;
        $index = max(0, $index);

        $start = $this->periodAt($anchor, $cycle, $index);
        while ($start > $at && $index > 0) {
            $index--;
            $start = $this->periodAt($anchor, $cycle, $index);
        }

        $end = $this->periodAt($anchor, $cycle, $index + 1);
        while ($end <= $at) {
            $index++;
            $start = $end;
            $end = $this->periodAt($anchor, $cycle, $index + 1);
        }

        return [$start, $end];
    }

    private function periodAt(CarbonImmutable $anchor, string $cycle, int $index): CarbonImmutable
    {
        return $cycle === 'month'
            ? $anchor->addMonthsNoOverflow($index)
            : $anchor->addYearsNoOverflow($index);
    }

    private function addCycle(CarbonImmutable $date, string $cycle): CarbonImmutable
    {
        return $cycle === 'month'
            ? $date->addMonthNoOverflow()
            : $date->addYearNoOverflow();
    }

    private function prorateMinorUnits(int $delta, int $remainingSeconds, int $totalSeconds): int
    {
        if ($delta === 0 || $remainingSeconds === 0) {
            return 0;
        }

        if ($remainingSeconds >= $totalSeconds) {
            return $delta;
        }

        $negative = $delta < 0;
        // Non-negative plan prices guarantee the delta cannot be PHP_INT_MIN.
        $absolute = (int) abs($delta);

        // Split quotient/remainder before multiplication so even large
        // integer-minor-unit prices cannot overflow an intermediate product.
        $whole = intdiv($absolute, $totalSeconds) * $remainingSeconds;
        $remainder = $absolute % $totalSeconds;
        $scaledRemainder = $remainder * $remainingSeconds;
        $fraction = intdiv($scaledRemainder, $totalSeconds);
        $roundingRemainder = $scaledRemainder % $totalSeconds;

        // Deterministic half-up rounding, symmetrically applied to credits.
        if (($roundingRemainder * 2) >= $totalSeconds) {
            $fraction++;
        }

        $amount = $whole + $fraction;

        return $negative ? -$amount : $amount;
    }
}
