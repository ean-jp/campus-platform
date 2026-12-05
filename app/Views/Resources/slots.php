<?php

declare(strict_types=1);

// VIEW: one provider's free time slots, grouped by day ($groupedSlots comes from ResourceController::slotsPage()).
// Escape text before printing it in HTML (stops XSS).
function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Appointment Availability | Campus Platform</title>

    <script src="<?= APP_BASE ?>/assets/js/resources.js" defer></script>

    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
    <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/styles.css">
    <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/resources.css">
</head>

<body class="resources-page">

    <header>

        <h1>Appointment Availability</h1>

        <nav>

            <a href="<?= APP_BASE ?>/resources">Campus Resources</a>

            |

            <a href="<?= APP_BASE ?>/resources/bookings">My Bookings</a>

        </nav>

    </header>

    <hr>

    <main class="container page"><div class="booking-container">

        <div id="resource-message" role="status"></div>

        <h2>
            <?= escapeHtml($provider["name"]) ?>
        </h2>

        <p>
            <strong>Service:</strong>
            <?= escapeHtml($provider["service_name"]) ?>
        </p>

        <p>Select an available appointment date and time.</p>

        <?php if (empty($groupedSlots)): ?>

            <p>No appointments are currently available.</p>

        <?php else: ?>

            <!-- one block per day, one button per free slot -->
            <?php foreach ($groupedSlots as $date => $slots): ?>

                <section class="appointment-day">

                    <h3>
                        <?= escapeHtml(
                            date("l, F j, Y", strtotime($date))
                        ) ?>
                    </h3>

                    <div class="time-slots">

                        <!-- resources.js reads data-slot-id and POSTs the booking -->
                        <?php foreach ($slots as $slot): ?>

                            <button
                                type="button"
                                data-slot-id="<?= (int) $slot["id"] ?>"
                            >
                                <?= escapeHtml(
                                    date(
                                        "g:i A",
                                        strtotime($slot["start_time"])
                                    )
                                ) ?>

                                -

                                <?= escapeHtml(
                                    date(
                                        "g:i A",
                                        strtotime($slot["end_time"])
                                    )
                                ) ?>
                            </button>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endforeach; ?>

        <?php endif; ?>

        <hr>

        <p>
            <a href="<?= APP_BASE ?>/resources/services/<?= (int) $provider["service_id"] ?>/providers">
                Back to Providers
            </a>
        </p>

        <p>
            <a href="<?= APP_BASE ?>/resources">Back to Services</a>
        </p>

    </div></main>

    <footer>
        <p>Campus Platform | Campus Resources</p>
    </footer>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>