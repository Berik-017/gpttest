<?php

echo "PHP работает. Версия: " . PHP_VERSION;

try {
    $pdo = new PDO('mysql:host=localhost;port=3307;dbname=turnstile_db;charset=utf8mb4', 'root', '');
    echo "<br>БД подключена!";
    foreach ($pdo->query("SELECT * FROM settings") as $row) {
        echo "<br>" . $row['key'] . " = " . $row['value'];
    }
} catch (Exception $e) {
    echo "<br>ОШИБКА: " . $e->getMessage();
}