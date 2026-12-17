<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class CRMEventTicketTypePricing
{
    public static function install(): void
    {
        $db = DBManagerFactory::getInstance();
        $column = $db->query("SHOW COLUMNS FROM `ev_ticket_types` WHERE Field = 'seat_type_prices'");
        if (!$column) {
            throw new RuntimeException('Unable to inspect ticket type pricing schema.');
        }
        if ($db->fetchByAssoc($column)) {
            return;
        }
        if (!$db->query('ALTER TABLE `ev_ticket_types` ADD COLUMN `seat_type_prices` TEXT NULL')) {
            throw new RuntimeException('Unable to add ticket type pricing.');
        }
    }

    public static function prices($ticketType): array
    {
        if (!is_array($ticketType) && !is_object($ticketType)) {
            throw new InvalidArgumentException('Invalid ticket type.');
        }
        $get = static function ($name) use ($ticketType) {
            return is_array($ticketType) ? ($ticketType[$name] ?? null) : ($ticketType->$name ?? null);
        };
        $raw = $get('seat_type_prices');
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            $seatType = trim((string) ($get('seat_type') ?? '')) ?: 'Standard';
            $price = $get('price');
            $price = ($price === null || $price === '') ? 0 : $price;
            if (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) {
                throw new InvalidArgumentException('Invalid legacy ticket price.');
            }
            return [$seatType => (float) $price];
        }
        if (!is_string($raw)) {
            throw new InvalidArgumentException('Seat type prices must be a JSON object.');
        }
        $decoded = json_decode($raw);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $decoded = json_decode(html_entity_decode($raw, ENT_QUOTES, 'UTF-8'));
        }
        if (json_last_error() !== JSON_ERROR_NONE || !is_object($decoded)) {
            throw new InvalidArgumentException('Seat type prices must be a JSON object.');
        }
        $prices = [];
        foreach ($decoded as $seatType => $price) {
            if (trim((string) $seatType) === '' || (!is_int($price) && !is_float($price))
                || !is_finite((float) $price) || $price < 0) {
                throw new InvalidArgumentException('Seat type prices must contain non-negative finite numbers.');
            }
            $prices[$seatType] = (float) $price;
        }
        return $prices;
    }
}
