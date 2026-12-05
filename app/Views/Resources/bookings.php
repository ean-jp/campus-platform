
<?php

// VIEW for "My bookings". BookingController::bookingsPage() fills $upcomingBookings and $bookingHistory, then includes this file.
// escape = make text safe to print inside HTML (stops XSS)
function escapeBooking(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

// '2026-12-05' -> 'Saturday, 05 December 2026'
function formatBookingDate(string $date): string
{
    return date('l, d F Y', strtotime($date));
}

// '14:30:00' -> '2:30 PM'
function formatBookingTime(string $time): string
{
    return date('g:i A', strtotime($time));
}

// status -> words shown on the badge (match = a short switch that returns a value)
function bookingStatusLabel(string $status): string
{
    return match ($status) {
        'confirmed' => 'Confirmed',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'no_show' => 'No-Show',
        default => ucfirst($status)
    };
}

// status -> CSS class that colours the badge
function bookingStatusClass(string $status): string
{
    return match ($status) {
        'confirmed' => 'confirmed',
        'completed' => 'completed',
        'cancelled' => 'cancelled',
        'no_show' => 'no-show',
        default => 'unknown'
    };
}

// ?? [] = use an empty list if the controller did not set it
$upcomingBookings = $upcomingBookings ?? [];
$bookingHistory = $bookingHistory ?? [];

$upcomingCount = count($upcomingBookings);
$historyCount = count($bookingHistory);

$completedCount = 0;
$cancelledCount = 0;

// count the history by status for the summary tiles
foreach ($bookingHistory as $booking) {

    if ($booking['status'] === 'completed') {
        $completedCount++;
    }

    if ($booking['status'] === 'cancelled') {
        $cancelledCount++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Bookings | Campus Platform</title>

    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/styles.css">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/my-bookings.css">

    <script src="<?= APP_BASE ?>/assets/js/resources.js" defer></script>

    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
</head>

<body class="my-bookings-page">

    <main class="container page my-bookings-container">

        <!-- PAGE HEADER -->

        <header class="my-bookings-header">

            <img
                src="<?= APP_BASE ?>/assets/images/ashesi-logo.png"
                alt="Ashesi University"
                class="my-bookings-logo"
            >

            <h1>My Bookings</h1>

            <p>
                View and manage your campus resource appointments.
            </p>

            <div class="my-bookings-header-actions">

                <a href="<?= APP_BASE ?>/resources"
                   class="bookings-outline-button">
                    &larr; Back to Campus Resources
                </a>

                <a href="<?= APP_BASE ?>/resources"
                   class="bookings-primary-button">
                    + Book an Appointment
                </a>

            </div>

        </header>

        <!-- USER FEEDBACK -->

        <div
            id="resource-message"
            role="status"
            aria-live="polite"
        ></div>

        <!-- BOOKING OVERVIEW -->

        <section class="my-bookings-section">

            <h2>Booking Overview</h2>

            <div class="bookings-statistics">

                <div class="bookings-stat-card stat-upcoming">

                    <span>Upcoming</span>

                    <strong><?= $upcomingCount ?></strong>

                </div>

                <div class="bookings-stat-card stat-completed">

                    <span>Completed</span>

                    <strong><?= $completedCount ?></strong>

                </div>

                <div class="bookings-stat-card stat-cancelled">

                    <span>Cancelled</span>

                    <strong><?= $cancelledCount ?></strong>

                </div>

                <div class="bookings-stat-card stat-total">

                    <span>Total Bookings</span>

                    <strong>
                        <?= $upcomingCount + $historyCount ?>
                    </strong>

                </div>

            </div>

        </section>

        <!-- PAGE NAVIGATION -->

        <nav
            class="my-bookings-navigation"
            aria-label="Booking sections"
        >

            <a href="#upcoming-appointments">
                Upcoming Appointments
            </a>

            <a href="#appointment-history">
                Appointment History
            </a>

        </nav>

        <!-- UPCOMING APPOINTMENTS -->

        <section
            class="my-bookings-section"
            id="upcoming-appointments"
        >

            <div class="bookings-section-heading">

                <h2>Upcoming Appointments</h2>

                <span class="bookings-count">
                    <?= $upcomingCount ?>
                </span>

            </div>

            <p class="bookings-section-description">
                View and manage your scheduled appointments.
            </p>

            <!-- PHP "alternative syntax" (if: / else: / endif;) mixes PHP and HTML neatly -->
            <?php if (empty($upcomingBookings)): ?>

                <div class="bookings-empty-state">

                    <h3>No upcoming appointments</h3>

                    <p>
                        You do not have any scheduled appointments.
                        Browse campus resources to make a booking.
                    </p>

                    <a href="<?= APP_BASE ?>/resources"
                       class="bookings-primary-button">
                        Book an Appointment
                    </a>

                </div>

            <?php else: ?>

                <div class="my-bookings-grid">

                    <!-- one card per upcoming booking -->
                    <?php foreach ($upcomingBookings as $booking): ?>

                        <article class="my-booking-card upcoming-card">

                            <div class="my-booking-card-header">

                                <h3>
                                    <?= escapeBooking(
                                        $booking['service_name']
                                    ) ?>
                                </h3>

                                <span class="booking-status
                                    booking-status-<?= bookingStatusClass(
                                        $booking['status']
                                    ) ?>">

                                    <?= escapeBooking(
                                        bookingStatusLabel(
                                            $booking['status']
                                        )
                                    ) ?>

                                </span>

                            </div>

                            <p class="my-booking-provider">

                                <?= escapeBooking(
                                    $booking['provider_name']
                                ) ?>

                            </p>

                            <div class="booking-date-banner">

                                <span class="booking-date-day">

                                    <?= date(
                                        'd',
                                        strtotime($booking['slot_date'])
                                    ) ?>

                                </span>

                                <div class="booking-date-information">

                                    <strong>
                                        <?= formatBookingDate(
                                            $booking['slot_date']
                                        ) ?>
                                    </strong>

                                    <span>

                                        <?= formatBookingTime(
                                            $booking['start_time']
                                        ) ?>

                                        &ndash;

                                        <?= formatBookingTime(
                                            $booking['end_time']
                                        ) ?>

                                    </span>

                                </div>

                            </div>

                            <dl class="my-booking-details">

                                <dt>Service</dt>

                                <dd>
                                    <?= escapeBooking(
                                        $booking['service_name']
                                    ) ?>
                                </dd>

                                <dt>Provider</dt>

                                <dd>
                                    <?= escapeBooking(
                                        $booking['provider_name']
                                    ) ?>
                                </dd>

                                <dt>Booking ID</dt>

                                <dd>
                                    #<?= (int) $booking['booking_id'] ?>
                                </dd>

                                <dt>Time Zone</dt>

                                <dd>GMT / UTC+00:00</dd>

                            </dl>

                            <!-- APPOINTMENT ACTIONS -->

                            <div class="my-booking-actions">

                                <?php if ($booking['status'] === 'confirmed'): ?>

                                    <a
                                        href="<?= APP_BASE ?>/resources/bookings/<?= (int) $booking['booking_id'] ?>/reschedule"
                                        class="bookings-primary-button"
                                    >
                                        Reschedule Appointment
                                    </a>

                                <?php endif; ?>

                                <!-- the Cancel button: resources.js reads data-booking-id and POSTs the cancel request -->
                                <button
                                    type="button"
                                    class="bookings-danger-button"
                                    data-booking-id="<?= (int) $booking['booking_id'] ?>"
                                >
                                    Cancel Appointment
                                </button>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- APPOINTMENT HISTORY -->

        <section
            class="my-bookings-section"
            id="appointment-history"
        >

            <div class="bookings-section-heading">

                <h2>Appointment History</h2>

                <span class="bookings-count">
                    <?= $historyCount ?>
                </span>

            </div>

            <p class="bookings-section-description">
                Review your previous campus resource appointments.
            </p>

            <?php if (empty($bookingHistory)): ?>

                <div class="bookings-empty-state">

                    <h3>No appointment history</h3>

                    <p>
                        Your previous appointments will appear here.
                    </p>

                </div>

            <?php else: ?>

                <div class="my-bookings-grid">

                    <?php foreach ($bookingHistory as $booking): ?>

                        <article class="my-booking-card history-card">

                            <div class="my-booking-card-header">

                                <h3>
                                    <?= escapeBooking(
                                        $booking['service_name']
                                    ) ?>
                                </h3>

                                <span class="booking-status
                                    booking-status-<?= bookingStatusClass(
                                        $booking['status']
                                    ) ?>">

                                    <?= escapeBooking(
                                        bookingStatusLabel(
                                            $booking['status']
                                        )
                                    ) ?>

                                </span>

                            </div>

                            <p class="my-booking-provider">

                                <?= escapeBooking(
                                    $booking['provider_name']
                                ) ?>

                            </p>

                            <dl class="my-booking-details">

                                <dt>Date</dt>

                                <dd>
                                    <?= formatBookingDate(
                                        $booking['slot_date']
                                    ) ?>
                                </dd>

                                <dt>Time</dt>

                                <dd>

                                    <?= formatBookingTime(
                                        $booking['start_time']
                                    ) ?>

                                    &ndash;

                                    <?= formatBookingTime(
                                        $booking['end_time']
                                    ) ?>

                                </dd>

                                <dt>Booking ID</dt>

                                <dd>
                                    #<?= (int) $booking['booking_id'] ?>
                                </dd>

                                <?php if (!empty($booking['cancelled_at'])): ?>

                                    <dt>Cancelled on</dt>

                                    <dd>

                                        <?= escapeBooking(
                                            date(
                                                'd F Y, g:i A',
                                                strtotime(
                                                    $booking['cancelled_at']
                                                )
                                            )
                                        ) ?>

                                    </dd>

                                <?php endif; ?>

                            </dl>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- FOOTER -->

        <footer class="my-bookings-footer">

            <p>Campus Platform | Campus Resources</p>

            <p>All appointment times are displayed in Ghana time.</p>

        </footer>

    </main>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>
