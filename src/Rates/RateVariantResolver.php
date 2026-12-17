<?php

declare(strict_types=1);

namespace Calcurates\Rates;

// Stop direct HTTP access.
if (!\defined('ABSPATH')) {
    exit;
}

/**
 * Keeps WooCommerce rate ids unique when one service is returned as several variants.
 *
 * WooCommerce stores rates by id, so rates that share a base id overwrite each other.
 * The first rate keeps the original id and the remaining variants get a deterministic,
 * human-readable suffix built from their delivery fields. Weekend duplicates are also
 * marked in the label so they can be told apart when delivery dates are hidden.
 */
class RateVariantResolver
{
    private const KEY_VERSION = 'v1';

    /**
     * @param array<int, array<string, mixed>> $rates
     *
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $rates): array
    {
        $groups = [];
        $used = [];
        foreach ($rates as $index => $rate) {
            $id = (string) $rate['id'];
            $groups[$id][] = $index;
            $used[$id] = true;
        }

        foreach ($groups as $id => $indexes) {
            if (\count($indexes) < 2) {
                continue;
            }

            // Keep the first rate on its original id so existing rates stay stable.
            foreach ($indexes as $position => $index) {
                $rates[$index]['label'] = $this->mark_weekend_label($rates[$index]);

                if (0 === $position) {
                    continue;
                }

                $candidate = $id.'--'.$this->variant_key($rates[$index]);
                $candidate = $this->unique_id($candidate, $used);
                $rates[$index]['id'] = $candidate;
                $used[$candidate] = true;
            }
        }

        return $rates;
    }

    /**
     * @param array<string, mixed> $rate
     */
    private function mark_weekend_label(array $rate): string
    {
        $label = (string) ($rate['label'] ?? '');
        $day = $this->delivery_day_of_week($rate);
        if (6 === $day) {
            return $label.' (Saturday)';
        }
        if (7 === $day) {
            return $label.' (Sunday)';
        }

        return $label;
    }

    /**
     * @param array<string, mixed> $rate
     */
    private function delivery_day_of_week(array $rate): ?int
    {
        $value = $rate['delivery_date_from'] ?? null;
        if (!\is_string($value) || '' === $value) {
            $value = $rate['delivery_date_to'] ?? null;
        }
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        try {
            return (int) (new \DateTime($value))->format('N');
        } catch (\Exception $exception) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $rate
     */
    private function variant_key(array $rate): string
    {
        $parts = [self::KEY_VERSION];

        $date_from = $this->format_date($rate['delivery_date_from'] ?? null);
        if (null !== $date_from) {
            $parts[] = 'f'.$date_from;
        }

        $date_to = $this->format_date($rate['delivery_date_to'] ?? null);
        if (null !== $date_to) {
            $parts[] = 't'.$date_to;
        }

        $days_from = $this->format_int($rate['days_in_transit_from'] ?? null);
        $days_to = $this->format_int($rate['days_in_transit_to'] ?? null);
        if (null !== $days_from || null !== $days_to) {
            $parts[] = 'd'.($days_from ?? 'x').'-'.($days_to ?? 'x');
        }

        return \implode('--', $parts);
    }

    private function format_date($value): ?string
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        try {
            return (new \DateTime($value))->format('Ymd');
        } catch (\Exception $exception) {
            return null;
        }
    }

    private function format_int($value): ?string
    {
        if (\is_int($value)) {
            return (string) $value;
        }
        if (\is_string($value) && \is_numeric($value)) {
            return (string) (int) $value;
        }

        return null;
    }

    /**
     * @param array<string, true> $used
     */
    private function unique_id(string $candidate, array $used): string
    {
        if (!isset($used[$candidate])) {
            return $candidate;
        }

        $base = $candidate;
        $index = 2;
        while (isset($used[$candidate])) {
            $candidate = $base.'--'.$index;
            ++$index;
        }

        return $candidate;
    }
}
