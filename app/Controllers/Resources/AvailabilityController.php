<?php

declare(strict_types=1);

namespace App\Controllers\Resources;

use App\Core\Database;
use App\Core\Response;
use App\Core\Csrf;
use App\Models\User;
use DateTimeImmutable;
use PDO;
use Throwable;

require_once BASE_PATH . '/app/Core/Session.php';
require_once BASE_PATH . '/app/Middleware/AuthMiddleware.php';

// Person 5: providers publish the time slots students can book (one at a time, or a whole month at once).
// A provider can only add or remove slots for their OWN provider profile, and slots may never overlap.
final class AvailabilityController
{
    private const MAX_BULK_SLOTS = 3000;   // safety limit for one bulk request

    // ==========================================
    // PROVIDER AUTHENTICATION
    // ==========================================

    // Only accounts linked to an active provider (403 otherwise).
    private static function requireEligibleProvider(): int
    {
        $user = \requireProvider();

        $userId = (int) $user['id'];

        $account = User::findById($userId);

        if (!$account ||
            $account['status'] !== 'active' ||
            $account['role'] === 'admin' ||
            empty($account['email_verified_at'])) {

            Response::error('Provider access only', 403);
        }

        return $userId;
    }

    // ==========================================
    // REQUEST BODY AND CSRF PROTECTION
    // ==========================================

    // Read the JSON/form body and check the CSRF token.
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
    // VALIDATE POSITIVE INTEGER ID
    // ==========================================

    // A positive whole number, or 400.
    private static function validateId($value): int
    {
        $id = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$id) {

            Response::error(
                'Invalid identifier',
                400
            );
        }

        return (int) $id;
    }

    // ==========================================
    // VALIDATE APPOINTMENT DATE
    // ==========================================

    // True only for a real calendar date in YYYY-MM-DD form (2026-02-30 is rejected).
    private static function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        return $parsed !== false &&   // formatting it back must give the same text, otherwise PHP 'rolled over' an impossible date
            $parsed->format('Y-m-d') === $date;
    }

    // ==========================================
    // VALIDATE APPOINTMENT TIME
    // ==========================================

    // '09:30' or '09:30:00' -> '09:30:00'; anything else -> null
    private static function normalizeTime(string $time): ?string
    {
        if (preg_match(
            '/^(?:[01]\d|2[0-3]):[0-5]\d$/D',
            $time
        )) {

            return $time . ':00';
        }

        if (preg_match(
            '/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',
            $time
        )) {

            return $time;
        }

        return null;
    }

    // ==========================================
    // VALIDATE SLOT DATA
    // ==========================================

    // Check one slot: real date, real times, and the end is after the start.
    private static function validateSlot(array $slot): array
    {
        if (!isset(
            $slot['slot_date'],
            $slot['start_time'],
            $slot['end_time']
        ) ||
            !is_string($slot['slot_date']) ||
            !is_string($slot['start_time']) ||
            !is_string($slot['end_time'])) {

            Response::error(
                'Date, start time and end time are required',
                400
            );
        }

        $date = trim($slot['slot_date']);

        $startTime = self::normalizeTime(
            trim($slot['start_time'])
        );

        $endTime = self::normalizeTime(
            trim($slot['end_time'])
        );

        if (!self::validDate($date) ||
            $startTime === null ||
            $endTime === null) {

            Response::error(
                'Invalid appointment date or time',
                400
            );
        }

        if ($endTime <= $startTime) {   // 'HH:MM:SS' strings compare correctly as text

            Response::error(
                'End time must be after start time',
                400
            );
        }

        return [
            'slot_date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime
        ];
    }

    // ==========================================
    // LOCK OWNED PROVIDER PROFILE
    // ==========================================

    // True if this provider profile belongs to this login and is active. FOR UPDATE locks it so two
    // requests for the same provider run one after the other (stops two overlapping slots sneaking in).
    private static function lockProvider(
        PDO $db,
        int $providerId,
        int $userId
    ): bool {

        $stmt = $db->prepare(
            "SELECT p.id

             FROM providers p

             INNER JOIN resource_services s
                 ON p.service_id = s.id

             WHERE p.id = ?
             AND p.user_id = ?
             AND p.is_active = 1
             AND s.is_active = 1

             FOR UPDATE"
        );

        $stmt->execute([
            $providerId,
            $userId
        ]);

        return $stmt->fetchColumn() !== false;
    }

    // ==========================================
    // CHECK WHETHER SLOT IS IN THE FUTURE
    // ==========================================

    // Ask MySQL whether date + start time is after now (one clock for everything).
    private static function isFutureSlot(
        PDO $db,
        string $date,
        string $startTime
    ): bool {

        $stmt = $db->prepare(
            "SELECT TIMESTAMP(?, ?) > UTC_TIMESTAMP()"
        );

        $stmt->execute([
            $date,
            $startTime
        ]);

        return (int) $stmt->fetchColumn() === 1;
    }

    // ==========================================
    // CHECK FOR OVERLAPPING APPOINTMENTS
    // ==========================================

    // Two time ranges overlap when: existing start < new end AND existing end > new start.
    private static function hasOverlap(
        PDO $db,
        int $providerId,
        string $date,
        string $startTime,
        string $endTime
    ): bool {

        $stmt = $db->prepare(
            "SELECT id

             FROM time_slots

             WHERE provider_id = ?
             AND slot_date = ?
             AND start_time < ?
             AND end_time > ?

             LIMIT 1

             FOR UPDATE"
        );

        $stmt->execute([
            $providerId,
            $date,
            $endTime,
            $startTime
        ]);

        return $stmt->fetchColumn() !== false;
    }

    // ==========================================
    // INSERT APPOINTMENT SLOT
    // ==========================================

    // Save one free slot (is_booked = 0) and return its id.
    private static function insertSlot(
        PDO $db,
        int $providerId,
        string $date,
        string $startTime,
        string $endTime
    ): int {

        $stmt = $db->prepare(
            "INSERT INTO time_slots (
                provider_id,
                slot_date,
                start_time,
                end_time,
                is_booked
            )

            VALUES (?, ?, ?, ?, 0)"
        );

        $stmt->execute([
            $providerId,
            $date,
            $startTime,
            $endTime
        ]);

        return (int) $db->lastInsertId();
    }

    // ==========================================
    // CREATE INDIVIDUAL APPOINTMENT SLOT
    // ==========================================

    // POST /api/v1/resources/provider/slots: add ONE slot.
    public static function create(array $params): void
    {
        $userId = self::requireEligibleProvider();

        $body = self::getProtectedBody();

        $providerId = self::validateId(
            $body['provider_id'] ?? null
        );

        $slot = self::validateSlot($body);

        $date = $slot['slot_date'];

        $startTime = $slot['start_time'];

        $endTime = $slot['end_time'];

        $db = Database::connection();

        try {

            $db->beginTransaction();   // check + insert happen as one unit

            if (!self::lockProvider(
                $db,
                $providerId,
                $userId
            )) {

                $db->rollBack();

                Response::error(
                    'Provider profile not found',
                    404
                );
            }

            if (!self::isFutureSlot(
                $db,
                $date,
                $startTime
            )) {

                $db->rollBack();

                Response::error(
                    'Appointment must be scheduled in the future',
                    400
                );
            }

            if (self::hasOverlap(
                $db,
                $providerId,
                $date,
                $startTime,
                $endTime
            )) {

                $db->rollBack();

                Response::error(
                    'Appointment overlaps an existing slot',
                    409
                );
            }

            $slotId = self::insertSlot(
                $db,
                $providerId,
                $date,
                $startTime,
                $endTime
            );

            $db->commit();

            Response::success([
                'message' => 'Appointment slot created successfully',
                'slot_id' => $slotId,
                'provider_id' => $providerId,
                'slot_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'is_booked' => 0
            ], 201);

        } catch (Throwable $e) {

            if ($db->inTransaction()) {

                $db->rollBack();
            }

            error_log(
                'Slot creation failed: ' .
                $e->getMessage()
            );

            Response::error(
                'Unable to create appointment slot',
                500
            );
        }
    }

    // ==========================================
    // CREATE BULK MONTHLY AVAILABILITY
    // ==========================================

    // POST /api/v1/resources/provider/slots/bulk: publish many slots for one month.
    // All slots are checked first; overlapping ones are skipped and reported, the rest are saved.
    public static function createBulk(array $params): void
    {
        $userId = self::requireEligibleProvider();

        $body = self::getProtectedBody();

        $providerId = self::validateId(
            $body['provider_id'] ?? null
        );

        $requestedSlots = $body['slots'] ?? null;

        // Validate the submitted slot collection.

        if (!is_array($requestedSlots) ||
            !array_is_list($requestedSlots) ||   // must be a plain list [ {...}, {...} ]
            empty($requestedSlots)) {

            Response::error(
                'At least one appointment slot is required',
                400
            );
        }

        if (count($requestedSlots) > self::MAX_BULK_SLOTS) {

            Response::error(
                'A maximum of 3000 slots can be published at once',
                400
            );
        }

        $validatedSlots = [];

        $selectedMonth = null;

        // Validate every slot before modifying the database.

        foreach ($requestedSlots as $slot) {

            if (!is_array($slot)) {

                Response::error(
                    'Invalid appointment slot structure',
                    400
                );
            }

            $validated = self::validateSlot($slot);

            $slotMonth = substr(   // '2026-12-05' -> '2026-12'
                $validated['slot_date'],
                0,
                7
            );

            if ($selectedMonth === null) {

                $selectedMonth = $slotMonth;
            }

            if ($slotMonth !== $selectedMonth) {

                Response::error(
                    'All appointment slots must belong to the same month',
                    400
                );
            }

            $validatedSlots[] = $validated;
        }

        // Sort appointments chronologically.

        // sort by date, then start, then end (<=> compares the arrays item by item)
        usort(
            $validatedSlots,
            static function (array $a, array $b): int {

                return [
                    $a['slot_date'],
                    $a['start_time'],
                    $a['end_time']
                ] <=> [
                    $b['slot_date'],
                    $b['start_time'],
                    $b['end_time']
                ];
            }
        );

        $db = Database::connection();

        $createdSlots = [];

        $skippedSlots = [];

        try {

            $db->beginTransaction();

            // Lock the provider profile for the entire operation.

            if (!self::lockProvider(
                $db,
                $providerId,
                $userId
            )) {

                $db->rollBack();

                Response::error(
                    'Provider profile not found',
                    404
                );
            }

            // Reject the entire request if any slot is in the past.

            foreach ($validatedSlots as $slot) {

                if (!self::isFutureSlot(
                    $db,
                    $slot['slot_date'],
                    $slot['start_time']
                )) {

                    $db->rollBack();

                    Response::error(
                        'All appointments must be scheduled in the future',
                        400
                    );
                }
            }

            // Prepare reusable database statements.

            // prepared once, run once per slot (faster than preparing every time)
            $overlapStatement = $db->prepare(
                "SELECT id

                 FROM time_slots

                 WHERE provider_id = ?
                 AND slot_date = ?
                 AND start_time < ?
                 AND end_time > ?

                 LIMIT 1

                 FOR UPDATE"
            );

            $insertStatement = $db->prepare(
                "INSERT INTO time_slots (
                    provider_id,
                    slot_date,
                    start_time,
                    end_time,
                    is_booked
                )

                VALUES (?, ?, ?, ?, 0)"
            );

            // Process every requested appointment.

            foreach ($validatedSlots as $slot) {

                $date = $slot['slot_date'];

                $startTime = $slot['start_time'];

                $endTime = $slot['end_time'];

                // Check existing and newly inserted appointments.

                $overlapStatement->execute([
                    $providerId,
                    $date,
                    $endTime,
                    $startTime
                ]);

                $overlappingId =
                    $overlapStatement->fetchColumn();

                $overlapStatement->closeCursor();   // finish this result before running the statement again

                if ($overlappingId !== false) {

                    $skippedSlots[] = [
                        'slot_date' => $date,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'reason' => 'Overlapping appointment'
                    ];

                    continue;   // skip this slot, keep going with the next
                }

                // Recheck the start time immediately before insertion.

                if (!self::isFutureSlot(
                    $db,
                    $date,
                    $startTime
                )) {

                    $db->rollBack();

                    Response::error(
                        'An appointment start time has already passed',
                        400
                    );
                }

                // Insert the appointment.

                $insertStatement->execute([
                    $providerId,
                    $date,
                    $startTime,
                    $endTime
                ]);

                $createdSlots[] = [
                    'slot_id' => (int) $db->lastInsertId(),
                    'slot_date' => $date,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'is_booked' => 0
                ];
            }

            $db->commit();

            $createdCount = count($createdSlots);

            $skippedCount = count($skippedSlots);

            $message = $createdCount > 0
                ? 'Monthly availability published successfully'
                : 'No new slots were created because of existing conflicts';

            Response::success([
                'message' => $message,
                'provider_id' => $providerId,
                'month' => $selectedMonth,
                'requested_count' => count($validatedSlots),
                'created_count' => $createdCount,
                'skipped_count' => $skippedCount,
                'created_slots' => $createdSlots,
                'skipped_slots' => $skippedSlots
            ], $createdCount > 0 ? 201 : 200);   // 201 if something was created

        } catch (Throwable $e) {

            if ($db->inTransaction()) {

                $db->rollBack();
            }

            error_log(
                'Bulk availability creation failed: ' .
                $e->getMessage()
            );

            Response::error(
                'Unable to publish monthly availability',
                500
            );
        }
    }

    // ==========================================
    // REMOVE AVAILABLE APPOINTMENT SLOT
    // ==========================================

    // POST /api/v1/resources/provider/slots/{id}/remove: delete one of MY free, future slots.
    public static function remove(array $params): void
    {
        $userId = self::requireEligibleProvider();

        self::getProtectedBody();

        $slotId = self::validateId(
            $params['id'] ?? null
        );

        $db = Database::connection();

        try {

            $db->beginTransaction();

            // Find the provider that owns the slot.

            $stmt = $db->prepare(
                "SELECT provider_id

                 FROM time_slots

                 WHERE id = ?"
            );

            $stmt->execute([$slotId]);

            $providerId = $stmt->fetchColumn();

            if ($providerId === false ||
                !self::lockProvider(
                    $db,
                    (int) $providerId,
                    $userId
                )) {

                $db->rollBack();

                Response::error(
                    'Appointment slot not found',
                    404
                );
            }

            // Lock the appointment slot.

            $stmt = $db->prepare(
                "SELECT
                    id,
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
                 AND provider_id = ?

                 FOR UPDATE"
            );

            $stmt->execute([
                $slotId,
                $providerId
            ]);

            $slot = $stmt->fetch();

            if (!$slot) {

                $db->rollBack();

                Response::error(
                    'Appointment slot not found',
                    404
                );
            }

            // Booked slots must not be deleted.

            if ((int) $slot['is_booked'] === 1) {   // a student has it: can't delete

                $db->rollBack();

                Response::error(
                    'Booked appointment slots cannot be removed',
                    409
                );
            }

            // Preserve past availability records.

            if ((int) $slot['is_future'] !== 1) {

                $db->rollBack();

                Response::error(
                    'Past appointment slots cannot be removed',
                    409
                );
            }

            // Preserve slots referenced by booking history.

            $stmt = $db->prepare(
                "SELECT id

                 FROM bookings

                 WHERE slot_id = ?

                 LIMIT 1

                 FOR UPDATE"
            );

            $stmt->execute([$slotId]);

            if ($stmt->fetchColumn() !== false) {   // old bookings still point at this slot: keep it for history

                $db->rollBack();

                Response::error(
                    'Slots with booking history cannot be removed',
                    409
                );
            }

            // Delete the unused appointment slot.

            $stmt = $db->prepare(
                "DELETE FROM time_slots

                 WHERE id = ?
                 AND provider_id = ?
                 AND is_booked = 0"
            );

            $stmt->execute([
                $slotId,
                $providerId
            ]);

            if ($stmt->rowCount() !== 1) {

                throw new \RuntimeException(
                    'Appointment slot removal failed'
                );
            }

            $db->commit();

            Response::success([
                'message' => 'Appointment slot removed successfully',
                'slot_id' => $slotId
            ], 200);

        } catch (Throwable $e) {

            if ($db->inTransaction()) {

                $db->rollBack();
            }

            error_log(
                'Slot removal failed: ' .
                $e->getMessage()
            );

            Response::error(
                'Unable to remove appointment slot',
                500
            );
        }
    }
}