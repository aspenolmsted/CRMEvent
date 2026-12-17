<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

/**
 * Per-visitor storage (flash messages and one-shot confirmation state) in a transient keyed by a random cookie.
 */
class State
{
    private const COOKIE = 'crmevent_sid';
    private const TTL = HOUR_IN_SECONDS;

    private ?string $sid = null;
    private ?array $data = null;

    private function sid(bool $create): ?string
    {
        if ($this->sid !== null) {
            return $this->sid;
        }

        $cookie = isset($_COOKIE[self::COOKIE]) ? sanitize_key(wp_unslash($_COOKIE[self::COOKIE])) : '';
        if (preg_match('/^[a-f0-9]{32}$/', $cookie)) {
            return $this->sid = $cookie;
        }

        if (!$create) {
            return null;
        }

        $this->sid = bin2hex(random_bytes(16));
        if (!headers_sent()) {
            setcookie(self::COOKIE, $this->sid, array(
                'expires'  => time() + self::TTL,
                'path'     => COOKIEPATH ?: '/',
                'domain'   => COOKIE_DOMAIN,
                'secure'   => is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ));
        }
        $_COOKIE[self::COOKIE] = $this->sid;

        return $this->sid;
    }

    private function load(): array
    {
        if ($this->data === null) {
            $sid = $this->sid(false);
            $stored = $sid ? get_transient('crmevent_s_' . $sid) : false;
            $this->data = is_array($stored) ? $stored : array();
        }

        return $this->data;
    }

    private function save(array $data): void
    {
        $this->data = $data;
        $sid = $this->sid(true);
        if ($sid) {
            if ($data) {
                set_transient('crmevent_s_' . $sid, $data, self::TTL);
            } else {
                delete_transient('crmevent_s_' . $sid);
            }
        }
    }

    public function get(string $key)
    {
        $data = $this->load();

        return $data[$key] ?? null;
    }

    public function set(string $key, $value): void
    {
        $data = $this->load();
        if ($value === null) {
            unset($data[$key]);
        } else {
            $data[$key] = $value;
        }
        $this->save($data);
    }
}
