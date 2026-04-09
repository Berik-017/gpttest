<?php
/**
 * callback.php — Обработчик webhook от платёжной системы Kaspi
 * Принимает POST-запрос, обновляет БД и открывает турникет ZKTeco C3-100
 */

declare(strict_types=1);

// ─── Конфигурация подключения к БД ────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'turnstile_db');
define('DB_USER', 'root');
define('DB_PORT', '3307');
define('DB_PASS', '');
define('LOG_FILE', __DIR__ . '/error.log');

// ─── Вспомогательные функции ──────────────────────────────────────────────

function logError(string $message): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

function jsonResponse(int $code, string $status, string $message): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $status, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=3307;dbname=%s;charset=utf8mb4',
            DB_HOST,
            DB_NAME
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function getSetting(string $key): ?string
{
    $stmt = getPdo()->prepare('SELECT `value` FROM `settings` WHERE `key` = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch();
    return $row ? (string) $row['value'] : null;
}

// ─── Основная логика ──────────────────────────────────────────────────────

// Только POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, 'error', 'Method Not Allowed');
}

// Читаем тело запроса
$rawBody = file_get_contents('php://input');
if (empty($rawBody)) {
    logError('callback.php: пустое тело запроса');
    jsonResponse(400, 'error', 'Empty request body');
}

// Декодируем JSON
$data = json_decode($rawBody, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    logError('callback.php: невалидный JSON — ' . json_last_error_msg() . ' | raw: ' . $rawBody);
    jsonResponse(400, 'error', 'Invalid JSON');
}

// Проверяем обязательные поля
$txnId = $data['txn_id']    ?? ($data['kaspi_transaction_id'] ?? null);
$status = $data['status']   ?? null;
$amount = $data['amount']   ?? null;

if (!$txnId || !$status) {
    logError('callback.php: отсутствуют обязательные поля | data: ' . $rawBody);
    jsonResponse(400, 'error', 'Missing required fields: txn_id, status');
}

// Нормализуем статус
$status = strtolower(trim($status));
if (!in_array($status, ['pending', 'success', 'failed'], true)) {
    logError("callback.php: неизвестный статус '{$status}'");
    jsonResponse(400, 'error', 'Unknown status value');
}

try {
    $pdo = getPdo();

    // Ищем платёж по kaspi_transaction_id
    $stmt = $pdo->prepare(
        'SELECT `id`, `status` FROM `payments` WHERE `kaspi_transaction_id` = ? LIMIT 1'
    );
    $stmt->execute([$txnId]);
    $payment = $stmt->fetch();

    if (!$payment) {
        // Создаём новую запись, если она ещё не существует
        $stmt = $pdo->prepare(
            'INSERT INTO `payments` (`status`, `amount`, `kaspi_transaction_id`)
             VALUES (?, ?, ?)'
        );
        $stmt->execute([$status, $amount ?? 0, $txnId]);
        $paymentId = (int) $pdo->lastInsertId();
    } else {
        $paymentId = (int) $payment['id'];
        // Обновляем статус
        $stmt = $pdo->prepare(
            'UPDATE `payments` SET `status` = ? WHERE `id` = ?'
        );
        $stmt->execute([$status, $paymentId]);
    }

    // Если платёж успешен — открываем турникет
    if ($status === 'success') {
        $controllerIp   = getSetting('controller_ip')   ?? '192.168.1.201';
        $controllerPort = (int) (getSetting('controller_port') ?? 4370);

        try {
            // Подключаемся к ZKTeco C3-100 через библиотеку rats/zkteco
            // Установка: composer require rats/zkteco
            require_once __DIR__ . '/vendor/autoload.php';

            $zk = new Rats\Zkteco\Lib\ZKTeco($controllerIp, $controllerPort);

            if (!$zk->connect()) {
                throw new RuntimeException(
                    "Не удалось подключиться к контроллеру {$controllerIp}:{$controllerPort}"
                );
            }

            // Открыть замок на 3000 мс (3 секунды)
            $zk->unLock(3000);
            $zk->disconnect();

        } catch (\Throwable $e) {
            logError(
                "callback.php: ошибка управления турникетом | payment_id={$paymentId} | " .
                $e->getMessage()
            );
            // Платёж уже помечен успешным — возвращаем 200, но логируем сбой железа
            jsonResponse(200, 'partial', 'Payment recorded but turnstile error: ' . $e->getMessage());
        }
    }

    jsonResponse(200, 'ok', "Payment {$paymentId} updated to '{$status}'");

} catch (\Throwable $e) {
    logError('callback.php: DB error | ' . $e->getMessage() . ' | trace: ' . $e->getTraceAsString());
    jsonResponse(500, 'error', 'Internal server error');
}
