<?php
require __DIR__ . '/common.php';
if ($post) {
    $_SESSION = [];
    session_destroy();
}
go('./');
