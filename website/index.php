<?php
require __DIR__ . '/user/auth.php';
startUserSession();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - Compute Market</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <header>
        <h1>Compute Market</h1>
        <?php require __DIR__ . '/nav.php'; ?>
    </header>

    <main>
        <h2>Welcome to Compute Market!</h2>
        <p>Explore computing resources and available markets.</p>
    </main>
</body>
</html>
