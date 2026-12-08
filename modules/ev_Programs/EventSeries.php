<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

class EventSeries
{
    public static function build($startDate, $endDate, $startTime, $endTime, DateTimeZone $timezone): array
    {
        $utc = new DateTimeZone('UTC');
        $first = DateTime::createFromFormat('!Y-m-d', $startDate, $utc);
        $last = DateTime::createFromFormat('!Y-m-d', $endDate, $utc);
        if (!$first || !$last || $first->format('Y-m-d') !== $startDate
            || $last->format('Y-m-d') !== $endDate || $last < $first) {
            throw new InvalidArgumentException('LBL_SERIES_INVALID_DATE');
        }
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $startTime)
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $endTime)
            || $endTime <= $startTime) {
            throw new InvalidArgumentException('LBL_SERIES_INVALID_TIME');
        }

        $events = [];
        for ($date = clone $first; $date <= $last; $date->modify('+1 day')) {
            $day = $date->format('Y-m-d');
            $start = DateTime::createFromFormat('!Y-m-d H:i', $day . ' ' . $startTime, $timezone);
            $end = DateTime::createFromFormat('!Y-m-d H:i', $day . ' ' . $endTime, $timezone);
            if (!$start || !$end || $start->format('Y-m-d H:i') !== $day . ' ' . $startTime
                || $end->format('Y-m-d H:i') !== $day . ' ' . $endTime || $end <= $start) {
                throw new InvalidArgumentException('LBL_SERIES_INVALID_LOCAL_TIME');
            }
            $events[] = ['date' => $day, 'start' => $start, 'end' => $end];
        }

        return $events;
    }
}
