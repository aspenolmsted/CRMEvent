<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Input
{
    private array $data;

    /** @var Input|null */
    public ?Input $post = null;

    public function __construct(array $data, bool $withPost = false)
    {
        $this->data = wp_unslash($data);
        if ($withPost) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Controllers verify the nonce.
            $this->post = new self($_POST);
        }
    }

    public static function fromRequest(): self
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
        return new self(array_merge($_GET, $_POST), true);
    }

    private function raw(string $key)
    {
        return $this->data[$key] ?? null;
    }

    public function getString(string $key, string $default = ''): string
    {
        $value = $this->raw($key);

        return is_scalar($value) ? trim(wp_strip_all_tags((string) $value)) : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $value = $this->raw($key);

        return is_scalar($value) ? (int) $value : $default;
    }

    public function getFloat(string $key, float $default = 0.0): float
    {
        $value = $this->raw($key);

        return is_scalar($value) ? (float) $value : $default;
    }

    public function getCmd(string $key, string $default = ''): string
    {
        $value = $this->raw($key);

        return is_scalar($value) ? preg_replace('/[^A-Za-z0-9_.\-]/', '', (string) $value) : $default;
    }

    public function getMethod(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Not an action authorization check.
        return strtoupper(isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : 'GET');
    }
}
