<?php
$navPrefix = strpos(
    str_replace('\\', '/', $_SERVER['SCRIPT_NAME']),
    '/markets/'
) !== false ? '../' : '';
?>
<nav>
    <a href="<?= $navPrefix ?>index.php">Home</a> |
    <a href="<?= $navPrefix ?>markets/index.php">Markets</a> |
    <a href="<?= $navPrefix ?>orders.php">Orders</a> |
    <a href="<?= $navPrefix ?>providers.php">Providers</a>
</nav>
