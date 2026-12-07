<?php
if (file_exists(__DIR__ . '/db_dev.php')) {
    require_once __DIR__ . '/db_dev.php';
} else {
    require_once __DIR__ . '/db_prod.php';
}
?>