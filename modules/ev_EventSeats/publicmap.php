<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

@ini_set('display_errors', '0');
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$eventId = isset($_GET['event_id']) ? preg_replace('/[^a-zA-Z0-9\-]/', '', (string) $_GET['event_id']) : '';
if ($eventId === '') {
    http_response_code(400);
    echo json_encode(array('error' => 'Missing event_id parameter.'));
    exit;
}

$db = DBManagerFactory::getInstance();
$escapedEventId = $db->quote($eventId);

$eventBean = BeanFactory::newBean('FP_events');
$programBean = BeanFactory::newBean('ev_Programs');
$venueBean = BeanFactory::newBean('ev_Venues');
$vsBean    = BeanFactory::newBean('ev_VenueSeats');
$esBean    = BeanFactory::newBean('ev_EventSeats');
$ttBean    = BeanFactory::newBean('ev_TicketTypes');

$eventTable = $eventBean ? $eventBean->table_name : 'fp_events';
$programTable = $programBean ? $programBean->table_name : 'ev_programs';
$venueTable = $venueBean ? $venueBean->table_name : 'ev_venues';
$vsTable    = $vsBean ? $vsBean->table_name : 'ev_venue_seats';
$esTable    = $esBean ? $esBean->table_name : 'ev_event_seats';
$ttTable    = $ttBean ? $ttBean->table_name : 'ev_ticket_types';

$tableCheckRes = $db->query("SHOW TABLES LIKE '" . $db->quote($eventTable . '_cstm') . "'");
$hasEventCstm  = ($tableCheckRes && $db->fetchByAssoc($tableCheckRes)) ? true : false;

$eventCols = array();
$colRes = $db->query("SHOW COLUMNS FROM `{$eventTable}`");
if ($colRes) {
    while ($colRow = $db->fetchByAssoc($colRes)) {
        if (!empty($colRow['Field'])) {
            $eventCols[$colRow['Field']] = true;
        }
    }
}

if ($hasEventCstm) {
    $eventSql = "
        SELECT
            e.id,
            e.name,
            e.date_start,
            e.date_end,
            e.description,
            ec.program_id_c,
            ec.venue_id_c,
            ec.capacity_c,
            ec.seats_remaining_c,
            ec.is_public_c
        FROM `{$eventTable}` e
        LEFT JOIN `{$eventTable}_cstm` ec ON ec.id_c = e.id
        WHERE e.id = '{$escapedEventId}'
          AND e.deleted = 0
        LIMIT 1
    ";
} else {
    $venueColExpr = isset($eventCols['venue_id_c'])
        ? 'e.venue_id_c'
        : (isset($eventCols['venue_id']) ? 'e.venue_id' : "''");
    $capColExpr = isset($eventCols['capacity_c']) ? 'e.capacity_c' : '0';
    $remColExpr = isset($eventCols['seats_remaining_c']) ? 'e.seats_remaining_c' : '0';
    $pubColExpr = isset($eventCols['is_public_c']) ? 'e.is_public_c' : "'1'";
    $programColExpr = isset($eventCols['program_id_c']) ? 'e.program_id_c' : "''";

    $eventSql = "
        SELECT
            e.id,
            e.name,
            e.date_start,
            e.date_end,
            e.description,
            {$programColExpr} AS program_id_c,
            {$venueColExpr} AS venue_id_c,
            {$capColExpr} AS capacity_c,
            {$remColExpr} AS seats_remaining_c,
            {$pubColExpr} AS is_public_c
        FROM `{$eventTable}` e
        WHERE e.id = '{$escapedEventId}'
          AND e.deleted = 0
        LIMIT 1
    ";
}

$eventRes = $db->query($eventSql);
$eventRow = $eventRes ? $db->fetchByAssoc($eventRes) : null;

if (!$eventRow) {
    http_response_code(404);
    echo json_encode(array('error' => 'Event not found.'));
    exit;
}

$isPublic = isset($eventRow['is_public_c']) ? (string) $eventRow['is_public_c'] : '';
if ($isPublic !== '' && $isPublic !== '1') {
    http_response_code(403);
    echo json_encode(array('error' => 'Event is not open for public registration.'));
    exit;
}

// Resolve venue_id even when fp_events_cstm does not exist
$venueId = trim((string) ($eventRow['venue_id_c'] ?? ''));

// Check Studio relationship join tables if venue_id is still empty
if ($venueId === '') {
    $relCandidates = array(
        'ev_venues_fp_events_1_c' => array('venue_col' => 'ev_venues_fp_events_1ev_venues_ida', 'event_col' => 'ev_venues_fp_events_1fp_events_idb'),
        'fp_events_ev_venues_1_c' => array('venue_col' => 'fp_events_ev_venues_1ev_venues_idb', 'event_col' => 'fp_events_ev_venues_1fp_events_ida'),
        'ev_venues_fp_events_c'   => array('venue_col' => 'ev_venues_fp_eventsev_venues_ida',   'event_col' => 'ev_venues_fp_eventsfp_events_idb'),
    );
    foreach ($relCandidates as $relTable => $cols) {
        $relCheck = $db->query("SHOW TABLES LIKE '" . $db->quote($relTable) . "'");
        if ($relCheck && $db->fetchByAssoc($relCheck)) {
            $relRes = $db->query(
                "SELECT `{$cols['venue_col']}` AS venue_id
                 FROM `{$relTable}`
                 WHERE `{$cols['event_col']}` = '{$escapedEventId}'
                   AND deleted = 0
                 LIMIT 1"
            );
            if ($relRes && ($relRow = $db->fetchByAssoc($relRes)) && !empty($relRow['venue_id'])) {
                $venueId = (string) $relRow['venue_id'];
                break;
            }
        }
    }
}

// Fallback: derive venue_id directly from ev_event_seats -> ev_venue_seats
if ($venueId === '') {
    $seatVenueRes = $db->query(
        "SELECT vs.venue_id
         FROM `{$esTable}` es
         INNER JOIN `{$vsTable}` vs ON vs.id = es.venue_seat_id AND vs.deleted = 0
         WHERE es.event_id = '{$escapedEventId}'
           AND es.deleted = 0
           AND vs.venue_id IS NOT NULL
           AND vs.venue_id <> ''
         LIMIT 1"
    );
    if ($seatVenueRes && ($svRow = $db->fetchByAssoc($seatVenueRes))) {
        $venueId = (string) $svRow['venue_id'];
    }
}

$eventRow['venue_id_c'] = $venueId;

$eventRow['program_id_c'] = trim((string) ($eventRow['program_id_c'] ?? ''));
$eventRow['program_name_c'] = '';
if ($eventRow['program_id_c'] !== '') {
    $escapedProgramId = $db->quote($eventRow['program_id_c']);
    $programRes = $db->query(
        "SELECT name
         FROM `{$programTable}`
         WHERE id = '{$escapedProgramId}'
           AND deleted = 0
         LIMIT 1"
    );
    if ($programRes && ($programRow = $db->fetchByAssoc($programRes))) {
        $eventRow['program_name_c'] = (string) ($programRow['name'] ?? '');
    }
}

// Load Venue name and layout_json from ev_venues
$venueName = '';
$layout    = array('items' => array());

if ($venueId !== '') {
    $escapedVenueId = $db->quote($venueId);
    $venueRes = $db->query(
        "SELECT name, layout_json
         FROM `{$venueTable}`
         WHERE id = '{$escapedVenueId}'
           AND deleted = 0
         LIMIT 1"
    );
    if ($venueRes && ($venueRow = $db->fetchByAssoc($venueRes))) {
        $venueName = (string) ($venueRow['name'] ?? '');
        if (!empty($venueRow['layout_json'])) {
            $rawLayout     = html_entity_decode((string) $venueRow['layout_json'], ENT_QUOTES, 'UTF-8');
            $decodedLayout = json_decode($rawLayout, true);
            if (is_array($decodedLayout)) {
                $layout = $decodedLayout;
            }
        }
    }
}

// 2. Fetch all EventSeats + VenueSeats coordinates in one JOIN
$seatsSql = "
    SELECT
        es.id,
        es.name,
        es.venue_seat_id,
        es.section_name,
        es.seat_status,
        COALESCE(vs.pos_x, 0) AS pos_x,
        COALESCE(vs.pos_y, 0) AS pos_y,
        COALESCE(NULLIF(vs.seat_type, ''), 'Standard') AS seat_type
    FROM `{$esTable}` es
    LEFT JOIN `{$vsTable}` vs ON vs.id = es.venue_seat_id AND vs.deleted = 0
    WHERE es.event_id = '{$escapedEventId}'
      AND es.deleted = 0
";

$seatsRes = $db->query($seatsSql);
$seats = array();
if ($seatsRes) {
    while ($row = $db->fetchByAssoc($seatsRes)) {
        $row['pos_x'] = (int) $row['pos_x'];
        $row['pos_y'] = (int) $row['pos_y'];
        $seats[] = $row;
    }
}

usort($seats, static function (array $a, array $b): int {
    return strnatcmp((string) $a['name'], (string) $b['name']);
});

// 3. Fetch Active Ticket Types for this Event
require_once 'modules/ev_TicketTypes/CRMEventTicketTypePricing.php';
$ttSql = "
    SELECT
        tt.id,
        tt.name,
        tt.price,
        tt.seat_type,
        tt.seat_type_prices,
        ett.quantity_available,
        ett.quantity_sold,
        tt.description,
        tt.available_single,
        tt.available_package
    FROM `{$ttTable}` tt
    INNER JOIN ev_event_ticket_types ett ON ett.ticket_type_id = tt.id AND ett.deleted = 0
    WHERE ett.event_id = '{$escapedEventId}'
      AND tt.status = 'Active'
      AND tt.deleted = 0
    ORDER BY tt.price ASC
";

$ttRes = $db->query($ttSql);
$ticketTypes = array();
if ($ttRes) {
    while ($row = $db->fetchByAssoc($ttRes)) {
        try {
            $row['seat_type_prices'] = (object) CRMEventTicketTypePricing::prices($row);
        } catch (InvalidArgumentException $e) {
            http_response_code(500);
            echo json_encode(array('error' => 'Invalid ticket type pricing.'));
            exit;
        }
        $row['price'] = (float) $row['price'];
        $row['seat_type'] = trim((string) ($row['seat_type'] ?? '')) ?: 'Standard';
        $row['available_single'] = ($row['available_single'] ?? '1') === '0' ? 0 : 1;
        $row['available_package'] = ($row['available_package'] ?? '1') === '0' ? 0 : 1;
        $ticketTypes[] = $row;
    }
}

require_once 'modules/ev_PackageSubscriptions/CRMEventFees.php';
require_once 'modules/ev_Registrations/CRMEventTimeslots.php';

try {
    $feeSettings = CRMEventFees::settings();
    $feeEvent = BeanFactory::getBean('FP_events', $eventId);
    if (!$feeEvent || empty($feeEvent->id)) {
        throw new RuntimeException('Unable to load event fee settings.');
    }
    $eventRow['timeslot_enabled_c'] = CRMEventTimeslots::isEnabled($feeEvent) ? 1 : 0;
    if ($eventRow['timeslot_enabled_c'] && !empty($seats)) {
        throw new RuntimeException('Timeslots are available only for general admission events.');
    }
    $timeslots = CRMEventTimeslots::slots($feeEvent);
} catch (RuntimeException $e) {
    http_response_code(500);
    echo json_encode(array('error' => $e->getMessage()));
    exit;
}

echo json_encode(array(
    'event'        => $eventRow,
    'venue_name'   => $venueName,
    'layout'       => $layout,
    'seats'        => $seats,
    'ticket_types' => $ticketTypes,
    'timeslots'    => $timeslots,
    'fee_settings' => CRMEventFees::forPurchase($feeSettings, 'single', !empty($feeEvent->exclude_fees_c)),
    'package_fee_settings' => CRMEventFees::forPurchase($feeSettings, 'package'),
));
exit;