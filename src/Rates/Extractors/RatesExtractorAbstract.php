<?php

declare(strict_types=1);

namespace Calcurates\Rates\Extractors;

// Stop direct HTTP access.
if (!\defined('ABSPATH')) {
    exit;
}

abstract class RatesExtractorAbstract
{
    /**
     * @return array{
     *     has_error: bool,
     *     id: string,
     *     label: string,
     *     cost: float|int,
     *     tax: float|int|null,
     *     insurance_amount: float|int|null,
     *     message: string|null,
     *     delivery_date_from: string|null,
     *     delivery_date_to: string|null,
     *     priority: int|null,
     *     priority_item: int|null,
     *     rate_image: string|null,
     *     time_slots: array|null,
     *     currency: string,
     *     days_in_transit_from: int|null,
     *     days_in_transit_to: int|null,
     *     packages: string[],
     *     custom_number: float|null,
     *     final_rate: float|int|null,
     *     base_rate: float|int|null,
     *     surcharge: float|int|null,
     *     discount: float|int|null,
     *     surcharge_rules: array<int|string, float|int>,
     *     discount_rules: array<int|string, float|int>,
     * }[]
     */
    abstract public function extract(array $data): array;

    /**
     * Map the shared Calcurates rate payload onto the plugin rate fields.
     *
     * @param array<string, mixed>|null $rate
     *
     * @return array{
     *     cost: float|int,
     *     tax: float|int|null,
     *     insurance_amount: float|int|null,
     *     currency: string,
     *     delivery_date_from: string|null,
     *     delivery_date_to: string|null,
     *     time_slots: array|null,
     *     days_in_transit_from: int|null,
     *     days_in_transit_to: int|null,
     *     final_rate: float|int|null,
     *     base_rate: float|int|null,
     *     surcharge: float|int|null,
     *     discount: float|int|null,
     *     surcharge_rules: array<int|string, float|int>,
     *     discount_rules: array<int|string, float|int>,
     * }
     */
    protected function extract_rate_fields(?array $rate): array
    {
        if (!\is_array($rate)) {
            $rate = null;
        }

        $delivery_date = \is_array($rate['estimatedDeliveryDate'] ?? null) ? $rate['estimatedDeliveryDate'] : [];

        return [
            'cost' => $rate['cost'] ?? 0,
            'tax' => $rate['tax'] ?? null,
            'insurance_amount' => $rate['insurance'] ?? null,
            'currency' => $rate['currency'] ?? '',
            'delivery_date_from' => $delivery_date['from'] ?? null,
            'delivery_date_to' => $delivery_date['to'] ?? null,
            'time_slots' => $delivery_date['timeSlots'] ?? null,
            'days_in_transit_from' => $delivery_date['daysInTransitFrom'] ?? null,
            'days_in_transit_to' => $delivery_date['daysInTransitTo'] ?? null,
            'final_rate' => $rate['cost'] ?? null,
            'base_rate' => $rate['baseRate'] ?? null,
            'surcharge' => $rate['surcharge'] ?? null,
            'discount' => $rate['discount'] ?? null,
            'surcharge_rules' => \is_array($rate['surchargeRules'] ?? null) ? $rate['surchargeRules'] : [],
            'discount_rules' => \is_array($rate['discountRules'] ?? null) ? $rate['discountRules'] : [],
        ];
    }

    /**
     * @param array{name: string, displayName?: string|null, additionalText?: string[]|null} $rate
     */
    public function resolve_label(array $rate): string
    {
        $label = isset($rate['displayName']) && $rate['displayName'] ? $rate['displayName'] : $rate['name'];
        if (isset($rate['additionalText']) && $rate['additionalText']) {
            $label .= '('.\implode("\n", $rate['additionalText']).')';
        }

        return $label;
    }

    /**
     * Give a shared carrier service one WooCommerce id per delivery day.
     *
     * WooCommerce keeps a single rate per id, so a weekday rate and its Saturday
     * or Sunday copy overwrite each other. The weekday keeps the original id.
     * The weekend copy gets a stable "_saturday" or "_sunday" id, and "(Saturday)"
     * or "(Sunday)" on its label. The delivery date is added to the id only when
     * that service already has another rate on the same weekend day.
     *
     * @param array<int, array<string, mixed>> $rates
     *
     * @return array<int, array<string, mixed>>
     */
    protected function separate_weekend_delivery_rates(array $rates): array
    {
        $rates = $this->mark_weekend_delivery_labels($rates);

        return $this->separate_duplicate_rate_ids($rates);
    }

    /**
     * @param array<int, array<string, mixed>> $rates
     *
     * @return array<int, array<string, mixed>>
     */
    private function mark_weekend_delivery_labels(array $rates): array
    {
        $groups = [];
        foreach ($rates as $index => $rate) {
            $groups[(string) $rate['id']][] = $index;
        }

        foreach ($groups as $indexes) {
            if (\count($indexes) < 2) {
                continue;
            }

            foreach ($indexes as $index) {
                $day = $this->delivery_day_of_week($rates[$index]);
                $label = (string) $rates[$index]['label'];
                if (6 === $day) {
                    $rates[$index]['label'] = $label.' (Saturday)';
                } elseif (7 === $day) {
                    $rates[$index]['label'] = $label.' (Sunday)';
                }
            }
        }

        return $rates;
    }

    /**
     * @param array<int, array<string, mixed>> $rates
     *
     * @return array<int, array<string, mixed>>
     */
    private function separate_duplicate_rate_ids(array $rates): array
    {
        $groups = [];
        $used = [];
        foreach ($rates as $index => $rate) {
            $id = (string) $rate['id'];
            $groups[$id][] = $index;
            // Service ids are joined with "_", so a generated suffix can match another rate.
            $used[$id] = true;
        }

        foreach ($groups as $indexes) {
            if (\count($indexes) < 2) {
                continue;
            }

            $primary = $this->weekday_rate_index($rates, $indexes);

            foreach ($indexes as $index) {
                if ($index === $primary) {
                    continue;
                }

                $rates[$index]['id'] = $this->unique_rate_id($rates[$index], $used);
                $used[(string) $rates[$index]['id']] = true;
            }
        }

        return $rates;
    }

    /**
     * @param array<int, array<string, mixed>> $rates
     * @param int[]                            $indexes
     */
    private function weekday_rate_index(array $rates, array $indexes): ?int
    {
        foreach ($indexes as $index) {
            $day = $this->delivery_day_of_week($rates[$index]);
            if (6 !== $day && 7 !== $day) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $rate
     * @param array<string, true>  $used
     */
    private function unique_rate_id(array $rate, array $used): string
    {
        $base = (string) $rate['id'];
        $weekend_suffix = $this->weekend_id_suffix($rate);
        if ('' !== $weekend_suffix) {
            $candidate = $base.$weekend_suffix;
            if (!isset($used[$candidate])) {
                return $candidate;
            }

            $date = $this->delivery_date($rate);
            if (null !== $date) {
                $candidate .= '_'.$date->format('Ymd');
                if (!isset($used[$candidate])) {
                    return $candidate;
                }
            }

            return $this->unused_rate_id($candidate, $used);
        }

        $date = $this->delivery_date($rate);
        $suffix = null !== $date ? '_'.$date->format('Ymd') : '_2';

        return $this->unused_rate_id($base.$suffix, $used);
    }

    /**
     * @param array<string, true> $used
     */
    private function unused_rate_id(string $candidate, array $used): string
    {
        $base = $candidate;
        $index = 2;
        while (isset($used[$candidate])) {
            $candidate = $base.'_'.$index;
            ++$index;
        }

        return $candidate;
    }

    /**
     * @param array<string, mixed> $rate
     */
    private function weekend_id_suffix(array $rate): string
    {
        $day = $this->delivery_day_of_week($rate);
        if (6 === $day) {
            return '_saturday';
        }
        if (7 === $day) {
            return '_sunday';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $rate
     */
    private function delivery_day_of_week(array $rate): ?int
    {
        $date = $this->delivery_date($rate);
        if (null === $date) {
            return null;
        }

        return (int) $date->format('N');
    }

    /**
     * Prefer the start of the delivery window, as Shopify does.
     *
     * @param array<string, mixed> $rate
     */
    private function delivery_date(array $rate): ?\DateTime
    {
        $value = $rate['delivery_date_from'] ?? null;
        if (!\is_string($value) || '' === $value) {
            $value = $rate['delivery_date_to'] ?? null;
        }
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        try {
            return new \DateTime($value);
        } catch (\Exception $exception) {
            return null;
        }
    }
}
