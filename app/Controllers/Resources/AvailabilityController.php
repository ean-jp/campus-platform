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

final class AvailabilityController
{
    private const MAX_BULK_SLOTS = 3000;

    // ==========================================
    // PROVIDER AUTHENTICATION
    // ==========================================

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

    private static function validDate(string $date): bool
    {
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        return $parsed !== false &&
            $parsed->format('Y-m-d') === $date;
    }

    // ==========================================
    // VALIDATE APPOINTMENT TIME
    // ==========================================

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

        if ($endTime <= $startTime) {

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

            $db->beginTransaction();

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
            !array_is_list($requestedSlots) ||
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

            $slotMonth = substr(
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

                $overlapStatement->closeCursor();

                if ($overlappingId !== false) {

                    $skippedSlots[] = [
                        'slot_date' => $date,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                        'reason' => 'Overlapping appointment'
                    ];

                    continue;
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
            ], $createdCount > 0 ? 201 : 200);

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

            if ((int) $slot['is_booked'] === 1) {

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

            if ($stmt->fetchColumn() !== false) {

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