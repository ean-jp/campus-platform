
<!DOCTYPE html>
<html lang="en">

<!-- VIEW: list of campus services. ResourceController::servicesPage() checks the user is a verified Ashesi account, loads $services, then includes this file. -->
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Campus Resources | Campus Platform</title>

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

    <main class="container page booking-container resource-home">

        <!-- HOMEPAGE NAVIGATION -->

        <!-- link back to the main homepage (APP_BASE = the site's folder in the URL) -->
        <nav class="resource-home-navigation"
             aria-label="Homepage navigation">

            <a href="<?= APP_BASE ?>/shop/index.html"
               class="my-bookings-link resource-back-link">

                <span aria-hidden="true">&larr;</span>

                Back to Home

            </a>

        </nav>

        <header class="booking-header">

            <img
                src="<?= APP_BASE ?>/assets/images/ashesi-logo.png"
                alt="Ashesi University"
                class="booking-logo"
            >

            <h1>Campus Resources</h1>

            <p>
                Explore campus services and book an
                appointment with a service provider.
            </p>

            <a href="<?= APP_BASE ?>/resources/bookings"
               class="my-bookings-link">
                My Bookings
            </a>

        </header>

        <!-- AVAILABLE SERVICES -->

        <section class="booking-section">

            <h2 class="section-heading">
                Explore Available Services
            </h2>

            <div class="service-grid">

                <!-- show a message when there are no services, otherwise one card per service -->
                <?php if (empty($services)): ?>

                    <p class="empty-state">
                        No services are currently available.
                    </p>

                <?php else: ?>

                    <?php foreach ($services as $service): ?>

                        <a
                            href="<?= APP_BASE ?>/resources/services/<?= (int) $service['id'] ?>/book"
                            class="service-card resource-service-link"
                        >

                            <h3>
                                <!-- htmlspecialchars = print text safely (stops XSS) -->
                                <?= htmlspecialchars(
                                    $service['name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </h3>

                            <p>
                                <?= htmlspecialchars(
                                    $service['description'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <span class="service-card-action">

                                Book a Session

                                <span aria-hidden="true">
                                    &rarr;
                                </span>

                            </span>

                        </a>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

        </section>

        <!-- APPOINTMENT MANAGEMENT -->

        <div class="resource-help">

            <h3>Manage your appointments</h3>

            <p>
                Already booked an appointment?
                Visit My Bookings to view and manage
                your appointments.
            </p>

            <a href="<?= APP_BASE ?>/resources/bookings"
               class="my-bookings-link">
                View My Bookings
            </a>

        </div>

        <footer class="booking-footer">
            Campus Platform | Campus Resources
        </footer>

    </main>

    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>

</html>
