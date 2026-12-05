<?php

declare(strict_types=1);

// VIEW for the provider dashboard. ProviderController::dashboardPage() checks the user is a provider, loads the data, then includes this file.
// Escape any value before printing it inside HTML (stops XSS).
function pdEscape($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// '2026-12-05' -> 'Saturday, 05 December 2026'
function pdDate(string $date): string
{
    return date('l, d F Y', strtotime($date));
}

// '14:30:00' -> '2:30 PM'
function pdTime(string $time): string
{
    return date('g:i A', strtotime($time));
}

// 'no_show' -> 'No Show'
function pdStatus(string $status): string
{
    return ucwords(str_replace('_', ' ', $status));
}

// the services this provider works for (no blanks, no repeats)
$serviceNames = array_values(array_unique(array_filter(
    array_column($profiles ?? [], 'service_name')
)));

// one service -> e.g. "Counselling Dashboard", otherwise "Provider Dashboard"
$dashboardTitle = count($serviceNames) === 1
    ? $serviceNames[0] . ' Dashboard'
    : 'Provider Dashboard';

// key in $statistics => label on the tile
$statCards = [
    'total_bookings' => 'Total Bookings',
    'upcoming_bookings' => 'Upcoming',
    'completed_bookings' => 'Completed',
    'cancelled_bookings' => 'Cancelled',
    'no_show_bookings' => 'No-Shows',
    'pending_review' => 'Pending Review'
];

// the lists drawn on the page, each with its own empty message
$appointmentSections = [
    [
        'title' => 'Upcoming Appointments',
        'id' => 'upcoming',
        'appointments' => $upcomingAppointments,
        'empty' => 'You have no upcoming appointments.'
    ],
    [
        'title' => 'Pending Review',
        'id' => 'pending',
        'appointments' => $pendingReview,
        'empty' => 'You have no appointments pending review.'
    ],
    [
        'title' => 'Appointment History',
        'id' => 'history',
        'appointments' => $appointmentHistory,
        'empty' => 'You have no previous appointments.'
    ]
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <!-- CSRF token for provider-dashboard.js: sent back with every button click (complete, no-show, notes, slots) -->
    <meta name="csrf-token"
          content="<?= pdEscape($csrfToken) ?>">

    <title><?= pdEscape($dashboardTitle) ?> | Campus Platform</title>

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
          href="<?= APP_BASE ?>/assets/css/provider-dashboard.css">

    <script
        src="<?= APP_BASE ?>/assets/js/provider-dashboard.js"
        defer>
    </script>

    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
</head>

<body class="provider-page">

<main class="container page provider-container"
      id="providerDashboard">

    <!-- Dashboard header -->

    <header class="provider-header">

        <img
            src="<?= APP_BASE ?>/assets/images/ashesi-logo.png"
            alt="Ashesi University"
            class="provider-logo"
        >

        <h1><?= pdEscape($dashboardTitle) ?></h1>

        <p>
            Manage your appointments and availability.
        </p>

        <div class="provider-profiles">

            <?php foreach ($profiles as $profile): ?>

                <div class="provider-profile">

                    <strong>
                        <?= pdEscape($profile['name']) ?>
                    </strong>

                    <span>
                        <?= pdEscape($profile['service_name']) ?>
                    </span>

                </div>

            <?php endforeach; ?>

        </div>

        <a href="<?= APP_BASE ?>/shop/index.html"
           class="provider-outline-button">
            Marketplace
        </a>

    </header>

    <!-- Dashboard navigation -->

    <nav class="provider-navigation">

        <a href="#overview">Overview</a>

        <a href="#upcoming">Upcoming</a>

        <a href="#pending">Pending Review</a>

        <a href="#monthly-availability">Availability</a>

        <a href="#existing-availability">Manage Slots</a>

        <a href="#history">History</a>

    </nav>

    <div id="providerFeedback"
         class="provider-feedback"
         role="status"
         aria-live="polite"
         hidden>
    </div>

    <!-- Statistics -->

    <section class="provider-section"
             id="overview">

        <h2>Dashboard Overview</h2>

        <div class="statistics-grid">

            <!-- one tile per number; (int) makes sure only a number is printed -->
            <?php foreach ($statCards as $key => $label): ?>

                <article class="statistic-card">

                    <span>
                        <?= pdEscape($label) ?>
                    </span>

                    <strong>
                        <?= (int) ($statistics[$key] ?? 0) ?>
                    </strong>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

    <!-- Appointment sections -->

    <?php foreach ($appointmentSections as $section): ?>

        <?php if ($section['id'] === 'history') continue; ?>

        <section class="provider-section"
                 id="<?= pdEscape($section['id']) ?>">

            <h2>
                <?= pdEscape($section['title']) ?>
            </h2>

            <?php if (empty($section['appointments'])): ?>

                <div class="provider-empty-state">

                    <?= pdEscape($section['empty']) ?>

                </div>

            <?php else: ?>

                <div class="appointment-grid">

                    <!-- one card per appointment; every value printed through pdEscape() -->
                    <?php foreach ($section['appointments'] as $appointment): ?>

                        <article class="appointment-card">

                            <div class="appointment-header">

                                <h3>
                                    <?= pdEscape($appointment['student_name']) ?>
                                </h3>

                                <span class="appointment-status status-confirmed">
                                    Confirmed
                                </span>

                            </div>

                            <p class="student-email">
                                <?= pdEscape($appointment['student_email']) ?>
                            </p>

                            <dl class="appointment-details">

                                <dt>Service</dt>

                                <dd>
                                    <?= pdEscape($appointment['service_name']) ?>
                                </dd>

                                <dt>Provider</dt>

                                <dd>
                                    <?= pdEscape($appointment['provider_name']) ?>
                                </dd>

                                <dt>Date</dt>

                                <dd>
                                    <?= pdDate($appointment['slot_date']) ?>
                                </dd>

                                <dt>Time</dt>

                                <dd>
                                    <?= pdTime($appointment['start_time']) ?>
                                    –
                                    <?= pdTime($appointment['end_time']) ?>
                                </dd>

                                <dt>Booking ID</dt>

                                <dd>
                                    #<?= (int) $appointment['booking_id'] ?>
                                </dd>

                            </dl>

                            <div class="provider-notes">

                                <label
                                    for="notes-<?= (int) $appointment['booking_id'] ?>"
                                >
                                    Private Provider Notes
                                </label>

                                <!-- private notes: only this provider ever sees them -->
                                <textarea
                                    id="notes-<?= (int) $appointment['booking_id'] ?>"
                                    maxlength="10000"
                                    rows="3"
                                    placeholder="Add private appointment notes..."
                                ><?= pdEscape($appointment['provider_notes'] ?? '') ?></textarea>

                                <button
                                    type="button"
                                    class="provider-outline-button"
                                    data-action="notes"
                                    data-booking-id="<?= (int) $appointment['booking_id'] ?>"
                                >
                                    Save Notes
                                </button>

                            </div>

                            <?php if ((int) $appointment['can_review'] === 1): ?>

                                <div class="appointment-actions">

                                    <button
                                        type="button"
                                        class="provider-success-button"
                                        data-action="complete"
                                        data-booking-id="<?= (int) $appointment['booking_id'] ?>"
                                    >
                                        Mark Completed
                                    </button>

                                    <button
                                        type="button"
                                        class="provider-danger-button"
                                        data-action="no-show"
                                        data-booking-id="<?= (int) $appointment['booking_id'] ?>"
                                    >
                                        Mark No-Show
                                    </button>

                                </div>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    <?php endforeach; ?>

    <!-- Monthly availability -->

    <section class="provider-section"
             id="monthly-availability">

        <h2>Monthly Availability</h2>

        <p class="section-description">

            Select the dates and working hours during which
            students can book appointments with you.

        </p>

        <!-- form to publish a month of free slots (handled by provider-dashboard.js, sent as JSON) -->
        <form id="monthlyAvailabilityForm">

            <div class="provider-form-field">

                <label for="availabilityProvider">
                    Provider Profile
                </label>

                <select id="availabilityProvider"
                        required>

                    <?php foreach ($profiles as $profile): ?>

                        <option
                            value="<?= (int) $profile['id'] ?>"
                        >
                            <?= pdEscape($profile['name']) ?>
                            —
                            <?= pdEscape($profile['service_name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="availability-layout">

                <!-- Calendar -->

                <div class="availability-calendar">

                    <h3>Select Available Dates</h3>

                    <div class="calendar-navigation">

                        <button
                            type="button"
                            id="providerPreviousMonth"
                            class="calendar-nav-button"
                            aria-label="Previous month"
                        >
                            &#10094;
                        </button>

                        <div class="calendar-selectors">

                            <select
                                id="providerMonth"
                                aria-label="Month"
                            >

                                <?php for ($month = 1; $month <= 12; $month++): ?>

                                    <option value="<?= $month ?>">

                                        <?= date(
                                            'F',
                                            mktime(0, 0, 0, $month, 1, 2026)
                                        ) ?>

                                    </option>

                                <?php endfor; ?>

                            </select>

                            <select
                                id="providerYear"
                                aria-label="Year"
                            >
                            </select>

                        </div>

                        <button
                            type="button"
                            id="providerNextMonth"
                            class="calendar-nav-button"
                            aria-label="Next month"
                        >
                            &#10095;
                        </button>

                    </div>

                    <div class="calendar-weekdays">

                        <span>Sun</span>
                        <span>Mon</span>
                        <span>Tue</span>
                        <span>Wed</span>
                        <span>Thu</span>
                        <span>Fri</span>
                        <span>Sat</span>

                    </div>

                    <div id="providerCalendarDays"
                         class="calendar-days">
                    </div>

                    <div class="calendar-legend">

                        <span>
                            <i class="legend-selected"></i>
                            Selected
                        </span>

                        <span>
                            <i class="legend-published"></i>
                            Published
                        </span>

                        <span>
                            <i class="legend-unavailable"></i>
                            Unavailable
                        </span>

                    </div>

                    <div class="calendar-actions">

                        <button
                            type="button"
                            id="selectWeekdays"
                            class="provider-outline-button"
                        >
                            Select Weekdays
                        </button>

                        <button
                            type="button"
                            id="clearSelectedDates"
                            class="provider-outline-button"
                        >
                            Clear Selection
                        </button>

                    </div>

                    <p id="selectedDatesCount"
                       class="selected-dates-count"
                       aria-live="polite">

                        0 dates selected

                    </p>

                </div>

                <!-- Working hours -->

                <div class="availability-settings">

                    <h3>Configure Working Hours</h3>

                    <div class="provider-form-field">

                        <label for="availabilityStartTime">
                            Start Time
                        </label>

                        <input
                            type="time"
                            id="availabilityStartTime"
                            value="09:00"
                            required
                        >

                    </div>

                    <div class="provider-form-field">

                        <label for="availabilityEndTime">
                            End Time
                        </label>

                        <input
                            type="time"
                            id="availabilityEndTime"
                            value="15:00"
                            required
                        >

                    </div>

                    <div class="provider-form-field">

                        <label for="appointmentDuration">
                            Appointment Duration
                        </label>

                        <select id="appointmentDuration">

                            <option value="15">15 minutes</option>

                            <option value="30">30 minutes</option>

                            <option value="45">45 minutes</option>

                            <option value="50" selected>
                                50 minutes
                            </option>

                            <option value="60">60 minutes</option>

                            <option value="90">90 minutes</option>

                            <option value="120">120 minutes</option>

                        </select>

                    </div>

                    <div class="provider-form-field">

                        <label for="appointmentBreak">
                            Break Between Appointments
                        </label>

                        <select id="appointmentBreak">

                            <option value="0">No break</option>

                            <option value="5">5 minutes</option>

                            <option value="10" selected>
                                10 minutes
                            </option>

                            <option value="15">15 minutes</option>

                            <option value="30">30 minutes</option>

                            <option value="60">60 minutes</option>

                        </select>

                    </div>

                    <div class="availability-preview">

                        <h4>Appointment Preview</h4>

                        <div id="generatedSlotsPreview">

                            Select dates to preview your schedule.

                        </div>

                        <p>
                            Estimated appointment slots:
                            <strong id="estimatedSlots">0</strong>
                        </p>

                    </div>

                </div>

            </div>

            <p class="timezone-label">

                All times are in Ghana time (GMT / UTC+00:00).

            </p>

            <button
                type="submit"
                id="publishAvailability"
                class="provider-primary-button"
                disabled
            >
                Publish Monthly Availability
            </button>

        </form>

    </section>

    <!-- Existing availability -->

    <section class="provider-section"
             id="existing-availability">

        <h2>Manage Existing Availability</h2>

        <p class="section-description">

            Review published appointment slots and remove
            unused availability where permitted.

        </p>

        <?php if (empty($availability)): ?>

            <div class="provider-empty-state">

                You have no published appointment slots.

            </div>

        <?php else: ?>

            <div class="availability-filters">

                <div class="provider-form-field">

                    <label for="filterAvailabilityMonth">
                        Filter by Month
                    </label>

                    <input
                        type="month"
                        id="filterAvailabilityMonth"
                    >

                </div>

                <div class="provider-form-field">

                    <label for="filterAvailabilityStatus">
                        Filter by Status
                    </label>

                    <select id="filterAvailabilityStatus">

                        <option value="all">All Slots</option>

                        <option value="available">Available</option>

                        <option value="booked">Booked</option>

                    </select>

                </div>

                <button
                    type="button"
                    id="clearAvailabilityFilters"
                    class="provider-outline-button"
                >
                    Clear Filters
                </button>

            </div>

            <div class="provider-table-wrapper">

                <table class="provider-table">

                    <thead>

                        <tr>

                            <th>Date</th>
                            <th>Time</th>
                            <th>Service</th>
                            <th>Status</th>
                            <th>Action</th>

                        </tr>

                    </thead>

                    <tbody id="availabilityTableBody">

                        <?php foreach ($availability as $slot): ?>

                            <?php
                                $isBooked =
                                    (int) $slot['is_booked'] === 1;
                            ?>

                            <tr
                                data-slot-date="<?= pdEscape($slot['slot_date']) ?>"
                                data-provider-id="<?= (int) $slot['provider_id'] ?>"
                                data-slot-status="<?= $isBooked ? 'booked' : 'available' ?>"
                            >

                                <td>

                                    <?= pdDate($slot['slot_date']) ?>

                                </td>

                                <td>

                                    <?= pdTime($slot['start_time']) ?>
                                    –
                                    <?= pdTime($slot['end_time']) ?>

                                </td>

                                <td>

                                    <?= pdEscape($slot['service_name']) ?>

                                </td>

                                <td>

                                    <span class="appointment-status <?= $isBooked ? 'status-booked' : 'status-available' ?>">

                                        <?= $isBooked ? 'Booked' : 'Available' ?>

                                    </span>

                                </td>

                                <td>

                                    <?php if (!$isBooked): ?>

                                        <button
                                            type="button"
                                            class="provider-danger-button"
                                            data-action="remove-slot"
                                            data-slot-id="<?= (int) $slot['slot_id'] ?>"
                                        >
                                            Remove
                                        </button>

                                    <?php else: ?>

                                        <span class="protected-slot">
                                            Protected
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </section>

    <!-- Appointment history -->

    <section class="provider-section"
             id="history">

        <h2>Appointment History</h2>

        <?php if (empty($appointmentHistory)): ?>

            <div class="provider-empty-state">

                You have no previous appointments.

            </div>

        <?php else: ?>

            <div class="appointment-grid">

                <?php foreach ($appointmentHistory as $appointment): ?>

                    <article class="appointment-card">

                        <div class="appointment-header">

                            <h3>

                                <?= pdEscape($appointment['student_name']) ?>

                            </h3>

                            <span class="appointment-status status-<?= pdEscape($appointment['status']) ?>">

                                <?= pdEscape(pdStatus($appointment['status'])) ?>

                            </span>

                        </div>

                        <p class="student-email">

                            <?= pdEscape($appointment['student_email']) ?>

                        </p>

                        <dl class="appointment-details">

                            <dt>Service</dt>

                            <dd>

                                <?= pdEscape($appointment['service_name']) ?>

                            </dd>

                            <dt>Provider</dt>

                            <dd>

                                <?= pdEscape($appointment['provider_name']) ?>

                            </dd>

                            <dt>Date</dt>

                            <dd>

                                <?= pdDate($appointment['slot_date']) ?>

                            </dd>

                            <dt>Time</dt>

                            <dd>

                                <?= pdTime($appointment['start_time']) ?>
                                –
                                <?= pdTime($appointment['end_time']) ?>

                            </dd>

                            <dt>Booking ID</dt>

                            <dd>

                                #<?= (int) $appointment['booking_id'] ?>

                            </dd>

                        </dl>

                        <?php if (!empty($appointment['cancelled_at'])): ?>

                            <p>

                                Cancelled on:

                                <?= pdEscape(
                                    date(
                                        'd F Y, g:i A',
                                        strtotime($appointment['cancelled_at'])
                                    )
                                ) ?>

                            </p>

                        <?php endif; ?>

                        <?php if ($appointment['status'] !== 'cancelled'): ?>

                            <div class="provider-notes">

                                <label
                                    for="notes-<?= (int) $appointment['booking_id'] ?>"
                                >
                                    Private Provider Notes
                                </label>

                                <textarea
                                    id="notes-<?= (int) $appointment['booking_id'] ?>"
                                    rows="3"
                                    maxlength="10000"
                                ><?= pdEscape($appointment['provider_notes'] ?? '') ?></textarea>

                                <button
                                    type="button"
                                    class="provider-outline-button"
                                    data-action="notes"
                                    data-booking-id="<?= (int) $appointment['booking_id'] ?>"
                                >
                                    Save Notes
                                </button>

                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <noscript>

        <p>

            JavaScript must be enabled to manage appointments
            and publish availability.

        </p>

    </noscript>

    <footer class="provider-footer">

        <p>Campus Platform | Campus Resources</p>

        <p>Provider Management Portal</p>

    </footer>

</main>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>