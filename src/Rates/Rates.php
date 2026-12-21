<?php

declare(strict_types=1);

namespace Calcurates\Rates;

use Calcurates\Logger;
use Calcurates\Rates\Extractors\RatesExtractorFactory;

// Stop direct HTTP access.
if (!\defined('ABSPATH')) {
    exit;
}

class Rates
{
    /**
     * @var array{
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
    private array $rates = [];
    private string $tax_mode;
    private array $package;
    private array $response;

    public function __construct(array $response, string $tax_mode, array $package)
    {
        $this->response = $response;
        $this->tax_mode = $tax_mode;
        $this->package = $package;

        $this->extract_rates();
    }

    /**
     * Extract rates from Calcurates response.
     */
    private function extract_rates(): void
    {
        $rates_extractor_factory = new RatesExtractorFactory();
        foreach ($this->response['shippingOptions'] ?? [] as $shipping_option_name => $shipping_option_data) {
            try {
                $rate = $rates_extractor_factory->create($shipping_option_name);
            } catch (\Exception $e) {
                Logger::getInstance()->error(
                    "Can't create rate from Shipping Option $shipping_option_name",
                    [
                        'trace' => $e->getTraceAsString(),
                        'shipping_option_name' => $shipping_option_name,
                        'shipping_option_data' => $shipping_option_data,
                    ]
                );
                continue;
            }

            $extracted_rates = $rate->extract($shipping_option_data);
            if ($extracted_rates) {
                \array_push($this->rates, ...$extracted_rates);
            }
        }

        $this->sort_rates();
        $this->mark_weekend_labels();
    }

    private function mark_weekend_labels(): void
    {
        $label_counts = [];
        foreach ($this->rates as $rate) {
            $label = $rate['label'];
            $label_counts[$label] = ($label_counts[$label] ?? 0) + 1;
        }

        foreach ($this->rates as &$rate) {
            $label = $rate['label'];
            if (($label_counts[$label] ?? 0) < 2) {
                continue;
            }

            $day = $this->delivery_day_of_week($rate);
            if (6 === $day) {
                $rate['label'] = $label.' (Saturday)';
            } elseif (7 === $day) {
                $rate['label'] = $label.' (Sunday)';
            }
        }
        unset($rate);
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
     * Sort rates by priority or cost.
     */
    private function sort_rates(): void
    {
        \usort($this->rates, static function (array $a, array $b): int {
            if ($a['priority'] === $b['priority']) {
                if ($a['priority_item'] === $b['priority_item']) {
                    $result = $a['cost'] <=> $b['cost'];
                    if (0 === $result) {
                        $result = $a['label'] <=> $b['label'];
                    }

                    return $result;
                }

                if (null === $a['priority_item']) {
                    return 1;
                }
                if (null === $b['priority_item']) {
                    return -1;
                }

                return $a['priority_item'] <=> $b['priority_item'];
            }
            if (null === $a['priority']) {
                return 1;
            }
            if (null === $b['priority']) {
                return -1;
            }

            return $a['priority'] <=> $b['priority'];
        });
    }

    /**
     * Convert rates to WooCommerce compatible data structure.
     */
    public function convert_rates_to_wc_rates(array $rates_request_body): array
    {
        $rates = [];

        foreach ($this->rates as $rate) {
            $meta_data = [
                'message' => $this->prepare_message($rates_request_body, $rate),
                'delivery_date_from' => $this->prepare_date($rate['delivery_date_from']),
                'delivery_date_to' => $this->prepare_date($rate['delivery_date_to']),
                'tax' => $rate['tax'],
                'insurance_amount' => $rate['insurance_amount'],
                'currency' => $rate['currency'],
                'has_error' => $rate['has_error'],
                'rate_image' => $rate['rate_image'],
                'time_slot_date_required' => isset($this->response['metadata']['deliveryDates']['timeSlotDateRequired']) && $this->response['metadata']['deliveryDates']['timeSlotDateRequired'] ? '1' : '0',
                'time_slot_time_required' => isset($this->response['metadata']['deliveryDates']['timeSlotTimeRequired']) && $this->response['metadata']['deliveryDates']['timeSlotTimeRequired'] ? '1' : '0',
                'time_slots' => $rate['time_slots'],
                'final_rate' => $rate['final_rate'],
                'base_rate' => $rate['base_rate'],
                'surcharge' => $rate['surcharge'],
                'discount' => $rate['discount'],
            ];
            foreach ($rate['surcharge_rules'] as $rule_id => $amount) {
                $meta_data['surcharge_rule'.$rule_id] = $amount;
            }
            foreach ($rate['discount_rules'] as $rule_id => $amount) {
                $meta_data['discount_rule'.$rule_id] = $amount;
            }

            $rates[] = [
                'id' => 'calcurates:'.$rate['id'],
                'label' => $rate['label'],
                'cost' => $rate['cost'],
                'package' => $this->package,
                'meta_data' => $meta_data,
                'priority' => $rate['priority'],
            ];
        }

        return $rates;
    }

    private function prepare_date(?string $date, string $format = \DateTimeInterface::RFC3339): ?string
    {
        if (!$date) {
            return null;
        }

        try {
            $obj = new \DateTime($date);
        } catch (\Exception $e) {
            return null;
        }

        return $obj->format($format);
    }

    /**
     * Apply tax mode.
     */
    public function apply_tax_mode(): void
    {
        $rates = [];

        foreach ($this->rates as $rate) {
            if (null !== $rate['tax']) {
                if ('tax_included' === $this->tax_mode) {
                    $rate['label'] .= ' - duties & tax included';
                    $rate['cost'] += $rate['tax'];
                    $rates[] = $rate;
                } elseif ('without_tax' === $this->tax_mode) {
                    $rates[] = $rate;
                } elseif ('both' === $this->tax_mode) {
                    $label = $rate['label'];
                    $id = $rate['id'];
                    $cost = $rate['cost'];

                    $rate['label'] = $label.' - duties & tax included';
                    $rate['id'] = $id.'tax_included';
                    $rate['cost'] += $rate['tax'];
                    $rates[] = $rate;

                    $rate['label'] = $label.' - without duties & tax';
                    $rate['id'] = $id.'without_tax';
                    $rate['cost'] = $cost;
                    $rates[] = $rate;
                }
            } else {
                $rates[] = $rate;
            }
        }

        $this->rates = $rates;
    }

    private function prepare_message(array $rates_request_body, array $rate): string
    {
        $message = $rate['message'] ?: '';

        if ($message) {
            $cart_weight = 0.0;
            foreach ($rates_request_body['products'] as $product) {
                $cart_weight += $product['weight'] * $product['quantity'];
            }
            $cart_weight .= ' '.\get_option('woocommerce_weight_unit');

            $tax_amount = null !== $rate['tax'] ? ($rate['tax'].' '.$rate['currency']) : '';

            $date_format = \get_option('date_format');
            $delivery_from = $this->prepare_date($rate['delivery_date_from'], $date_format);
            $delivery_to = $this->prepare_date($rate['delivery_date_to'], $date_format);

            $search = [
                '{tax_amount}',
                '{insurance_amount}',
                '{min_transit_days}',
                '{max_transit_days}',
                '{packages}',
                '{custom_number}',
                '{cart_weight}',
                '{delivery_from}',
                '{delivery_to}',
                '{final_rate}',
                '{base_rate}',
                '{surcharge}',
                '{discount}',
            ];
            $replace = [
                $tax_amount,
                $this->format_amount($rate['insurance_amount'], $rate['currency']),
                $rate['days_in_transit_from'],
                $rate['days_in_transit_to'],
                $this->get_packages_string($rate),
                $rate['custom_number'],
                $cart_weight,
                $delivery_from,
                $delivery_to,
                $this->format_amount($rate['final_rate'], $rate['currency']),
                $this->format_amount($rate['base_rate'], $rate['currency']),
                $this->format_amount($rate['surcharge'], $rate['currency']),
                $this->format_amount($rate['discount'], $rate['currency']),
            ];

            foreach ($rate['surcharge_rules'] as $rule_id => $amount) {
                $search[] = '{surcharge_rule'.$rule_id.'}';
                $replace[] = $this->format_amount($amount, $rate['currency']);
            }
            foreach ($rate['discount_rules'] as $rule_id => $amount) {
                $search[] = '{discount_rule'.$rule_id.'}';
                $replace[] = $this->format_amount($amount, $rate['currency']);
            }

            $message = \str_replace($search, $replace, $message);
        }

        return $message;
    }

    /**
     * @param float|int|null $amount
     */
    private function format_amount($amount, string $currency): string
    {
        if (null === $amount) {
            return '';
        }

        return (string) $amount.' '.$currency;
    }

    private function get_packages_string(array $rate): string
    {
        $packages = [];
        foreach ($rate['packages'] as $name) {
            $packages[$name] ??= 0;
            ++$packages[$name];
        }

        $out = '';
        foreach ($packages as $name => $count) {
            $out .= $name.' x'.$count.'; ';
        }

        return \rtrim($out, '; ');
    }
}
