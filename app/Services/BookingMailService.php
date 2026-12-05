<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use Throwable;

// Person 5: emails about campus-resource bookings (confirmation, 24-hour reminder, reschedule).
// Rule from the plan: booking emails go ONLY to a verified @ashesi.edu.gh address.
final class BookingMailService
{
    // ==========================================
    // VERIFIED ASHESI EMAIL
    // ==========================================

    // Find where to send booking emails: the account email if it is a verified Ashesi one,
    // otherwise a verified Ashesi email the user linked later. null = no safe address.
    private static function getVerifiedAshesiEmail(
        int $userId
    ): ?string {

        $db = Database::connection();

        $stmt = $db->prepare(
            "SELECT email
             FROM users
             WHERE id = ?
             AND account_type = 'ashesi'
             AND status = 'active'
             AND email_verified_at IS NOT NULL"
        );

        // 1st try: the main account email (must be Ashesi, active and verified)
        $stmt->execute([$userId]);

        $email = $stmt->fetchColumn();

        if ($email && self::isAshesiEmail($email)) {   // double-check the domain, not just the account_type column
            return $email;
        }

        $stmt = $db->prepare(
            "SELECT ue.email
             FROM user_emails ue
             INNER JOIN users u ON ue.user_id = u.id
             WHERE ue.user_id = ?
             AND ue.is_ashesi = 1
             AND ue.verified_at IS NOT NULL
             AND u.status = 'active'
             AND u.account_type = 'ashesi'
             ORDER BY ue.verified_at DESC
             LIMIT 1"
        );

        // 2nd try: the newest verified Ashesi email linked to this account
        $stmt->execute([$userId]);

        $email = $stmt->fetchColumn();

        if ($email && self::isAshesiEmail($email)) {
            return $email;
        }

        return null;
    }

    // True if the email ends in @ashesi.edu.gh (or a subdomain), same rule as User::accountTypeFor().
    private static function isAshesiEmail(
        string $email
    ): bool {

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {   // not even a valid email address
            return false;
        }

        $domain = strtolower(
            substr(strrchr($email, '@'), 1)   // text after the last @
        );

        $ashesiDomain = strtolower(
            (string) Env::get(
                'ASHESI_DOMAIN',
                'ashesi.edu.gh'
            )
        );

        return $domain === $ashesiDomain
            || str_ends_with($domain, '.' . $ashesiDomain);
    }

    // ==========================================
    // RETRIEVE BOOKING INFORMATION
    // ==========================================

    // Load everything the email needs about one booking with JOINs:
    // booking -> student (users) -> time slot -> provider -> service.
    // Only confirmed, future bookings of active users count (no emails for past or cancelled ones).
    private static function getBookingDetails(
        int $bookingId
    ): ?array {

        $db = Database::connection();

        $stmt = $db->prepare(
            "SELECT
                b.id AS booking_id,
                b.user_id,
                b.slot_id,
                b.status,
                u.full_name AS student_name,
                t.slot_date,
                t.start_time,
                t.end_time,
                p.name AS provider_name,
                s.name AS service_name

             FROM bookings b

             INNER JOIN users u
                ON b.user_id = u.id

             INNER JOIN time_slots t
                ON b.slot_id = t.id

             INNER JOIN providers p
                ON t.provider_id = p.id

             INNER JOIN resource_services s
                ON p.service_id = s.id

             WHERE b.id = ?
             AND b.status = 'confirmed'
             AND u.status = 'active'
             AND TIMESTAMP(
                 t.slot_date,
                 t.start_time
             ) > UTC_TIMESTAMP()

             LIMIT 1"
        );

        $stmt->execute([$bookingId]);

        return $stmt->fetch() ?: null;   // null = no such upcoming confirmed booking
    }

    // ==========================================
    // HTML ESCAPING AND DATE FORMATTING
    // ==========================================

    // Make text safe to put inside HTML (stops XSS: <script> becomes &lt;script&gt;).
    private static function escapeHtml(
        string $value
    ): string {

        return htmlspecialchars(
            $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    // '2026-12-05' -> 'Saturday, December 5, 2026'
    private static function formatDate(
        string $date
    ): string {

        return date(
            'l, F j, Y',
            strtotime($date)
        );
    }

    // '14:30:00' -> '2:30 PM'
    private static function formatTime(
        string $time
    ): string {

        return date(
            'g:i A',
            strtotime($time)
        );
    }

    // ==========================================
    // BOOKING CONFIRMATION EMAIL
    // ==========================================

    // Called right after a booking is made.
    public static function sendConfirmation(
        int $bookingId
    ): bool {

        return self::sendBookingNotification(
            $bookingId,
            'confirmation'
        );
    }

    // ==========================================
    // APPOINTMENT REMINDER EMAIL
    // ==========================================

    // Called by the reminder script about 24 hours before the appointment.
    public static function sendReminder(
        int $bookingId
    ): bool {

        return self::sendBookingNotification(
            $bookingId,
            'reminder'
        );
    }

    // ==========================================
    // RESCHEDULING CONFIRMATION EMAIL
    // ==========================================

    // Called after a reschedule; shows the old time and the new time.
    public static function sendReschedulingConfirmation(
        int $bookingId,
        array $previousAppointment,
        array $newAppointment
    ): bool {

        return self::sendBookingNotification(
            $bookingId,
            'rescheduling',
            $previousAppointment,
            $newAppointment
        );
    }

    // ==========================================
    // BUILD BOOKING NOTIFICATION
    // ==========================================

    // Shared builder for all 3 emails. $type picks the subject and wording.
    // Returns true/false and never throws, so an email problem never undoes a booking.
    private static function sendBookingNotification(
        int $bookingId,
        string $type,
        ?array $previousAppointment = null,
        ?array $newAppointment = null
    ): bool {

        try {

            $booking = self::getBookingDetails(
                $bookingId
            );

            if (!$booking) {   // cancelled, in the past, or not found: send nothing
                return false;
            }

            // only send to a verified Ashesi address
            $email = self::getVerifiedAshesiEmail(
                (int) $booking['user_id']
            );

            if (!$email) {

                error_log(
                    'BookingMailService: No verified Ashesi '
                    . 'email for booking ' . $bookingId
                );

                return false;
            }

            $name = $booking['student_name'];
            $provider = $booking['provider_name'];
            $service = $booking['service_name'];

            $date = self::formatDate(
                $booking['slot_date']
            );

            $start = self::formatTime(
                $booking['start_time']
            );

            $end = self::formatTime(
                $booking['end_time']
            );

            $previousHtml = '';
            $previousText = '';

            $appointmentLabel = 'Appointment Details';

            // ======================================
            // REMINDER NOTIFICATION
            // ======================================

            if ($type === 'reminder') {   // which email are we writing?

                $subject =
                    'Campus Platform - Appointment Reminder';

                $heading = 'Appointment Reminder';

                $message =
                    'This is a reminder of your upcoming '
                    . 'campus resource appointment.';

            // ======================================
            // RESCHEDULING NOTIFICATION
            // ======================================

            } elseif ($type === 'rescheduling') {

                if (
                    $previousAppointment === null ||
                    $newAppointment === null
                ) {
                    return false;
                }

                foreach (
                    ['slot_id', 'slot_date', 'start_time', 'end_time']
                    as $field
                ) {

                    if (
                        !isset($previousAppointment[$field]) ||
                        !isset($newAppointment[$field])
                    ) {
                        return false;
                    }
                }

                // safety check: the booking must now point at the NEW slot
                // Avoid sending an outdated notification
                // if another rescheduling operation occurred.

                if (
                    (int) $booking['slot_id'] !==
                    (int) $newAppointment['slot_id']
                ) {

                    error_log(
                        'BookingMailService: Booking changed '
                        . 'before notification for booking '
                        . $bookingId
                    );

                    return false;
                }

                $subject =
                    'Campus Platform - Appointment Rescheduled';

                $heading = 'Appointment Rescheduled';

                $message =
                    'Your campus resource appointment '
                    . 'has been successfully rescheduled. '
                    . 'Your original booking reference remains unchanged.';

                $appointmentLabel =
                    'New Appointment Details';

                $oldDate = self::formatDate(
                    $previousAppointment['slot_date']
                );

                $oldStart = self::formatTime(
                    $previousAppointment['start_time']
                );

                $oldEnd = self::formatTime(
                    $previousAppointment['end_time']
                );

                $date = self::formatDate(
                    $newAppointment['slot_date']
                );

                $start = self::formatTime(
                    $newAppointment['start_time']
                );

                $end = self::formatTime(
                    $newAppointment['end_time']
                );

                $safeOldDate = self::escapeHtml($oldDate);
                $safeOldStart = self::escapeHtml($oldStart);
                $safeOldEnd = self::escapeHtml($oldEnd);

                $previousText =
                    "Previous Appointment:\n"
                    . "Date: {$oldDate}\n"
                    . "Time: {$oldStart} - {$oldEnd}\n\n";

                $previousHtml = <<<HTML

<div style="background-color: #fff1f1;
            border-left: 4px solid #982b2b;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 8px;">

    <h3 style="margin-top: 0; color: #982b2b;">
        Previous Appointment
    </h3>

    <p>
        <strong>Date:</strong>
        {$safeOldDate}
    </p>

    <p>
        <strong>Time:</strong>
        {$safeOldStart} - {$safeOldEnd}
    </p>

    <p style="color: #777777; margin-bottom: 0;">
        This appointment time is no longer reserved for you.
    </p>

</div>

HTML;

            // ======================================
            // BOOKING CONFIRMATION
            // ======================================

            } elseif ($type === 'confirmation') {

                $subject =
                    'Campus Platform - Booking Confirmation';

                $heading = 'Appointment Confirmed';

                $message =
                    'Your campus resource appointment '
                    . 'has been successfully booked.';

            } else {

                return false;
            }

            // ======================================
            // PLAIN-TEXT EMAIL
            // ======================================

            // plain-text version for mail apps that don't show HTML
            $text =
                "Hi {$name},\n\n"
                . "{$message}\n\n"
                . "Booking ID: {$bookingId}\n"
                . "Service: {$service}\n"
                . "Provider: {$provider}\n\n"
                . $previousText
                . "{$appointmentLabel}:\n"
                . "Date: {$date}\n"
                . "Time: {$start} - {$end}\n"
                . "Time Zone: GMT / UTC+00:00\n\n"
                . "Visit My Bookings on Campus Platform "
                . "to manage your appointment.\n\n"
                . "Regards,\n"
                . "Campus Platform";

            // ======================================
            // ESCAPE HTML VALUES
            // ======================================

            // every value put into the HTML is escaped first (names could contain < or >)
            $safeName = self::escapeHtml($name);
            $safeService = self::escapeHtml($service);
            $safeProvider = self::escapeHtml($provider);
            $safeDate = self::escapeHtml($date);
            $safeStart = self::escapeHtml($start);
            $safeEnd = self::escapeHtml($end);

            $safeHeading = self::escapeHtml($heading);
            $safeMessage = self::escapeHtml($message);

            $safeAppointmentLabel =
                self::escapeHtml($appointmentLabel);

            // ======================================
            // HTML EMAIL
            // ======================================

            $html = <<<HTML
<!DOCTYPE html>
<html lang="en">

<body style="font-family: Arial, sans-serif;
             background-color: #f4f4f4;
             padding: 24px;
             color: #222222;">

    <div style="max-width: 600px;
                margin: auto;
                background-color: #ffffff;
                border-radius: 12px;
                overflow: hidden;">

        <div style="background-color: #982b2b;
                    color: #ffffff;
                    padding: 24px;">

            <h2 style="margin: 0;">
                Campus Platform
            </h2>

            <p>Campus Resources</p>

        </div>

        <div style="padding: 24px;">

            <h2>{$safeHeading}</h2>

            <p>Hi {$safeName},</p>

            <p>{$safeMessage}</p>

            <div style="background-color: #f5f5f5;
                        padding: 20px;
                        margin-bottom: 20px;
                        border-radius: 8px;">

                <p>
                    <strong>Booking ID:</strong>
                    #{$bookingId}
                </p>

                <p>
                    <strong>Service:</strong>
                    {$safeService}
                </p>

                <p>
                    <strong>Provider:</strong>
                    {$safeProvider}
                </p>

            </div>

            {$previousHtml}

            <div style="background-color: #edf7ef;
                        border-left: 4px solid #32834b;
                        padding: 20px;
                        border-radius: 8px;">

                <h3 style="margin-top: 0; color: #28683b;">
                    {$safeAppointmentLabel}
                </h3>

                <p>
                    <strong>Date:</strong>
                    {$safeDate}
                </p>

                <p>
                    <strong>Time:</strong>
                    {$safeStart} - {$safeEnd}
                </p>

                <p>
                    <strong>Time Zone:</strong>
                    GMT / UTC+00:00
                </p>

                <p style="margin-bottom: 0;">
                    <strong>Status:</strong>
                    Confirmed
                </p>

            </div>

            <p>
                Visit My Bookings on Campus Platform
                to manage your appointment.
            </p>

            <p>
                Regards,<br>
                <strong>Campus Platform</strong>
            </p>

        </div>

        <div style="background-color: #eeeeee;
                    padding: 16px;
                    text-align: center;
                    font-size: 12px;">

            Campus Platform | Campus Resources

        </div>

    </div>

</body>

</html>
HTML;

            // send it (Mailer chooses smtp / brevo / log from .env)
            return self::sendEmail(
                $email,
                $name,
                $subject,
                $html,
                $text
            );

        } catch (Throwable $e) {   // any error: log it and return false instead of crashing the booking

            error_log(
                'BookingMailService error for booking '
                . $bookingId . ': ' . $e->getMessage()
            );

            return false;
        }
    }

    // ==========================================
    // EMAIL DELIVERY (shared Mailer: smtp | brevo | log, chosen in .env)
    // ==========================================

    // One place that actually sends, using the shared Mailer.
    private static function sendEmail(
        string $to,
        string $name,
        string $subject,
        string $html,
        string $text
    ): bool {
        return Mailer::send($to, $name, $subject, $html, $text);
    }
}
