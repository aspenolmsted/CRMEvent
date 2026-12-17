(function (global) {
    'use strict';

    function eventLabel(event) {
        return String(event.event_name || (event.event && event.event.name) || event.event_id || 'Event');
    }

    function plan(options) {
        var sourceTypeId = String(options.sourceTicketTypeId || '');
        var targets = Array.isArray(options.targets) ? options.targets : [];
        var picks = [];
        var conflicts = [];
        var sourceSeat = options.sourceSeat || {};
        var sourceX = Number(sourceSeat.pos_x || 0);
        var sourceY = Number(sourceSeat.pos_y || 0);
        if (!sourceTypeId) {
            return {valid: false, picks: [], conflicts: ['Choose an active ticket type before selecting seats.']};
        }

        targets.forEach(function (event) {
            var eventId = String(options.getEventId(event));
            var matchingSeats = (options.getSeats(event) || []).filter(function (seat) {
                return Number(seat.pos_x || 0) === sourceX && Number(seat.pos_y || 0) === sourceY;
            });
            if (matchingSeats.length !== 1) {
                conflicts.push(eventLabel(event) + (matchingSeats.length ? ': the matching seat is ambiguous.' : ': no matching seat is available.'));
                return;
            }

            var seat = matchingSeats[0];
            var seatId = String(seat.id);
            if (seat.seat_status !== 'Available') {
                conflicts.push(eventLabel(event) + ': the matching seat is no longer available.');
                return;
            }

            var targetType = (options.getTicketTypes(event) || []).filter(function (type) {
                return String(type.id) === sourceTypeId;
            })[0];
            var seatType = String(seat.seat_type || 'Standard');
            if (!targetType || options.getTicketTypeSeatPrice(targetType, seatType) === null) {
                conflicts.push(eventLabel(event) + ': the source ticket type is missing or incompatible with ' + seatType + ' seats.');
                return;
            }

            var assignedTypeId = String(options.getAssignedTypeId(eventId, seatId) || '');
            if (assignedTypeId && assignedTypeId !== sourceTypeId) {
                conflicts.push(eventLabel(event) + ': the matching seat already has a different ticket type selected.');
                return;
            }

            picks.push({event: event, eventId: eventId, seat: seat, seatId: seatId, ticketTypeId: sourceTypeId});
        });

        return {valid: conflicts.length === 0 && picks.length === targets.length, picks: picks, conflicts: conflicts};
    }

    global.CRMEventPackageOverlay = {plan: plan};
}(window));
