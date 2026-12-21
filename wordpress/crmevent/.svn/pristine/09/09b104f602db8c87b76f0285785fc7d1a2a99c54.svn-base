<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Http
{
    private const TIMEOUT = 30;

    public function post(string $url, array $data): object
    {
        return $this->wrap(wp_remote_post($url, array('timeout' => self::TIMEOUT, 'body' => $data)));
    }

    public function postJson(string $url, array $data): object
    {
        return $this->wrap(wp_remote_post($url, array(
            'timeout' => self::TIMEOUT,
            'headers' => array('Content-Type' => 'application/json', 'Accept' => 'application/json'),
            'body' => wp_json_encode($data),
        )));
    }

    public function get(string $url): object
    {
        return $this->wrap(wp_remote_get($url, array('timeout' => self::TIMEOUT)));
    }

    private function wrap($response): object
    {
        if (is_wp_error($response)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped when rendered.
            throw new \RuntimeException('HTTP request failed: ' . $response->get_error_message());
        }

        return (object) array(
            'code' => (int) wp_remote_retrieve_response_code($response),
            'body' => (string) wp_remote_retrieve_body($response),
        );
    }
}
