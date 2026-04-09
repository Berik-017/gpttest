<?php
/**
 * manual_open.php — Экстренное ручное открытие турникета
 * Вызывается из admin.php через AJAX
 */

declare(strict_types=1);

define('DB_HOST', 'localhost');
define('DB_NAME', 'turnstile_db');
define('DB_USER', 'root');
define('DB_PORT', '3307');
define('DB_PASS', '');
define('LOG_FILE', __DIR__ . '/error.log');

function logMessage(string $level, string $message): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] [' . $level . '] ' . $message . PHP_EOL;
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function jsonResponse(int $code, string $status, string $message): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, 'error', 'Method Not Allowed');
}

try {
    $dsn = sprintf('mysql:host=%s;port=3307;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $stmt = $pdo->prepare("SELECT `value` FROM `settings` WHERE `key` IN ('controller_ip', 'controller_port')");
    $stmt->execute();
    $settings = [];
    while ($row = $stmt->fetch()) {
        $settings[$row['key']] = $row['value'];
    }

    $controllerIp   = $settings['controller_ip']   ?? '192.168.1.201';
    $controllerPort = (int) ($settings['controller_port'] ?? 4370);

    require_once __DIR__ . '/vendor/autoload.php';

    $zk = new Rats\Zkteco\Lib\ZKTeco($controllerIp, $controllerPort);

    if (!$zk->connect()) {
        throw new RuntimeException("Нет соединения с контроллером {$controllerIp}:{$controllerPort}");
    }

    $zk->unLock(3000);
    $zk->disconnect();

    logMessage('INFO', "Экстренное открытие турникета выполнено | IP={$controllerIp}");
    jsonResponse(200, 'ok', 'Турникет открыт');

} catch (\Throwable $e) {
    logMessage('ERROR', 'manual_open.php: ' . $e->getMessage());
    jsonResponse(500, 'error', $e->getMessage());
}
