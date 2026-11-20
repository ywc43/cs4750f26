<?php
$navPrefix = strpos(
    str_replace('\\', '/', $_SERVER['SCRIPT_NAME']),
    '/markets/'
) !== false || strpos(
    str_replace('\\', '/', $_SERVER['SCRIPT_NAME']),
    '/user/'
) !== false ? '../' : '';
?>
<nav>
    <a href="<?= $navPrefix ?>index.php">Home</a> |
    <a href="<?= $navPrefix ?>markets/index.php">Markets</a> |
    <a href="<?= $navPrefix ?>orders.php">Orders</a> |
    <a href="<?= $navPrefix ?>providers.php">Providers</a> |
    <a href="<?= $navPrefix ?>user/register.php">Register</a>
</nav>
