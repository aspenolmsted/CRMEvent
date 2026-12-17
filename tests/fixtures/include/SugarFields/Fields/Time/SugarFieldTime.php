<?php

class SugarFieldTime
{
    public function save(&$bean, $params, $field, $properties, $prefix = '')
    {
        $bean->$field = $params[$prefix . $field] ?? '';
    }
}
