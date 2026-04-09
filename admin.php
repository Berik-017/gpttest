<?php
/**
 * admin.php — Административная панель системы управления турникетом
 */

declare(strict_types=1);

// ─── Конфигурация БД ──────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'turnstile_db');
define('DB_USER', 'root');
define('DB_PORT', '3307');
define('DB_PASS', '');

session_start();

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

$message = '';
$messageType = 'success';

// ─── Сохранение цены входа ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['entry_price'])) {
    $newPrice = (float) $_POST['entry_price'];
    if ($newPrice > 0) {
        try {
            $stmt = getPdo()->prepare(
                'INSERT INTO `settings` (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
            );
            $stmt->execute(['entry_price', (string) $newPrice]);
            $message = 'Цена входа успешно обновлена до ' . number_format($newPrice, 0) . ' тенге.';
        } catch (\Throwable $e) {
            $message = 'Ошибка сохранения: ' . htmlspecialchars($e->getMessage());
            $messageType = 'danger';
        }
    } else {
        $message = 'Введите корректную цену (больше 0).';
        $messageType = 'warning';
    }
}

// ─── Получение данных ─────────────────────────────────────────────────────
try {
    $pdo = getPdo();

    // Статистика за сегодня
    $statsStmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS passes_today,
            COALESCE(SUM(amount), 0) AS revenue_today
         FROM `payments`
         WHERE `status` = 'success'
           AND DATE(`created_at`) = CURDATE()"
    );
    $statsStmt->execute();
    $stats = $statsStmt->fetch();

    // Последние 10 платежей
    $paymentsStmt = $pdo->query(
        "SELECT `id`, `status`, `amount`, `kaspi_transaction_id`, `created_at`
         FROM `payments`
         ORDER BY `created_at` DESC
         LIMIT 10"
    );
    $recentPayments = $paymentsStmt->fetchAll();

    // Текущая цена входа
    $priceStmt = $pdo->prepare("SELECT `value` FROM `settings` WHERE `key` = 'entry_price'");
    $priceStmt->execute();
    $currentPrice = (float) ($priceStmt->fetchColumn() ?: 500);

} catch (\Throwable $e) {
    $stats = ['passes_today' => 0, 'revenue_today' => 0];
    $recentPayments = [];
    $currentPrice = 500;
    $message = 'Ошибка подключения к базе данных: ' . htmlspecialchars($e->getMessage());
    $messageType = 'danger';
}

// Соответствие статусов → классы Bootstrap
$statusBadge = [
    'success' => 'success',
    'pending' => 'warning',
    'failed'  => 'danger',
];
$statusLabel = [
    'success' => 'Успешно',
    'pending' => 'Ожидание',
    'failed'  => 'Ошибка',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Турникет — Админ-панель</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    :root {
      --bg-main:    #0d0f14;
      --bg-card:    #141720;
      --bg-card2:   #1a1d27;
      --border:     #252836;
      --accent:     #4f8ef7;
      --accent2:    #22c55e;
      --danger:     #ef4444;
      --warn:       #f59e0b;
      --text:       #e2e8f0;
      --muted:      #64748b;
      --font-body:  'Manrope', sans-serif;
      --font-mono:  'JetBrains Mono', monospace;
    }

    *, *::before, *::after { box-sizing: border-box; }

    body {
      background: var(--bg-main);
      color: var(--text);
      font-family: var(--font-body);
      min-height: 100vh;
    }

    /* ── Navbar ── */
    .navbar-custom {
      background: var(--bg-card);
      border-bottom: 1px solid var(--border);
      padding: 1rem 1.5rem;
    }
    .navbar-brand-custom {
      font-size: 1.1rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      color: var(--text) !important;
      display: flex;
      align-items: center;
      gap: .5rem;
    }
    .navbar-brand-custom .dot {
      width: 8px; height: 8px;
      background: var(--accent2);
      border-radius: 50%;
      display: inline-block;
      animation: pulse 2s infinite;
    }
    @keyframes pulse {
      0%, 100% { opacity: 1; transform: scale(1); }
      50%       { opacity: .5; transform: scale(1.4); }
    }

    /* ── Cards ── */
    .stat-card {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 1.75rem;
      transition: border-color .2s, transform .2s;
    }
    .stat-card:hover {
      border-color: var(--accent);
      transform: translateY(-2px);
    }
    .stat-label {
      font-size: .75rem;
      font-weight: 600;
      letter-spacing: .08em;
      text-transform: uppercase;
      color: var(--muted);
      margin-bottom: .5rem;
    }
    .stat-value {
      font-size: 2.4rem;
      font-weight: 800;
      line-height: 1;
      letter-spacing: -0.03em;
    }
    .stat-value.blue  { color: var(--accent); }
    .stat-value.green { color: var(--accent2); }
    .stat-icon {
      font-size: 1.5rem;
      opacity: .3;
    }

    /* ── Section heading ── */
    .section-title {
      font-size: .7rem;
      font-weight: 700;
      letter-spacing: .12em;
      text-transform: uppercase;
      color: var(--muted);
      margin-bottom: 1rem;
    }

    /* ── Table ── */
    .table-custom {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 16px;
      overflow: hidden;
    }
    .table-custom table {
      margin: 0;
      color: var(--text);
    }
    .table-custom thead th {
      background: var(--bg-card2);
      border-color: var(--border);
      font-size: .72rem;
      font-weight: 700;
      letter-spacing: .07em;
      text-transform: uppercase;
      color: var(--muted);
      padding: .9rem 1.25rem;
    }
    .table-custom tbody td {
      border-color: var(--border);
      padding: .85rem 1.25rem;
      vertical-align: middle;
      font-size: .875rem;
    }
    .table-custom tbody tr:hover td {
      background: var(--bg-card2);
    }
    .mono { font-family: var(--font-mono); font-size: .78rem; }

    /* ── Badge ── */
    .badge-status {
      font-family: var(--font-mono);
      font-size: .68rem;
      font-weight: 600;
      letter-spacing: .04em;
      padding: .3em .7em;
      border-radius: 6px;
    }

    /* ── Emergency button ── */
    .btn-emergency {
      background: var(--danger);
      color: #fff;
      border: none;
      border-radius: 14px;
      font-size: 1.05rem;
      font-weight: 700;
      padding: 1.1rem 2rem;
      width: 100%;
      letter-spacing: -0.01em;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: .6rem;
      transition: background .15s, transform .1s, box-shadow .15s;
      box-shadow: 0 0 0 0 rgba(239,68,68,.4);
    }
    .btn-emergency:hover {
      background: #dc2626;
      transform: translateY(-1px);
      box-shadow: 0 8px 24px rgba(239,68,68,.35);
    }
    .btn-emergency:active { transform: translateY(1px); }
    .btn-emergency.loading {
      opacity: .7;
      pointer-events: none;
    }

    /* ── Settings card ── */
    .settings-card {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 16px;
      padding: 1.75rem;
    }
    .form-control-custom {
      background: var(--bg-card2);
      border: 1px solid var(--border);
      border-radius: 10px;
      color: var(--text);
      padding: .65rem 1rem;
      font-family: var(--font-mono);
      font-size: .95rem;
      transition: border-color .15s;
    }
    .form-control-custom:focus {
      background: var(--bg-card2);
      border-color: var(--accent);
      color: var(--text);
      box-shadow: 0 0 0 3px rgba(79,142,247,.15);
      outline: none;
    }
    .btn-save {
      background: var(--accent);
      border: none;
      border-radius: 10px;
      color: #fff;
      font-weight: 700;
      padding: .65rem 1.5rem;
      transition: background .15s, transform .1s;
    }
    .btn-save:hover { background: #3b7de8; transform: translateY(-1px); }

    /* ── Toast ── */
    #toast-container {
      position: fixed;
      bottom: 1.5rem;
      right: 1.5rem;
      z-index: 9999;
    }
    .toast-custom {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 12px;
      color: var(--text);
      min-width: 280px;
      padding: .85rem 1.25rem;
      display: flex;
      align-items: center;
      gap: .75rem;
      font-size: .875rem;
      font-weight: 500;
      animation: slideIn .25s ease;
    }
    @keyframes slideIn {
      from { transform: translateX(100%); opacity: 0; }
      to   { transform: translateX(0);    opacity: 1; }
    }
  </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-custom">
  <span class="navbar-brand-custom">
    <span class="dot"></span>
    Турникет — Управление
  </span>
  <span style="font-size:.8rem; color:var(--muted); font-family:var(--font-mono);">
    <?= date('d.m.Y  H:i') ?>
  </span>
</nav>

<div class="container-fluid py-4 px-4">

  <!-- Уведомление PHP -->
  <?php if ($message): ?>
  <div class="alert alert-<?= $messageType ?> alert-dismissible fade show mb-4" style="border-radius:12px; border:1px solid var(--border); background:var(--bg-card); color:var(--text);">
    <?= htmlspecialchars($message) ?>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <!-- ── Статистика ── -->
  <div class="section-title">Статистика за сегодня</div>
  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Проходов сегодня</div>
            <div class="stat-value blue"><?= (int) $stats['passes_today'] ?></div>
          </div>
          <i class="bi bi-people-fill stat-icon" style="color:var(--accent)"></i>
        </div>
      </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <div class="stat-card">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="stat-label">Выручка за сегодня</div>
            <div class="stat-value green">
              <?= number_format((float) $stats['revenue_today'], 0, '.', ' ') ?> <span style="font-size:1.1rem">₸</span>
            </div>
          </div>
          <i class="bi bi-currency-exchange stat-icon" style="color:var(--accent2)"></i>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">

    <!-- ── Последние платежи ── -->
    <div class="col-12 col-xl-8">
      <div class="section-title">Последние 10 платежей</div>
      <div class="table-custom">
        <table class="table table-borderless mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Статус</th>
              <th>Сумма</th>
              <th>Kaspi ID</th>
              <th>Время</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($recentPayments)): ?>
            <tr>
              <td colspan="5" class="text-center py-4" style="color:var(--muted)">
                Платежей пока нет
              </td>
            </tr>
            <?php else: ?>
            <?php foreach ($recentPayments as $p): ?>
            <tr>
              <td class="mono" style="color:var(--muted)"><?= $p['id'] ?></td>
              <td>
                <span class="badge-status bg-<?= $statusBadge[$p['status']] ?? 'secondary' ?>">
                  <?= $statusLabel[$p['status']] ?? $p['status'] ?>
                </span>
              </td>
              <td class="mono" style="font-weight:600">
                <?= number_format((float) $p['amount'], 0, '.', ' ') ?> ₸
              </td>
              <td class="mono" style="color:var(--muted); font-size:.75rem">
                <?= $p['kaspi_transaction_id'] ? htmlspecialchars(substr($p['kaspi_transaction_id'], 0, 20)) . '…' : '—' ?>
              </td>
              <td class="mono" style="font-size:.78rem; color:var(--muted)">
                <?= date('d.m H:i:s', strtotime($p['created_at'])) ?>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── Правая колонка ── -->
    <div class="col-12 col-xl-4">

      <!-- Экстренное открытие -->
      <div class="section-title">Управление</div>
      <div class="settings-card mb-3">
        <div style="font-size:.8rem; color:var(--muted); margin-bottom:1rem; line-height:1.5">
          Открыть турникет вручную в обход платёжной системы. Действие записывается в лог.
        </div>
        <button class="btn-emergency" id="emergencyBtn" onclick="emergencyOpen()">
          <i class="bi bi-unlock-fill"></i>
          Экстренное открытие
        </button>
        <div id="emergencyResult" style="margin-top:.75rem; font-size:.8rem; min-height:1.2em; font-family:var(--font-mono)"></div>
      </div>

      <!-- Настройка цены -->
      <div class="section-title">Настройки</div>
      <div class="settings-card">
        <form method="POST" action="">
          <label style="font-size:.8rem; font-weight:600; color:var(--muted); display:block; margin-bottom:.5rem; letter-spacing:.04em; text-transform:uppercase;">
            Цена входа (тенге)
          </label>
          <div class="d-flex gap-2">
            <input
              type="number"
              name="entry_price"
              class="form-control-custom flex-grow-1"
              value="<?= (int) $currentPrice ?>"
              min="1"
              step="50"
              required
            >
            <button type="submit" class="btn-save">
              <i class="bi bi-floppy-fill me-1"></i> Сохранить
            </button>
          </div>
          <div style="font-size:.75rem; color:var(--muted); margin-top:.5rem">
            Текущая цена: <span style="color:var(--accent2); font-family:var(--font-mono)"><?= (int) $currentPrice ?> ₸</span>
          </div>
        </form>
      </div>

    </div>
  </div>
</div>

<!-- Toast-контейнер -->
<div id="toast-container"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function showToast(msg, type = 'success') {
  const icons = { success: '✅', danger: '❌', warning: '⚠️', info: 'ℹ️' };
  const el = document.createElement('div');
  el.className = 'toast-custom';
  el.innerHTML = `<span>${icons[type] ?? 'ℹ️'}</span><span>${msg}</span>`;
  document.getElementById('toast-container').appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

async function emergencyOpen() {
  const btn = document.getElementById('emergencyBtn');
  const res = document.getElementById('emergencyResult');

  btn.classList.add('loading');
  btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Открываю…';
  res.textContent = '';

  try {
    const response = await fetch('manual_open.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ source: 'admin_panel', timestamp: Date.now() })
    });
    const data = await response.json();

    if (response.ok && data.status === 'ok') {
      res.style.color = 'var(--accent2)';
      res.textContent = '✓ Турникет открыт';
      showToast('Турникет успешно открыт', 'success');
    } else {
      res.style.color = 'var(--danger)';
      res.textContent = '✗ ' + (data.message ?? 'Ошибка');
      showToast(data.message ?? 'Не удалось открыть', 'danger');
    }
  } catch (err) {
    res.style.color = 'var(--danger)';
    res.textContent = '✗ Сетевая ошибка';
    showToast('Сетевая ошибка при открытии', 'danger');
  } finally {
    btn.classList.remove('loading');
    btn.innerHTML = '<i class="bi bi-unlock-fill"></i> Экстренное открытие';
  }
}
</script>
</body>
</html>
