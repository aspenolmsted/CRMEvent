<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Uri
{
    private string $url;

    private function __construct(string $url)
    {
        $this->url = $url;
    }

    /** Site root with trailing slash; "index.php?option=com_crmevent..." links built on it are redirected to the CRMEvent page. */
    public static function base(): string
    {
        return home_url('/');
    }

    public static function root(): string
    {
        return home_url('/');
    }

    public static function getInstance(): self
    {
        $scheme = is_ssl() ? 'https' : 'http';
        $host = isset($_SERVER['HTTP_HOST'])
            ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST']))
            : wp_parse_url(home_url(), PHP_URL_HOST);
        $uri = isset($_SERVER['REQUEST_URI'])
            ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI']))
            : '/';

        return new self(esc_url_raw($scheme . '://' . $host . $uri));
    }

    /** @param string[] $parts Subset of scheme, host, port, path, query; empty returns the full URL. */
    public function toString(array $parts = array()): string
    {
        if (!$parts) {
            return $this->url;
        }

        $c = wp_parse_url($this->url);
        $out = '';
        if (in_array('scheme', $parts, true) && !empty($c['scheme'])) {
            $out .= $c['scheme'] . '://';
        }
        if (in_array('host', $parts, true) && !empty($c['host'])) {
            $out .= $c['host'];
        }
        if (in_array('port', $parts, true) && !empty($c['port'])) {
            $out .= ':' . $c['port'];
        }
        if (in_array('path', $parts, true) && isset($c['path'])) {
            $out .= $c['path'];
        }
        if (in_array('query', $parts, true) && !empty($c['query'])) {
            $out .= '?' . $c['query'];
        }

        return $out;
    }
}
