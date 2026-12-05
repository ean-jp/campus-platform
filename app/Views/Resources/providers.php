<!DOCTYPE html>
<html lang="en">

<!-- VIEW: providers for one service ($filteredProviders from ResourceController::providersPage()). Every value is printed through htmlspecialchars (stops XSS). -->
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Service Providers</title>
    <link rel="icon" href="<?= APP_BASE ?>/assets/images/ashesi-logo.png">
    <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/styles.css">
    <link rel="stylesheet" href="<?= APP_BASE ?>/assets/css/resources.css">
</head>

<body class="resources-page">
<main class="container page"><div class="booking-container">

    <h1>
        <?= htmlspecialchars($selectedService, ENT_QUOTES, "UTF-8") ?>
    </h1>

    <p>Select a provider to view available appointments.</p>

    <?php if (empty($filteredProviders)): ?>

        <p>No providers available for this service.</p>

    <?php else: ?>

        <!-- one card per provider, with a link to their free slots ((int) = number only) -->
        <?php foreach ($filteredProviders as $provider): ?>

            <div class="provider-card">

                <h2>
                    <?= htmlspecialchars($provider["name"], ENT_QUOTES, "UTF-8") ?>
                </h2>

                <p>
                    <?= htmlspecialchars($selectedService, ENT_QUOTES, "UTF-8") ?>
                </p>

                <?php if (!empty($provider["bio"])): ?>

                    <p>
                        <?= htmlspecialchars($provider["bio"], ENT_QUOTES, "UTF-8") ?>
                    </p>

                <?php endif; ?>

                <a href="<?= APP_BASE ?>/resources/providers/<?= (int) $provider["id"] ?>/slots">
                    View Availability
                </a>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="<?= APP_BASE ?>/resources">Back to Services</a>
    </p>

</div></main>
    <script src="<?= APP_BASE ?>/assets/js/ui.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/api.js"></script>
    <script src="<?= APP_BASE ?>/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>
</html>