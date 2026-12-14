<?php

class CRMEventFees
{
    public static function settings(): array
    {
        global $sugar_config;

        $admin = self::administration();
        if ($admin->retrieveSettings('crmevent') === null) {
            throw new RuntimeException('Unable to load CRMEvent fee settings.');
        }
        if (array_key_exists('crmevent_fees', $admin->settings)) {
            $settings = json_decode(self::decodeStoredValue($admin->settings['crmevent_fees']), true);
        } else {
            $settings = $sugar_config['crmevent_fees'] ?? array();
        }
        return self::normalize($settings);
    }

    public static function save(array $settings): void
    {
        $settings = self::normalize($settings);
        $encoded = json_encode($settings);
        if ($encoded === false) {
            throw new RuntimeException('Unable to encode CRMEvent fee settings.');
        }
        $admin = self::administration();
        $admin->saveSetting('crmevent', 'fees', $encoded);
        if ($admin->retrieveSettings('crmevent', true) === null
            || !isset($admin->settings['crmevent_fees'])
            || self::decodeStoredValue($admin->settings['crmevent_fees']) !== $encoded) {
            throw new RuntimeException('Unable to save CRMEvent fee settings.');
        }
    }

    private static function decodeStoredValue($value): string
    {
        return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function administration()
    {
        $admin = BeanFactory::getBean('Administration');
        if (!$admin) {
            throw new RuntimeException('Unable to access SuiteCRM administration settings.');
        }
        return $admin;
    }

    private static function normalize($settings): array
    {
        if (!is_array($settings)) {
            throw new RuntimeException('Invalid CRMEvent fee configuration.');
        }
        $result = self::normalizeRates($settings);
        $result['package'] = array_key_exists('package', $settings)
            ? self::normalizeRates($settings['package'])
            : $result;
        return $result;
    }

    private static function normalizeRates($settings): array
    {
        if (!is_array($settings)) {
            throw new RuntimeException('Invalid CRMEvent fee configuration.');
        }
        $result = array();
        foreach (array('ticket', 'transaction') as $basis) {
            $fee = $settings[$basis] ?? array('type' => 'fixed', 'value' => 0);
            if (!is_array($fee) || !in_array($fee['type'] ?? null, array('fixed', 'percent'), true)
                || !isset($fee['value']) || !is_numeric($fee['value'])
                || !is_finite((float) $fee['value']) || (float) $fee['value'] < 0) {
                throw new RuntimeException('Invalid CRMEvent ' . $basis . ' fee configuration.');
            }
            $result[$basis] = array('type' => $fee['type'], 'value' => (float) $fee['value']);
        }
        return $result;
    }

    public static function forPurchase(array $settings, string $purchase, bool $excluded = false): array
    {
        if (!in_array($purchase, array('single', 'package'), true)) {
            throw new InvalidArgumentException('Invalid CRMEvent purchase type.');
        }
        if ($excluded) {
            return self::normalizeRates(array());
        }
        return $purchase === 'package' ? $settings['package'] : self::normalizeRates($settings);
    }

    public static function amount(array $settings, float $subtotal, int $quantity): float
    {
        if ($quantity < 1) {
            return 0.0;
        }
        $ticket = $settings['ticket'];
        $transaction = $settings['transaction'];
        $ticketFee = $ticket['type'] === 'percent'
            ? $subtotal * $ticket['value'] / 100
            : $quantity * $ticket['value'];
        $transactionFee = $transaction['type'] === 'percent'
            ? $subtotal * $transaction['value'] / 100
            : $transaction['value'];
        return round($ticketFee, 2) + round($transactionFee, 2);
    }
}
