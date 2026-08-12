<?php

namespace App\Domain\Finance\Support;

use InvalidArgumentException;

final class InvoiceLineCalculator
{
    private const QUANTITY_SCALE = 100;

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{subtotal_minor:int,discount_minor:int,tax_minor:int,total_minor:int,lines:list<array<string, mixed>>}
     */
    public function calculate(array $lines): array
    {
        $subtotal = 0;
        $discount = 0;
        $tax = 0;
        $total = 0;
        $normalized = [];

        foreach ($lines as $index => $line) {
            $quantity = (int) ($line['quantity_scaled'] ?? self::QUANTITY_SCALE);
            $unitAmount = (int) $line['unit_amount_minor'];
            $lineDiscount = (int) ($line['discount_minor'] ?? 0);
            $lineTax = (int) ($line['tax_minor'] ?? 0);

            if ($quantity <= 0 || $unitAmount < 0 || $lineDiscount < 0 || $lineTax < 0) {
                throw new InvalidArgumentException(
                    "Invoice line {$index} contains a negative or zero-bounded monetary input.",
                );
            }
            if ($unitAmount !== 0 && $quantity > intdiv(PHP_INT_MAX, $unitAmount)) {
                throw new InvalidArgumentException("Invoice line {$index} exceeds the integer arithmetic boundary.");
            }
            $scaledGross = $quantity * $unitAmount;

            if ($scaledGross % self::QUANTITY_SCALE !== 0) {
                throw new InvalidArgumentException(
                    "Invoice line {$index} quantity and unit amount must resolve to an exact minor-unit value.",
                );
            }

            $lineSubtotal = intdiv($scaledGross, self::QUANTITY_SCALE);
            if ($lineDiscount > $lineSubtotal) {
                throw new InvalidArgumentException(
                    "Invoice line {$index} discount cannot exceed the derived line subtotal.",
                );
            }

            $lineTotal = $lineSubtotal - $lineDiscount + $lineTax;
            if ($lineTotal <= 0) {
                throw new InvalidArgumentException(
                    "Invoice line {$index} must have a positive server-derived total.",
                );
            }

            $subtotal = $this->checkedAdd($subtotal, $lineSubtotal, 'subtotal');
            $discount = $this->checkedAdd($discount, $lineDiscount, 'discount');
            $tax = $this->checkedAdd($tax, $lineTax, 'tax');
            $total = $this->checkedAdd($total, $lineTotal, 'total');
            $normalized[] = [
                ...$line,
                'quantity_scaled' => $quantity,
                'unit_amount_minor' => $unitAmount,
                'discount_minor' => $lineDiscount,
                'tax_minor' => $lineTax,
                'line_total_minor' => $lineTotal,
            ];
        }

        if ($total !== $subtotal - $discount + $tax) {
            throw new InvalidArgumentException(
                'Invoice line controls do not reconcile to the server-derived total.',
            );
        }

        return [
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'tax_minor' => $tax,
            'total_minor' => $total,
            'lines' => $normalized,
        ];
    }

    private function checkedAdd(int $current, int $value, string $field): int
    {
        if ($value > PHP_INT_MAX - $current) {
            throw new InvalidArgumentException("Invoice {$field} exceeds the integer arithmetic boundary.");
        }

        return $current + $value;
    }
}
