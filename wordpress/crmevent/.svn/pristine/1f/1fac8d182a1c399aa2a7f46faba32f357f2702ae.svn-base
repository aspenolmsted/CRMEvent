<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

/**
 * Read-only settings bag exposing get($key, $default), the shape expected by SuiteCrmClient and the payment service.
 */
class Params
{
    private array $data;

    public function __construct(array $data = array())
    {
        $this->data = $data;
    }

    public function get(string $key, $default = null)
    {
        return (isset($this->data[$key]) && $this->data[$key] !== '') ? $this->data[$key] : $default;
    }
}
