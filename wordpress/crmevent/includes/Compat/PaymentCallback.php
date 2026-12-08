<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class PaymentCallback
{
    private const TTL = 4 * HOUR_IN_SECONDS;

    public static function issue(string $purpose, string $referenceId): string
    {
        $token = bin2hex(random_bytes(24));
        $stored = set_transient(self::key($token), array(
            'purpose' => $purpose,
            'reference_id' => preg_replace('/[^a-zA-Z0-9\-]/', '', $referenceId),
        ), self::TTL);
        if (!$stored) {
            throw new \RuntimeException('Unable to create a payment callback authorization.');
        }

        return $token;
    }

    public static function consume(string $token, string $purpose, string $referenceId): bool
    {
        $token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return false;
        }

        $key = self::key($token);
        $data = get_transient($key);
        if (!is_array($data)
            || !hash_equals((string) ($data['purpose'] ?? ''), $purpose)
            || !hash_equals((string) ($data['reference_id'] ?? ''), $referenceId)
        ) {
            return false;
        }

        delete_transient($key);

        return true;
    }

    private static function key(string $token): string
    {
        return 'crmevent_pc_' . hash('sha256', $token);
    }
}
