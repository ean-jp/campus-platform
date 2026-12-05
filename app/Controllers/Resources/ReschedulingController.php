<?php

declare(strict_types=1);

namespace App\Controllers\Resources;

use App\Core\Database;
use App\Core\Response;
use App\Core\Csrf;
use App\Models\User;
use App\Services\BookingMailService;
use PDO;
use Throwable;

require_once BASE_PATH . '/app/Core/Session.php';
require_once BASE_PATH . '/app/Middleware/AuthMiddleware.php';

final class ReschedulingController
{
    // ==========================================
    // STUDENT AUTHENTICATION
    // ==========================================

    private static function requireEligibleUser(): int
    {
        $user = \requireAshesi();

        $userId = (int) $user['id'];

        $account = User::findById($userId);

        if (!$account) {
            Response::error('User account not found', 401);
        }

        if (
            $account['account_type'] !== 'ashesi' ||
            $account['status'] !== 'active' ||
            empty($account['email_verified_at'])
        ) {
            Response::error(
                'You are not eligible to reschedule appointments',
                403
            );
        }

        return $userId;
    }

    // ==========================================
    // REQUEST BODY AND CSRF VALIDATION
    // ==========================================

    private static function getProtectedBody(): array
    {
        $body = $_POST;

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (stripos($contentType, 'application/json') !== false) {

            $decoded = json_decode(
                file_get_contents('php://input'),
                true
            );

            if (!is_array($decoded)) {
                Response::error(
                    'Invalid JSON request body',
                    400
                );
            }

            $body = $decoded;
        }

        if (!Csrf::verify($body)) {
            Response::error(
                'Invalid CSRF token',
                403
            );
        }

        return $body;
    }

    // ==========================================
    // VALIDATE IDENTIFIERS
    // ==========================================

    private static function validateId(
        $value,
        string $message
    ): int {

        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$id) {
            Response::error($message, 400);
        }

        return (int) $id;
    }

    // ==========================================
    // ROLLBACK AND RETURN ERROR
    // ==========================================

    private static function reject(
        PDO $db,
        string $message,
        int $status
    ): void {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        Response::error($message, $status);
    }

    // ==========================================
    // RETRIEVE OWNED BOOKING
    // ==========================================

    private static function getOwnedBooking(
        PDO $db,
        int $bookingId,
        int $userId,
        bool $lock = false
    ): ?array {

        $sql = "SELECT
                    b.id AS booking_id,
                    b.user_id,
                    b.slot_id,
                    b.status,

                    t.provider_id,
                    t.slot_date,
                    t.start_time,
                    t.end_time,
                    t.is_booked,

                    p.name AS provider_name,
                    p.is_active AS provider_active,

                    s.id AS service_id,
                    s.name AS service_name,
                    s.is_active AS service_active,

                    CASE
                        WHEN TIMESTAMP(
                            t.slot_date,
                            t.start_time
                        ) > UTC_TIMESTAMP()
                        THEN 1 ELSE 0
                    END AS is_future

                FROM bookings b

                INNER JOIN time_slots t
                    ON b.slot_id = t.id

                INNER JOIN providers p
                    ON t.provider_id = p.id

                INNER JOIN resource_services s
                    ON p.service_id = s.id

                WHERE b.id = ?
                AND b.user_id = ?";

        if ($lock) {
            $sql .= " FOR UPDATE";
        }

        $stmt = $db->prepare($sql);

        $stmt->execute([
            $bookingId,
            $userId
        ]);

        return $stmt->fetch() ?: null;
    }

    // ==========================================
    // RESCHEDULING PAGE
    // ==========================================

    public static function reschedulePage(
        array $params
    ): void {

        $bookingId = self::validateId(
            $params['id'] ?? null,
            'Invalid booking ID'
        );

        $user = \Session::user();

        if (!$user || empty($user['id'])) {

            $next = '/campus-platform-fused/public/resources/bookings/' .
                $bookingId . '/reschedule';

            header(
                'Location: /campus-platform-fused/public/login.html?next=' .
                rawurlencode($next)
            );

            exit;
        }

        $userId = (int) $user['id'];

        $account = User::findById($userId);

        if (
            !$account ||
            $account['status'] !== 'active' ||
            $account['account_type'] !== 'ashesi' ||
            empty($account['email_verified_at'])
        ) {

            http_response_code(403);

            echo 'You are not eligible to reschedule appointments.';

            return;
        }

        $db = Database::connection();

        $booking = self::getOwnedBooking(
            $db,
            $bookingId,
            $userId
        );

        if (!$booking) {

            http_response_code(404);

            echo 'Booking not found.';

            return;
        }

        if (
            $booking['status'] !== 'confirmed' ||
            (int) $booking['is_future'] !== 1 ||
            (int) $booking['is_booked'] !== 1 ||
            (int) $booking['provider_active'] !== 1 ||
            (int) $booking['service_active'] !== 1
        ) {

            http_response_code(409);

            echo 'This appointment cannot be rescheduled.';

            return;
        }

        $csrfToken = Csrf::token();

        header('Cache-Control: no-store');

        require BASE_PATH .
            '/app/Views/Resources/reschedule.php';
    }

    // ==========================================
    // RESCHEDULE APPOINTMENT
    // ==========================================

    public static function reschedule(
        array $params
    ): void {

        $userId = self::requireEligibleUser();

        $body = self::getProtectedBody();

        $bookingId = self::validateId(
            $params['id'] ?? null,
            'Invalid booking ID'
        );

        $newSlotId = self::validateId(
            $body['new_slot_id'] ?? null,
            'Invalid new appointment slot ID'
        );

        $expectedSlotId = self::validateId(
            $body['current_slot_id'] ?? null,
            'Invalid current appointment slot ID'
        );

        $db = Database::connection();

        try {

            $db->beginTransaction();

            // Identify the original provider.

            $original = self::getOwnedBooking(
                $db,
                $bookingId,
                $userId
            );

            if (!$original) {

                self::reject(
                    $db,
                    'Booking not found',
                    404
                );
            }

            $providerId = (int) $original['provider_id'];

            // Lock the provider profile before changing slots.

            $stmt = $db->prepare(
                "SELECT p.id

                 FROM providers p

                 INNER JOIN resource_services s
                     ON p.service_id = s.id

                 WHERE p.id = ?
                 AND p.is_active = 1
                 AND s.is_active = 1

                 FOR UPDATE"
            );

            $stmt->execute([$providerId]);

            if ($stmt->fetchColumn() === false) {

                self::reject(
                    $db,
                    'The provider is no longer available',
                    409
                );
            }

            // Lock and recheck the original booking.

            $booking = self::getOwnedBooking(
                $db,
                $bookingId,
                $userId,
                true
            );

            if (!$booking) {

                self::reject(
                    $db,
                    'Booking not found',
                    404
                );
            }

            if ($booking['status'] !== 'confirmed') {

                self::reject(
                    $db,
                    'Only confirmed appointments can be rescheduled',
                    409
                );
            }

            if ((int) $booking['is_future'] !== 1) {

                self::reject(
                    $db,
                    'Past or ongoing appointments cannot be rescheduled',
                    409
                );
            }

            if (
                (int) $booking['provider_id'] !== $providerId ||
                (int) $booking['is_booked'] !== 1
            ) {

                self::reject(
                    $db,
                    'The original appointment is no longer valid',
                    409
                );
            }

            $oldSlotId = (int) $booking['slot_id'];

            // Reject requests submitted from outdated pages.

            if ($oldSlotId !== $expectedSlotId) {

                self::reject(
                    $db,
                    'Your appointment has changed. Refresh the page.',
                    409
                );
            }

            if ($oldSlotId === $newSlotId) {

                self::reject(
                    $db,
                    'Please select a different appointment time',
                    400
                );
            }

            // Lock the requested new appointment slot.

            $stmt = $db->prepare(
                "SELECT
                    id,
                    provider_id,
                    slot_date,
                    start_time,
                    end_time,
                    is_booked,

                    CASE
                        WHEN TIMESTAMP(
                            slot_date,
                            start_time
                        ) > UTC_TIMESTAMP()
                        THEN 1 ELSE 0
                    END AS is_future

                 FROM time_slots

                 WHERE id = ?

                 FOR UPDATE"
            );

            $stmt->execute([$newSlotId]);

            $newSlot = $stmt->fetch();

            if (!$newSlot) {

                self::reject(
                    $db,
                    'Appointment slot not found',
                    404
                );
            }

            // Preserve the original service and provider.

            if (
                (int) $newSlot['provider_id'] !==
                $providerId
            ) {

                self::reject(
                    $db,
                    'Please select a slot with the same provider',
                    400
                );
            }

            if (
                (int) $newSlot['is_booked'] !== 0 ||
                (int) $newSlot['is_future'] !== 1
            ) {

                self::reject(
                    $db,
                    'The selected appointment is no longer available',
                    409
                );
            }

            // ==========================================
            // RESERVE THE NEW APPOINTMENT SLOT
            // ==========================================

            $stmt = $db->prepare(
                "UPDATE time_slots

                 SET is_booked = 1

                 WHERE id = ?
                 AND provider_id = ?
                 AND is_booked = 0
                 AND TIMESTAMP(
                     slot_date,
                     start_time
                 ) > UTC_TIMESTAMP()"
            );

            $stmt->execute([
                $newSlotId,
                $providerId
            ]);

            if ($stmt->rowCount() !== 1) {

                self::reject(
                    $db,
                    'The selected appointment is no longer available',
                    409
                );
            }

            // ==========================================
            // UPDATE THE EXISTING BOOKING
            // ==========================================

            $stmt = $db->prepare(
                "UPDATE bookings b

                 INNER JOIN time_slots t
                     ON b.slot_id = t.id

                 SET b.slot_id = ?,
                     b.reminder_sent_at = NULL

                 WHERE b.id = ?
                 AND b.user_id = ?
                 AND b.slot_id = ?
                 AND b.status = 'confirmed'
                 AND TIMESTAMP(
                     t.slot_date,
                     t.start_time
                 ) > UTC_TIMESTAMP()"
            );

            $stmt->execute([
                $newSlotId,
                $bookingId,
                $userId,
                $oldSlotId
            ]);

            if ($stmt->rowCount() !== 1) {

                self::reject(
                    $db,
                    'The original appointment can no longer be rescheduled',
                    409
                );
            }

            // ==========================================
            // RELEASE THE ORIGINAL APPOINTMENT SLOT
            // ==========================================

            $stmt = $db->prepare(
                "UPDATE time_slots

                 SET is_booked = 0

                 WHERE id = ?
                 AND provider_id = ?
                 AND is_booked = 1"
            );

            $stmt->execute([
                $oldSlotId,
                $providerId
            ]);

            if ($stmt->rowCount() !== 1) {

                throw new \RuntimeException(
                    'Unable to release original appointment slot'
                );
            }

            // Commit all three changes together.

            $db->commit();

        } catch (Throwable $e) {

            if ($db->inTransaction()) {
                $db->rollBack();
            }

            error_log(
                'Appointment rescheduling failed: ' .
                $e->getMessage()
            );

            // Concurrent database operations may require a retry.

            if (
                $e instanceof \PDOException &&
                (
                    (string) $e->getCode() === '40001' ||
                    in_array(
                        (int) ($e->errorInfo[1] ?? 0),
                        [1205, 1213],
                        true
                    )
                )
            ) {

                Response::error(
                    'Another appointment operation is in progress. Please refresh and try again.',
                    409
                );
            }

            Response::error(
                'Unable to reschedule appointment',
                500
            );

            return;
        }

        // ==========================================
        // PREPARE PREVIOUS AND NEW APPOINTMENT DATA
        // ==========================================

        $previousAppointment = [

            'slot_id' => $oldSlotId,

            'slot_date' =>
                $booking['slot_date'],

            'start_time' =>
                $booking['start_time'],

            'end_time' =>
                $booking['end_time']
        ];

        $newAppointment = [

            'slot_id' => $newSlotId,

            'slot_date' =>
                $newSlot['slot_date'],

            'start_time' =>
                $newSlot['start_time'],

            'end_time' =>
                $newSlot['end_time']
        ];

        // ==========================================
        // SEND RESCHEDULING CONFIRMATION EMAIL
        // ==========================================

        $emailSent = false;

        try {

            $emailSent =
                BookingMailService::sendReschedulingConfirmation(
                    $bookingId,
                    $previousAppointment,
                    $newAppointment
                );

            if (!$emailSent) {

                error_log(
                    'Rescheduling confirmation email was not sent '
                    . 'for booking ' . $bookingId
                );
            }

        } catch (Throwable $e) {

            // Email failure must not invalidate a successful
            // appointment rescheduling operation.

            error_log(
                'Rescheduling email failed for booking '
                . $bookingId . ': ' . $e->getMessage()
            );

            $emailSent = false;
        }

        // ==========================================
        // SUCCESS RESPONSE
        // ==========================================

        Response::success([

            'message' =>
                'Appointment rescheduled successfully',

            'booking_id' => $bookingId,

            'status' => 'confirmed',

            'provider_id' => $providerId,

            'provider_name' =>
                $booking['provider_name'],

            'service_name' =>
                $booking['service_name'],

            'previous_appointment' =>
                $previousAppointment,

            'new_appointment' =>
                $newAppointment,

            'reminder_reset' => true,

            'email_sent' => $emailSent

        ], 200);
    }
}