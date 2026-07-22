<?php
/**
 * send_push_notifications.php
 *
 * Web-push dispatcher using the minishlink/web-push library.
 *
 * SETUP (one-time):
 *   1. Generate VAPID keys:
 *        vendor/bin/vapid-generate-keys
 *      or use: https://web-push-codelab.glitch.me/
 *
 *   2. Add these lines to your .env file:
 *        VAPID_PUBLIC_KEY=<your base64url public key>
 *        VAPID_PRIVATE_KEY=<your base64url private key>
 *        VAPID_SUBJECT=mailto:notifi.auth@gmail.com
 *
 *   3. Add the public key to your service worker registration in dashboard.js:
 *        applicationServerKey: '<your VAPID_PUBLIC_KEY>'
 *
 * This file can be called via cron or admin panel.
 * When VAPID keys are not configured, it logs a warning and exits silently
 * rather than crashing — so approval flows are never broken.
 */

require_once 'session_config.php';
require_once 'config.php';

// Restrict to CLI or admin-only web access
if (php_sapi_name() !== 'cli') {
    require_once 'database.php';
    if (!isset($_SESSION['user_id'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    $stmt = $conn->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$u || $u['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

$vapid_public  = $_ENV['VAPID_PUBLIC_KEY']  ?? '';
$vapid_private = $_ENV['VAPID_PRIVATE_KEY'] ?? '';
$vapid_subject = $_ENV['VAPID_SUBJECT']     ?? 'mailto:notifi.auth@gmail.com';

if (empty($vapid_public) || empty($vapid_private)) {
    $msg = 'Web push skipped: VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY not set in .env. '
         . 'Generate keys with: vendor/bin/vapid-generate-keys';
    error_log($msg);
    if (php_sapi_name() === 'cli') echo $msg . PHP_EOL;
    exit(0);
}

if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    $msg = 'Web push not available: vendor/autoload.php missing. '
         . 'Run "composer install" on the server to enable push notifications.';
    error_log($msg);
    if (php_sapi_name() === 'cli') echo $msg . PHP_EOL;
    if (php_sapi_name() !== 'cli') {
        http_response_code(503);
        echo json_encode(['error' => 'Push notifications not configured. Run composer install.']);
    }
    exit(0);
}
require 'vendor/autoload.php';

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

include 'database.php';

$auth = [
    'VAPID' => [
        'subject'    => $vapid_subject,
        'publicKey'  => $vapid_public,
        'privateKey' => $vapid_private,
    ],
];

$webPush = new WebPush($auth);

// Fetch the notification body from $_GET['message'] or use a default
$payload = json_encode([
    'title' => $_GET['title']   ?? 'Deadline Reminder',
    'body'  => $_GET['message'] ?? 'You have a new notification from NotiFi.',
]);

$result = $conn->query("SELECT * FROM push_subscriptions");
$sent = $failed = 0;

while ($row = $result->fetch_assoc()) {
    // push_subscriptions stores raw JSON from the browser's PushSubscription object
    $sub_data = json_decode($row['subscription'], true);
    if (!$sub_data || empty($sub_data['endpoint'])) continue;

    $subscription = Subscription::create([
        'endpoint'  => $sub_data['endpoint'],
        'publicKey' => $sub_data['keys']['p256dh'] ?? ($row['p256dh'] ?? ''),
        'authToken' => $sub_data['keys']['auth']   ?? ($row['auth']   ?? ''),
    ]);

    $report = $webPush->sendOneNotification($subscription, $payload);
    if ($report->isSuccess()) {
        $sent++;
    } else {
        $failed++;
        error_log("Web push failed to {$row['endpoint']}: " . $report->getReason());
    }
}

$summary = "Web push: {$sent} sent, {$failed} failed.";
error_log($summary);
if (php_sapi_name() === 'cli') echo $summary . PHP_EOL;