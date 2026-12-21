<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Route
{
    /** Translates Joomla-style "index.php?option=...&view=..." links into URLs of the CRMEvent page (or the WP login). */
    public static function _(string $url): string
    {
        $query = array();
        $pos = strpos($url, '?');
        if ($pos !== false) {
            parse_str(html_entity_decode(substr($url, $pos + 1)), $query);
        }

        if (($query['option'] ?? '') === 'com_users') {
            $return = isset($query['return']) ? base64_decode((string) $query['return'], true) : '';

            return wp_login_url($return ? esc_url_raw($return) : '');
        }

        return add_query_arg(array_map('rawurlencode', $query), self::pageUrl());
    }

    public static function pageUrl(): string
    {
        $post = is_singular() ? get_post() : null;
        if ($post && has_shortcode((string) $post->post_content, 'crmevent')) {
            $permalink = get_permalink($post);
            if ($permalink) {
                return $permalink;
            }
        }

        $pageId = (int) ComponentHelper::getParams()->get('page_id', 0);
        $permalink = $pageId ? get_permalink($pageId) : false;

        return $permalink ? $permalink : home_url('/');
    }
}
