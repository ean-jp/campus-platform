<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Service Providers</title>
    <link rel="icon" href="/campus-platform-fused/public/assets/images/ashesi-logo.png">
    <link rel="stylesheet" href="/campus-platform-fused/public/assets/css/styles.css">
    <link rel="stylesheet" href="/campus-platform-fused/public/assets/css/resources.css">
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

                <a href="/campus-platform-fused/public/resources/providers/<?= (int) $provider["id"] ?>/slots">
                    View Availability
                </a>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

    <p>
        <a href="/campus-platform-fused/public/resources">Back to Services</a>
    </p>

</div></main>
    <script src="/campus-platform-fused/public/assets/js/ui.js"></script>
    <script src="/campus-platform-fused/public/assets/js/api.js"></script>
    <script src="/campus-platform-fused/public/assets/js/shop-common.js"></script>
    <script>if (window.Shop && Shop.bootChrome) Shop.bootChrome('resources');</script>
</body>
</html>