<?php
$navPrefix = strpos(
    str_replace('\\', '/', $_SERVER['SCRIPT_NAME']),
    '/markets/'
) !== false || strpos(
    str_replace('\\', '/', $_SERVER['SCRIPT_NAME']),
    '/user/'
) !== false ? '../' : '';
$loggedIn = isset($_SESSION['user_id']);
?>
<nav>
    <a href="<?= $navPrefix ?>index.php">Home</a> |
    <a href="<?= $navPrefix ?>markets/index.php">Markets</a> |
    <a href="<?= $navPrefix ?>providers.php">Providers</a> |
    <a href="<?= $navPrefix ?>orders.php">Orders</a>
    <?php if (!$loggedIn): ?>
        | <a href="<?= $navPrefix ?>user/register.php">Register</a> |
        <a href="<?= $navPrefix ?>user/login.php">Log In</a>
    <?php else: ?>
        | <a href="<?= $navPrefix ?>user/profile.php">Profile</a> |
        <a href="<?= $navPrefix ?>user/wallet.php">Wallet</a> |
        <a href="<?= $navPrefix ?>user/logout.php">Log Out</a>
    <?php endif; ?>
</nav>
