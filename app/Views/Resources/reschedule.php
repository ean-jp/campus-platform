<?php

declare(strict_types=1);

// VIEW for choosing a new time. ReschedulingController::reschedulePage() loads MY $booking and $csrfToken, then includes this file.
// Escape text before printing it in HTML (stops XSS).
function escapeReschedule($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// (int) = numbers only, safe to print
$bookingId = (int) $booking['booking_id'];
$serviceId = (int) $booking['service_id'];
$providerId = (int) $booking['provider_id'];
$currentSlotId = (int) $booking['slot_id'];

// nice date and time text for the "current appointment" box
$currentDate = date(
    'l, d F Y',
    strtotime($booking['slot_date'])
);

$currentStartTime = date(
    'g:i A',
    strtotime($booking['start_time'])
);

$currentEndTime = date(
    'g:i A',
    strtotime($booking['end_time'])
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reschedule Appointment | Campus Platform</title>

    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/styles.css">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/resources.css">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/reschedule.css">

    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
</head>

<body class="resources-page reschedule-page">

<!-- data-* attributes hand the ids and the CSRF token to reschedule-calendar.js -->
<main
    class="container page reschedule-container"
    id="rescheduleApp"
    data-booking-id="<?= $bookingId ?>"
    data-service-id="<?= $serviceId ?>"
    data-provider-id="<?= $providerId ?>"
    data-current-slot-id="<?= $currentSlotId ?>"
    data-current-date="<?= escapeReschedule($booking['slot_date']) ?>"
    data-csrf-token="<?= escapeReschedule($csrfToken) ?>"
>

    <!-- ======================================
         PAGE HEADER
    ======================================= -->

    <header class="reschedule-header">

        <img
            src="<?= APP_BASE ?>/assets/images/ashesi-logo.png"
            alt="Ashesi University"
            class="reschedule-logo"
        >

        <span class="reschedule-eyebrow">
            CAMPUS RESOURCES
        </span>

        <h1>Reschedule Appointment</h1>

        <p>
            Choose a new date and time for your existing appointment.
        </p>

        <div class="reschedule-header-actions">

            <a href="<?= APP_BASE ?>/resources/bookings"
               class="reschedule-outline-button">

                &larr; Back to My Bookings

            </a>

        </div>

    </header>

    <!-- ======================================
         CURRENT APPOINTMENT
    ======================================= -->

    <section class="reschedule-section">

        <div class="reschedule-section-heading">

            <h2>Current Appointment</h2>

            <span class="reschedule-status">
                Confirmed
            </span>

        </div>

        <p class="reschedule-description">

            Your current appointment will remain reserved until
            your new appointment is successfully confirmed.

        </p>

        <div class="current-appointment-grid">

            <div class="appointment-detail">

                <span>Booking Reference</span>

                <strong>#<?= $bookingId ?></strong>

            </div>

            <div class="appointment-detail">

                <span>Service</span>

                <strong>
                    <?= escapeReschedule($booking['service_name']) ?>
                </strong>

            </div>

            <div class="appointment-detail">

                <span>Provider</span>

                <strong>
                    <?= escapeReschedule($booking['provider_name']) ?>
                </strong>

            </div>

            <div class="appointment-detail">

                <span>Current Date</span>

                <strong>
                    <?= escapeReschedule($currentDate) ?>
                </strong>

            </div>

            <div class="appointment-detail">

                <span>Current Time</span>

                <strong>

                    <?= escapeReschedule($currentStartTime) ?>

                    &ndash;

                    <?= escapeReschedule($currentEndTime) ?>

                </strong>

            </div>

            <div class="appointment-detail">

                <span>Time Zone</span>

                <strong>GMT / UTC+00:00</strong>

            </div>

        </div>

    </section>

    <!-- ======================================
         SELECT NEW APPOINTMENT
    ======================================= -->

    <section class="reschedule-section">

        <div class="reschedule-section-heading">

            <h2>Choose a New Appointment</h2>

        </div>

        <p class="reschedule-description">

            Select an available date and time with your
            current service provider.

        </p>

        <div class="reschedule-provider">

            <span>Assigned Provider</span>

            <strong>
                <?= escapeReschedule($booking['provider_name']) ?>
            </strong>

            <small>
                <?= escapeReschedule($booking['service_name']) ?>
            </small>

        </div>

        <div class="reschedule-calendar-layout">

            <!-- CALENDAR -->

            <div class="reschedule-calendar-panel">

                <h3>Select a Date</h3>

                <div class="reschedule-calendar-navigation">

                    <button
                        type="button"
                        id="previousMonth"
                        class="reschedule-calendar-arrow"
                        aria-label="Previous month"
                    >
                        &#10094;
                    </button>

                    <select
                        id="monthSelect"
                        aria-label="Select month"
                    ></select>

                    <select
                        id="yearSelect"
                        aria-label="Select year"
                    ></select>

                    <button
                        type="button"
                        id="nextMonth"
                        class="reschedule-calendar-arrow"
                        aria-label="Next month"
                    >
                        &#10095;
                    </button>

                </div>

                <div class="reschedule-weekdays">

                    <span>Sun</span>
                    <span>Mon</span>
                    <span>Tue</span>
                    <span>Wed</span>
                    <span>Thu</span>
                    <span>Fri</span>
                    <span>Sat</span>

                </div>

                <div
                    class="reschedule-calendar-days"
                    id="calendarDays"
                    aria-label="Appointment calendar"
                ></div>

                <div class="reschedule-calendar-legend">

                    <span>

                        <i class="legend-dot available-dot"></i>

                        Available

                    </span>

                    <span>

                        <i class="legend-dot selected-dot"></i>

                        Selected

                    </span>

                    <span>

                        <i class="legend-dot unavailable-dot"></i>

                        Unavailable

                    </span>

                </div>

            </div>

            <!-- TIME SLOTS -->

            <div class="reschedule-time-panel">

                <h3>Select a Time</h3>

                <p id="selectedDateLabel">

                    Choose an available date from the calendar.

                </p>

                <div id="timeSlots"
                     class="reschedule-time-slots">

                    <div class="reschedule-empty-state">

                        No date selected.

                    </div>

                </div>

                <p class="reschedule-timezone-note">

                    All appointment times are displayed
                    in Ghana time (GMT).

                </p>

            </div>

        </div>

    </section>

    <!-- ======================================
         REVIEW APPOINTMENT CHANGES
    ======================================= -->

    <section class="reschedule-section">

        <div class="reschedule-section-heading">

            <h2>Review Appointment Changes</h2>

        </div>

        <p class="reschedule-description">

            Review your original and new appointment details
            before confirming your changes.

        </p>

        <div class="reschedule-comparison">

            <!-- ORIGINAL APPOINTMENT -->

            <div class="reschedule-comparison-card original-card">

                <span class="comparison-label">
                    Original Appointment
                </span>

                <h3>
                    <?= escapeReschedule($currentDate) ?>
                </h3>

                <p>

                    <?= escapeReschedule($currentStartTime) ?>

                    &ndash;

                    <?= escapeReschedule($currentEndTime) ?>

                </p>

                <small>
                    This slot will be released after confirmation.
                </small>

            </div>

            <div class="reschedule-comparison-arrow"
                 aria-hidden="true">

                &rarr;

            </div>

            <!-- NEW APPOINTMENT -->

            <div class="reschedule-comparison-card new-card">

                <span class="comparison-label">
                    New Appointment
                </span>

                <h3 id="summaryDate">

                    Not selected

                </h3>

                <p id="summaryTime">

                    Not selected

                </p>

                <small id="summaryDuration">

                    Duration: &mdash;

                </small>

            </div>

        </div>

        <div class="reschedule-summary">

            <div>

                <span>Booking Reference</span>

                <strong>#<?= $bookingId ?></strong>

            </div>

            <div>

                <span>Service</span>

                <strong>

                    <?= escapeReschedule($booking['service_name']) ?>

                </strong>

            </div>

            <div>

                <span>Provider</span>

                <strong>

                    <?= escapeReschedule($booking['provider_name']) ?>

                </strong>

            </div>

        </div>

        <div class="reschedule-information">

            <strong>Before you confirm</strong>

            <p>

                Your booking reference will remain unchanged.
                Your previous appointment slot will become available
                to other students once your new appointment is
                successfully reserved.

            </p>

        </div>

        <div
            id="rescheduleFeedback"
            class="reschedule-feedback"
            role="status"
            aria-live="polite"
            hidden
        ></div>

        <div class="reschedule-confirmation-actions">

            <a
                href="<?= APP_BASE ?>/resources/bookings"
                class="reschedule-outline-button"
            >

                Keep Current Appointment

            </a>

            <button
                type="button"
                id="confirmReschedule"
                class="reschedule-primary-button"
                disabled
            >

                Confirm Rescheduling

            </button>

        </div>

    </section>

    <!-- ======================================
         FOOTER
    ======================================= -->

    <footer class="reschedule-footer">

        <p>

            Campus Platform | Campus Resources

        </p>

        <small>

            Ashesi University &middot; Appointment Management

        </small>

    </footer>

</main>

<!-- loads free slots with fetch() and sends the reschedule request -->
<script
    src="<?= APP_BASE ?>/assets/js/reschedule-calendar.js"
    defer
></script>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>