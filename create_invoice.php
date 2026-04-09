<?php
/**
 * create_invoice.php — Создание платёжного инвойса в Kaspi
 *
 * Принимает POST JSON: { "amount": 500 }
 * Возвращает JSON:     { "payment_id": 42, "payment_url": "https://..." }
 *
 * ⚠️  Реализацию вызова Kaspi API подставьте согласно документации вашего
 *     мерчант-аккаунта. Ниже — скелет с заглушкой.
 */

declare(strict_types=1);

define('DB_HOST', 'localhost');
define('DB_NAME', 'turnstile_db');
define('DB_USER', 'root');
define('DB_PORT', '3307');
define('DB_PASS', '');

// Kaspi merchant credentials (задать в реальном проекте)
define('KASPI_MERCHANT_ID', 'YOUR_MERCHANT_ID');
define('KASPI_SECRET_KEY',  'YOUR_SECRET_KEY');

header('Content-Type: application/json; charset=utf-8');

function jsonOut(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonOut(405, ['status' => 'error', 'message' => 'Method Not Allowed']);
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);
$amount = (float) ($body['amount'] ?? 0);

if ($amount <= 0) {
    jsonOut(400, ['status' => 'error', 'message' => 'Invalid amount']);
}

try {
    $dsn = sprintf('mysql:host=%s;port=3307;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // 1. Создаём запись платежа со статусом pending
    $stmt = $pdo->prepare(
        "INSERT INTO `payments` (`status`, `amount`) VALUES ('pending', ?)"
    );
    $stmt->execute([$amount]);
    $paymentId = (int) $pdo->lastInsertId();

    // 2. Вызов Kaspi API для получения ссылки на оплату
    //    Документация: https://kaspi.kz/merchantpay/
    //
    //    Пример (псевдокод, адаптируйте под реальный SDK/REST):
    //
    //    $kaspiResponse = callKaspiApi([
    //        'merchant_id' => KASPI_MERCHANT_ID,
    //        'order_id'    => 'order_' . $paymentId,
    //        'amount'      => $amount,
    //        'description' => 'Оплата входа',
    //        'callback'    => 'https://yourdomain.com/callback.php',
    //    ]);
    //    $paymentUrl = $kaspiResponse['payment_url'];
    //    $txnId      = $kaspiResponse['txn_id'];
    //
    //    // Обновляем kaspi_transaction_id
    //    $pdo->prepare("UPDATE payments SET kaspi_transaction_id = ? WHERE id = ?")
    //        ->execute([$txnId, $paymentId]);

    // ── ЗАГЛУШКА: генерируем тестовую ссылку ────────────────────────────
    $paymentUrl = 'https://pay.kaspi.kz/pay/stub?order=order_' . $paymentId
                . '&amount=' . $amount
                . '&merchant=' . KASPI_MERCHANT_ID;
    // ────────────────────────────────────────────────────────────────────

    jsonOut(200, [
        'status'      => 'ok',
        'payment_id'  => $paymentId,
        'payment_url' => $paymentUrl,
    ]);

} catch (\Throwable $e) {
    jsonOut(500, ['status' => 'error', 'message' => $e->getMessage()]);
}
