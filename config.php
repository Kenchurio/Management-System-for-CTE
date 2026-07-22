<?php
// config.php - Central configuration file
// ⚠️  NEVER commit this file to version control if it contains real credentials.
//
// HOW IT WORKS:
//   Credentials are loaded from the .env file sitting next to this file.
//   The hardcoded fallbacks below are intentionally blank/safe so the app
//   fails loudly rather than silently exposing secrets if .env is missing.

// ─── .env loader ─────────────────────────────────────────────────────────────
$_envFile = __DIR__ . '/.env';
if (file_exists($_envFile)) {
    foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
        $_line = trim($_line);
        if ($_line === '' || $_line[0] === '#' || !str_contains($_line, '=')) continue;
        [$_key, $_val] = array_map('trim', explode('=', $_line, 2));
        if (strlen($_val) >= 2 &&
            (($_val[0] === '"' && str_ends_with($_val, '"')) ||
             ($_val[0] === "'" && str_ends_with($_val, "'")))) {
            $_val = substr($_val, 1, -1);
        }
        $_ENV[$_key] = $_SERVER[$_key] = $_val;
        putenv("$_key=$_val");
    }
    unset($_envFile, $_line, $_key, $_val);
}

// ─── Database ────────────────────────────────────────────────────────────────
define('DB_SERVER',   $_ENV['DB_SERVER']   ?? 'localhost');
define('DB_USERNAME', $_ENV['DB_USERNAME'] ?? 'root');
define('DB_PASSWORD', $_ENV['DB_PASSWORD'] ?? '');
define('DB_NAME',     $_ENV['DB_NAME']     ?? 'cte_system');

// ─── Gmail / PHPMailer ───────────────────────────────────────────────────────
// Real credentials must live in .env — fallbacks are intentionally blank.
define('MAIL_HOST',      $_ENV['MAIL_HOST']      ?? 'smtp.gmail.com');
define('MAIL_PORT',      (int)($_ENV['MAIL_PORT'] ?? 587));
define('MAIL_USERNAME',  $_ENV['MAIL_USERNAME']   ?? '');
define('MAIL_PASSWORD',  $_ENV['MAIL_PASSWORD']   ?? '');
define('MAIL_FROM',      $_ENV['MAIL_FROM']       ?? '');
define('MAIL_FROM_NAME', $_ENV['MAIL_FROM_NAME']  ?? 'NotiFi');

// ─── Semaphore SMS ───────────────────────────────────────────────────────────
// Real API key must live in .env — fallback is intentionally blank.
define('SEMAPHORE_API_KEY',     $_ENV['SEMAPHORE_API_KEY']     ?? '');
define('SEMAPHORE_SENDER_NAME', $_ENV['SEMAPHORE_SENDER_NAME'] ?? 'NotiFi');
