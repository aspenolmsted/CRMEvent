<?php

class smpl_Order_Confirmation
{
    public function getType()
    {
        return 'ev_Registrations';
    }

    public function getBody()
    {
        return '<div style="font-family: DejaVu Sans; color: #1f2937;">
<h1 style="font-size: 24pt; font-weight: normal; color: #111827; margin-bottom: 24px;">Order Confirmation</h1>
<p>Thank you for your order. Your event registration is confirmed.</p>
<table style="width: 100%; border-collapse: collapse; margin-top: 18px;" border="0" cellpadding="8" cellspacing="0">
<tbody>
<tr><td style="width: 35%; border-bottom: 1px solid #d1d5db;"><strong>Confirmation</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_name</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Event</strong></td><td style="border-bottom: 1px solid #d1d5db;">$event_name_name</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Starts</strong></td><td style="border-bottom: 1px solid #d1d5db;">$event_name_date_start</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Timeslot</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_timeslot_display</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Attendee</strong></td><td style="border-bottom: 1px solid #d1d5db;">$contact_name_first_name $contact_name_last_name</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Purchased by</strong></td><td style="border-bottom: 1px solid #d1d5db;">$purchased_by_contact_name_first_name $purchased_by_contact_name_last_name</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Seats</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_assigned_seats_summary</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Ticket type</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_ticket_type_name</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Quantity</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_quantity</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Amount paid</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_amount_paid</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Status</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_registration_status</td></tr>
<tr><td style="border-bottom: 1px solid #d1d5db;"><strong>Transaction</strong></td><td style="border-bottom: 1px solid #d1d5db;">$ev_registrations_transaction_id</td></tr>
</tbody>
</table>
<p style="margin-top: 24px;">Keep this confirmation and your ticket for entry to the event.</p>
</div>';
    }

    public function getHeader()
    {
        return '';
    }

    public function getFooter()
    {
        return '<div style="width: 100%; text-align: center; font-size: 9pt; color: #6b7280;">Confirmation $ev_registrations_name &middot; Page {PAGENO}</div>';
    }
}
