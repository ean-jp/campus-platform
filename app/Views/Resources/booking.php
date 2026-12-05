<?php

// VIEW (template) for the booking page. ResourceController::bookingPage() checks access, loads $service,
// then "require"s this file. Text from the database is escaped with htmlspecialchars before it is printed (stops XSS).
$serviceId = (int) $service['id'];

$serviceName = htmlspecialchars(
    $service['name'],
    ENT_QUOTES,
    'UTF-8'
);

$serviceDescription = htmlspecialchars(
    $service['description'],
    ENT_QUOTES,
    'UTF-8'
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title><?= $serviceName ?> | Campus Platform</title>

    <link rel="preconnect"
          href="https://fonts.googleapis.com">

    <link rel="preconnect"
          href="https://fonts.gstatic.com"
          crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/styles.css">

    <link rel="stylesheet"
          href="<?= APP_BASE ?>/assets/css/resources.css">

    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
</head>

<body class="resources-page">

    <!-- data-* attributes pass values from PHP to booking-calendar.js (read with element.dataset) -->
    <main
        class="container page booking-container"
        id="bookingApp"
        data-service-id="<?= $serviceId ?>"
        data-service-name="<?= $serviceName ?>"
    >

        <!-- PAGE HEADER -->

        <header class="booking-header">

            <img
                src="<?= APP_BASE ?>/assets/images/ashesi-logo.png"
                alt="Ashesi University"
                class="booking-logo"
            >

            <h1><?= $serviceName ?></h1>

            <p><?= $serviceDescription ?></p>

            <div class="booking-header-actions">

                <a href="<?= APP_BASE ?>/resources"
                   class="my-bookings-link">
                    &larr; Back to Campus Resources
                </a>

                <a href="<?= APP_BASE ?>/resources/bookings"
                   class="my-bookings-link">
                    My Bookings
                </a>

            </div>

        </header>

        <!-- SELECTED SERVICE -->

        <div class="selected-service-banner">

            <span>Selected Service</span>

            <strong><?= $serviceName ?></strong>

            <a href="<?= APP_BASE ?>/resources">
                Change Service
            </a>

        </div>

        <!-- STAFF SELECTION -->

        <section class="booking-section">

            <h2 class="section-heading">
                1. Select Staff

                <span class="optional-label">
                    (Optional)
                </span>
            </h2>

            <label for="providerSelect">
                Preferred service provider
            </label>

            <select
                id="providerSelect"
                class="booking-select"
                disabled
            >

                <option value="">
                    Anyone
                </option>

            </select>

            <p class="field-description">
                Select a preferred staff member or choose
                Anyone to view all available appointments.
            </p>

        </section>

        <!-- DATE AND TIME SELECTION -->

        <section class="booking-section">

            <h2 class="section-heading">
                2. Select Date and Time
            </h2>

            <div class="calendar-layout">

                <!-- CALENDAR -->

                <div class="calendar-panel">

                    <h3>Date</h3>

                    <div class="calendar-navigation">

                        <button
                            type="button"
                            id="previousMonth"
                            class="calendar-nav-button"
                            aria-label="Previous month"
                        >
                            &#8249;
                        </button>

                        <div class="calendar-selectors">

                            <select
                                id="monthSelect"
                                aria-label="Select month"
                            >
                                <option value="1">January</option>
                                <option value="2">February</option>
                                <option value="3">March</option>
                                <option value="4">April</option>
                                <option value="5">May</option>
                                <option value="6">June</option>
                                <option value="7">July</option>
                                <option value="8">August</option>
                                <option value="9">September</option>
                                <option value="10">October</option>
                                <option value="11">November</option>
                                <option value="12">December</option>
                            </select>

                            <select
                                id="yearSelect"
                                aria-label="Select year"
                            ></select>

                        </div>

                        <button
                            type="button"
                            id="nextMonth"
                            class="calendar-nav-button"
                            aria-label="Next month"
                        >
                            &#8250;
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

                    <div
                        class="calendar-days"
                        id="calendarDays"
                        aria-label="Calendar dates"
                    ></div>

                    <div class="calendar-legend">

                        <span>
                            <i class="legend-available"></i>
                            Available
                        </span>

                        <span>
                            <i class="legend-unavailable"></i>
                            Unavailable
                        </span>

                        <span>
                            <i class="legend-selected"></i>
                            Selected
                        </span>

                    </div>

                </div>

                <!-- AVAILABLE TIMES -->

                <div class="time-panel">

                    <h3>Available Times</h3>

                    <p id="selectedDateLabel">
                        Select an available date.
                    </p>

                    <div
                        class="time-grid"
                        id="timeSlots"
                    >

                        <p class="empty-state">
                            Available appointment times
                            will appear here.
                        </p>

                    </div>

                </div>

            </div>

            <p class="timezone-label">
                All times are in Ghana time
                (GMT / UTC+00:00).
            </p>

        </section>

        <!-- STUDENT INFORMATION -->

        <section class="booking-section">

            <h2 class="section-heading">
                3. Your Details
            </h2>

            <div class="student-details-grid">

                <div class="form-field">

                    <label for="studentName">
                        Full Name
                    </label>

                    <input
                        type="text"
                        id="studentName"
                        placeholder="Loading your name..."
                        readonly
                    >

                </div>

                <div class="form-field">

                    <label for="studentEmail">
                        Ashesi Email
                    </label>

                    <input
                        type="email"
                        id="studentEmail"
                        placeholder="Loading your email..."
                        readonly
                    >

                </div>

            </div>

            <p class="field-description">
                Your details are automatically retrieved
                from your authenticated account.
            </p>

        </section>

        <!-- BOOKING SUMMARY -->

        <section class="booking-section">

            <h2 class="section-heading">
                4. Review Your Appointment
            </h2>

            <div class="booking-summary">

                <div class="summary-row">

                    <span>Service</span>

                    <strong id="summaryService">
                        <?= $serviceName ?>
                    </strong>

                </div>

                <div class="summary-row">

                    <span>Staff</span>

                    <strong id="summaryProvider">
                        Anyone
                    </strong>

                </div>

                <div class="summary-row">

                    <span>Date</span>

                    <strong id="summaryDate">
                        Not selected
                    </strong>

                </div>

                <div class="summary-row">

                    <span>Time</span>

                    <strong id="summaryTime">
                        Not selected
                    </strong>

                </div>

                <div class="summary-row">

                    <span>Duration</span>

                    <strong id="summaryDuration">
                        --
                    </strong>

                </div>

            </div>

            <div
                id="bookingFeedback"
                class="booking-feedback"
                role="status"
                aria-live="polite"
                hidden
            ></div>

            <button
                type="button"
                id="bookAppointment"
                class="book-appointment-button"
                disabled
            >
                Book Appointment
            </button>

            <p class="confirmation-note">
                A confirmation email will be sent to
                your verified Ashesi email after booking,
                provided email delivery succeeds.
            </p>

        </section>

        <noscript>
            JavaScript is required to use the booking calendar.
        </noscript>

        <footer class="booking-footer">
            Campus Platform | Campus Resources
        </footer>

    </main>

    <!-- the calendar script: loads free slots for the month with fetch() and books one -->
    <script
        src="<?= APP_BASE ?>/assets/js/booking-calendar.js"
        defer
    ></script>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <!-- shared header/menu from the shop pages -->
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>