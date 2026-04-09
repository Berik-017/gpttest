<?php
/**
 * index.php — Страница оплаты на планшете у турникета
 */

declare(strict_types=1);

define('DB_HOST', 'localhost');
define('DB_NAME', 'turnstile_db');
define('DB_USER', 'root');
define('DB_PORT', '3307');
define('DB_PASS', '');

function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=3307;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

// ── AJAX: проверка статуса платежа ────────────────────────────────────────
if (isset($_GET['check_payment']) && isset($_GET['payment_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $paymentId = (int) $_GET['payment_id'];
    try {
        $stmt = getPdo()->prepare(
            'SELECT `status` FROM `payments` WHERE `id` = ? LIMIT 1'
        );
        $stmt->execute([$paymentId]);
        $row = $stmt->fetch();
        echo json_encode(['status' => $row['status'] ?? 'not_found']);
    } catch (\Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// Получаем цену из настроек
try {
    $stmt = getPdo()->prepare("SELECT `value` FROM `settings` WHERE `key` = 'entry_price'");
    $stmt->execute();
    $entryPrice = (int) ($stmt->fetchColumn() ?: 500);
} catch (\Throwable) {
    $entryPrice = 500;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <title>Оплата входа</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg:        #050508;
      --surface:   #0f1018;
      --border:    #1e2030;
      --accent:    #4ade80;
      --accent2:   #3b82f6;
      --text:      #f1f5f9;
      --muted:     #475569;
      --danger:    #ef4444;
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    html, body {
      width: 100%; height: 100%;
      background: var(--bg);
      color: var(--text);
      font-family: 'Inter', sans-serif;
      overflow: hidden;
      user-select: none;
      -webkit-user-select: none;
    }

    /* ── Фоновая сетка ── */
    body::before {
      content: '';
      position: fixed; inset: 0;
      background-image:
        linear-gradient(rgba(255,255,255,.025) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255,255,255,.025) 1px, transparent 1px);
      background-size: 48px 48px;
      pointer-events: none;
    }

    /* ── Экраны ── */
    .screen {
      position: fixed; inset: 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 2rem;
      transition: opacity .35s ease, transform .35s ease;
    }
    .screen.hidden {
      opacity: 0;
      pointer-events: none;
      transform: scale(.97);
    }

    /* ══ Экран 1: кнопка оплаты ══ */
    #screen-pay {
      gap: 2.5rem;
    }
    .logo-area {
      text-align: center;
    }
    .logo-icon {
      font-size: 3.5rem;
      line-height: 1;
      margin-bottom: .75rem;
      filter: drop-shadow(0 0 24px rgba(74,222,128,.35));
    }
    .logo-title {
      font-family: 'Unbounded', sans-serif;
      font-size: 1rem;
      font-weight: 400;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--muted);
    }

    .divider {
      width: 1px;
      height: 48px;
      background: linear-gradient(to bottom, transparent, var(--border), transparent);
    }

    .btn-pay {
      position: relative;
      background: linear-gradient(135deg, #16a34a, #15803d);
      border: none;
      border-radius: 24px;
      cursor: pointer;
      padding: 0;
      width: min(480px, 100%);
      overflow: hidden;
      box-shadow:
        0 0 0 1px rgba(74,222,128,.2),
        0 24px 64px rgba(22,163,74,.3);
      transition: transform .15s, box-shadow .15s;
      -webkit-tap-highlight-color: transparent;
    }
    .btn-pay:active {
      transform: scale(.97);
      box-shadow: 0 8px 24px rgba(22,163,74,.2);
    }
    .btn-pay-inner {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 2.25rem 2rem;
      gap: .4rem;
    }
    .btn-pay-label {
      font-family: 'Unbounded', sans-serif;
      font-size: clamp(1.1rem, 4vw, 1.4rem);
      font-weight: 700;
      color: #fff;
      letter-spacing: -.01em;
    }
    .btn-pay-price {
      font-family: 'Unbounded', sans-serif;
      font-size: clamp(2.5rem, 10vw, 3.5rem);
      font-weight: 900;
      color: #fff;
      letter-spacing: -.04em;
      line-height: 1;
    }
    .btn-pay-currency {
      font-size: .7em;
      font-weight: 700;
      opacity: .8;
      margin-left: .15em;
    }
    /* Shimmer */
    .btn-pay::after {
      content: '';
      position: absolute;
      top: 0; left: -100%;
      width: 60%; height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,.12), transparent);
      animation: shimmer 3s infinite;
    }
    @keyframes shimmer {
      0%   { left: -100%; }
      40%  { left: 160%; }
      100% { left: 160%; }
    }

    .hint {
      font-size: .8rem;
      color: var(--muted);
      text-align: center;
      line-height: 1.5;
    }

    /* ══ Экран 2: QR-код ══ */
    #screen-qr {
      gap: 2rem;
    }
    .qr-header {
      text-align: center;
    }
    .qr-title {
      font-family: 'Unbounded', sans-serif;
      font-size: clamp(1rem, 3.5vw, 1.3rem);
      font-weight: 700;
      letter-spacing: -.02em;
      margin-bottom: .4rem;
    }
    .qr-subtitle {
      font-size: .85rem;
      color: var(--muted);
    }

    .qr-wrapper {
      position: relative;
      background: #fff;
      border-radius: 24px;
      padding: 1.25rem;
      box-shadow:
        0 0 0 1px rgba(255,255,255,.1),
        0 32px 80px rgba(0,0,0,.5);
    }
    .qr-wrapper canvas { display: block; border-radius: 8px; }

    /* Уголки */
    .qr-wrapper::before, .qr-wrapper::after,
    .qr-wrapper .corner-bl, .qr-wrapper .corner-br {
      content: '';
      position: absolute;
      width: 20px; height: 20px;
      border-color: var(--accent2);
      border-style: solid;
      pointer-events: none;
    }
    .qr-wrapper::before   { top: -2px;    left: -2px;    border-width: 3px 0 0 3px; border-radius: 4px 0 0 0; }
    .qr-wrapper::after    { top: -2px;    right: -2px;   border-width: 3px 3px 0 0; border-radius: 0 4px 0 0; }
    .qr-wrapper .corner-bl { bottom: -2px; left: -2px;    border-width: 0 0 3px 3px; border-radius: 0 0 0 4px; }
    .qr-wrapper .corner-br { bottom: -2px; right: -2px;   border-width: 0 3px 3px 0; border-radius: 0 0 4px 0; }

    .qr-timer {
      font-family: 'Unbounded', sans-serif;
      font-size: .9rem;
      font-weight: 700;
      color: var(--muted);
      text-align: center;
      letter-spacing: .06em;
    }
    .qr-timer span { color: var(--accent2); }

    .btn-back {
      background: transparent;
      border: 1px solid var(--border);
      border-radius: 12px;
      color: var(--muted);
      cursor: pointer;
      font-size: .8rem;
      font-family: 'Inter', sans-serif;
      padding: .55rem 1.25rem;
      transition: border-color .15s, color .15s;
    }
    .btn-back:hover { border-color: var(--muted); color: var(--text); }

    /* ══ Экран 3: Успех ══ */
    #screen-success {
      gap: 1.5rem;
      background: var(--bg);
    }
    .success-ring {
      position: relative;
      width: 140px; height: 140px;
    }
    .success-ring svg {
      position: absolute; inset: 0;
      animation: ringAppear .6s ease forwards;
    }
    @keyframes ringAppear {
      from { stroke-dashoffset: 440; opacity: 0; }
      to   { stroke-dashoffset: 0;   opacity: 1; }
    }
    .success-check {
      position: absolute; inset: 0;
      display: flex; align-items: center; justify-content: center;
      font-size: 3.5rem;
      animation: popIn .4s .5s cubic-bezier(.34,1.56,.64,1) both;
    }
    @keyframes popIn {
      from { transform: scale(0); opacity: 0; }
      to   { transform: scale(1); opacity: 1; }
    }

    .success-title {
      font-family: 'Unbounded', sans-serif;
      font-size: clamp(2rem, 8vw, 3rem);
      font-weight: 900;
      color: var(--accent);
      letter-spacing: -.04em;
      text-align: center;
      animation: fadeUp .4s .7s ease both;
    }
    .success-sub {
      font-size: clamp(.9rem, 3vw, 1.1rem);
      color: var(--muted);
      text-align: center;
      animation: fadeUp .4s .85s ease both;
    }
    @keyframes fadeUp {
      from { transform: translateY(12px); opacity: 0; }
      to   { transform: translateY(0);    opacity: 1; }
    }

    .success-bar {
      width: min(320px, 80%);
      height: 4px;
      background: var(--border);
      border-radius: 2px;
      overflow: hidden;
      animation: fadeUp .4s 1s ease both;
    }
    .success-bar-fill {
      height: 100%;
      background: var(--accent);
      border-radius: 2px;
      width: 0%;
      animation: fillBar 4s 1.2s linear forwards;
    }
    @keyframes fillBar {
      from { width: 0%; }
      to   { width: 100%; }
    }

    /* ══ Ошибка ══ */
    #screen-error {
      gap: 1.5rem;
    }
    .error-icon { font-size: 3rem; }
    .error-title {
      font-family: 'Unbounded', sans-serif;
      font-size: 1.2rem;
      font-weight: 700;
      color: var(--danger);
      text-align: center;
    }
    .error-msg {
      font-size: .85rem;
      color: var(--muted);
      text-align: center;
    }
    .btn-retry {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 14px;
      color: var(--text);
      cursor: pointer;
      font-family: 'Inter', sans-serif;
      font-size: .9rem;
      font-weight: 600;
      padding: .8rem 2rem;
      transition: border-color .15s;
    }
    .btn-retry:hover { border-color: var(--accent2); }

    /* Спиннер */
    .spinner {
      width: 28px; height: 28px;
      border: 3px solid var(--border);
      border-top-color: var(--accent2);
      border-radius: 50%;
      animation: spin .7s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
  </style>
</head>
<body>

<!-- ── Экран 1: оплата ── -->
<div class="screen" id="screen-pay">
  <div class="logo-area">
    <div class="logo-icon">🚪</div>
    <div class="logo-title">Вход в зал</div>
  </div>

  <div class="divider"></div>

  <button class="btn-pay" id="payBtn" onclick="initiatePayment()">
    <div class="btn-pay-inner">
      <div class="btn-pay-label">Оплатить вход</div>
      <div class="btn-pay-price">
        <?= number_format($entryPrice, 0) ?>
        <span class="btn-pay-currency">₸</span>
      </div>
    </div>
  </button>

  <div class="hint">
    Нажмите кнопку и отсканируйте<br>QR-код в приложении Kaspi
  </div>
</div>

<!-- ── Экран 2: QR-код ── -->
<div class="screen hidden" id="screen-qr">
  <div class="qr-header">
    <div class="qr-title">Отсканируйте QR-код</div>
    <div class="qr-subtitle">Откройте приложение Kaspi и нажмите «Оплатить»</div>
  </div>

  <div class="qr-wrapper">
    <div id="qr-canvas"></div>
    <div class="corner-bl"></div>
    <div class="corner-br"></div>
  </div>

  <div class="qr-timer">Ожидание оплаты <span id="qr-timer-val">3:00</span></div>

  <button class="btn-back" onclick="goBack()">← Отмена</button>
</div>

<!-- ── Экран 3: успех ── -->
<div class="screen hidden" id="screen-success">
  <div class="success-ring">
    <svg viewBox="0 0 140 140" fill="none" xmlns="http://www.w3.org/2000/svg">
      <circle cx="70" cy="70" r="65" stroke="#4ade80" stroke-width="4"
              stroke-dasharray="440" stroke-dashoffset="440"
              stroke-linecap="round"
              style="animation: ringAppear .8s ease forwards;"/>
    </svg>
    <div class="success-check">✅</div>
  </div>
  <div class="success-title">Проходите!</div>
  <div class="success-sub">Оплата прошла успешно. Добро пожаловать!</div>
  <div class="success-bar"><div class="success-bar-fill"></div></div>
</div>

<!-- ── Экран ошибки ── -->
<div class="screen hidden" id="screen-error">
  <div class="error-icon">⚠️</div>
  <div class="error-title">Ошибка создания платежа</div>
  <div class="error-msg" id="error-msg-text">Попробуйте ещё раз</div>
  <button class="btn-retry" onclick="goBack()">Повторить</button>
</div>

<!-- QR-библиотека -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
// ── Состояние ─────────────────────────────────────────────────────────────
let currentPaymentId = null;
let pollInterval     = null;
let countdownInterval = null;
let countdownSecs   = 180; // 3 минуты
let qrInstance      = null;

// ── Утилиты ───────────────────────────────────────────────────────────────
function showScreen(id) {
  document.querySelectorAll('.screen').forEach(s => {
    s.classList.toggle('hidden', s.id !== id);
  });
}

function stopPolling() {
  if (pollInterval)    { clearInterval(pollInterval);    pollInterval = null; }
  if (countdownInterval) { clearInterval(countdownInterval); countdownInterval = null; }
}

function goBack() {
  stopPolling();
  currentPaymentId = null;
  countdownSecs = 180;
  if (qrInstance) { document.getElementById('qr-canvas').innerHTML = ''; qrInstance = null; }
  showScreen('screen-pay');
}

// ── Шаг 1: создание инвойса ───────────────────────────────────────────────
async function initiatePayment() {
  const btn = document.getElementById('payBtn');
  btn.style.pointerEvents = 'none';

  try {
    const resp = await fetch('create_invoice.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ amount: <?= $entryPrice ?> })
    });

    if (!resp.ok) throw new Error('HTTP ' + resp.status);
    const data = await resp.json();

    if (!data.payment_url || !data.payment_id) {
      throw new Error(data.message ?? 'Нет ссылки на оплату');
    }

    currentPaymentId = data.payment_id;
    showQR(data.payment_url);
    startPolling();
    startCountdown();

  } catch (err) {
    document.getElementById('error-msg-text').textContent = err.message;
    showScreen('screen-error');
  } finally {
    btn.style.pointerEvents = '';
  }
}

// ── Шаг 2: QR-код ─────────────────────────────────────────────────────────
function showQR(url) {
  showScreen('screen-qr');
  const container = document.getElementById('qr-canvas');
  container.innerHTML = '';

  const size = Math.min(window.innerWidth * .55, 260);
  qrInstance = new QRCode(container, {
    text:          url,
    width:         size,
    height:        size,
    colorDark:     '#000000',
    colorLight:    '#ffffff',
    correctLevel:  QRCode.CorrectLevel.H,
  });
}

// ── Шаг 3: опрос статуса ──────────────────────────────────────────────────
function startPolling() {
  pollInterval = setInterval(async () => {
    if (!currentPaymentId) return;
    try {
      const resp = await fetch(
        `?check_payment=1&payment_id=${currentPaymentId}&_=${Date.now()}`
      );
      const data = await resp.json();

      if (data.status === 'success') {
        stopPolling();
        showSuccess();
      } else if (data.status === 'failed') {
        stopPolling();
        document.getElementById('error-msg-text').textContent = 'Платёж отклонён. Попробуйте снова.';
        showScreen('screen-error');
      }
    } catch { /* игнорируем сетевые ошибки при опросе */ }
  }, 2000);
}

// ── Таймер обратного отсчёта ──────────────────────────────────────────────
function startCountdown() {
  countdownSecs = 180;
  updateTimerDisplay();
  countdownInterval = setInterval(() => {
    countdownSecs--;
    updateTimerDisplay();
    if (countdownSecs <= 0) {
      stopPolling();
      document.getElementById('error-msg-text').textContent = 'Время ожидания истекло. Создайте новый платёж.';
      showScreen('screen-error');
    }
  }, 1000);
}

function updateTimerDisplay() {
  const m = Math.floor(countdownSecs / 60);
  const s = countdownSecs % 60;
  document.getElementById('qr-timer-val').textContent =
    m + ':' + String(s).padStart(2, '0');
}

// ── Экран успеха → авто-сброс через 5 секунд ──────────────────────────────
function showSuccess() {
  showScreen('screen-success');
  // После анимации возвращаемся на стартовый экран
  setTimeout(() => {
    showScreen('screen-pay');
    currentPaymentId = null;
  }, 5200);
}
</script>
</body>
</html>
