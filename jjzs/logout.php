<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

Auth::logout();
header('Location: ' . BASE_URL . '/login.php', true, 302);
