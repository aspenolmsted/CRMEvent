<?php

class smpl_Ticket
{
    public function getType()
    {
        return 'ev_Registrations';
    }

    public function getBody()
    {
        return '<div style="font-family: DejaVu Sans; color: #111827; border: 2px solid #111827; padding: 24px;">
<span style="display: none;">{CRM_EVENT_TICKET_PAGES}</span>
<table style="width: 100%; border-collapse: collapse;" border="0" cellpadding="8" cellspacing="0">
<tbody>
<tr>
<td style="width: 66%; vertical-align: top;">
<div style="font-size: 11pt; letter-spacing: 2px; text-transform: uppercase;">Admit One</div>
<h1 style="font-size: 25pt; margin: 8px 0 18px;">$event_name_name</h1>
<p style="font-size: 12pt; margin: 6px 0;"><strong>Attendee:</strong> $contact_name_first_name $contact_name_last_name</p>
<p style="margin: 6px 0;"><strong>Date:</strong> $event_name_date_start</p>
<p style="margin: 6px 0;"><strong>Timeslot:</strong> $ev_registrations_timeslot_display</p>
<p style="margin: 6px 0;"><strong>Ticket type:</strong> $ev_registrations_ticket_type_name</p>
<p style="margin: 6px 0;"><strong>Seat:</strong> $ev_registrations_ticket_seat_name</p>
<p style="margin: 6px 0;"><strong>Status:</strong> $ev_registrations_registration_status</p>
</td>
<td style="width: 34%; vertical-align: middle; text-align: center; border-left: 1px dashed #6b7280;">
<div style="font-size: 9pt; color: #6b7280; margin-bottom: 10px;">TICKET QR CODE</div>
<div style="font-size: 8pt; word-break: break-all; margin-bottom: 6px;">$ev_registrations_ticket_id</div>
<div style="text-align: center;">$ev_registrations_ticket_barcode</div>
</td>
</tr>
</tbody>
</table>
<div style="border-top: 1px dashed #6b7280; margin-top: 22px; padding-top: 14px; font-size: 9pt;">
<strong>Confirmation:</strong> $ev_registrations_name &nbsp;&nbsp; <strong>Ticket:</strong> $ev_registrations_ticket_number of $ev_registrations_ticket_count
</div>
</div>';
    }

    public function getHeader()
    {
        return '';
    }

    public function getFooter()
    {
        return '<div style="width: 100%; text-align: center; font-size: 8pt; color: #6b7280;">Present the barcode at event check-in. The ticket ID is unique to this seat.</div>';
    }
}
