<?php
declare(strict_types=1);

$dbFile = dirname(__DIR__) . '/data/sto.db';

try {
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
} catch (PDOException $e) {
    http_response_code(500);
    exit('Не удалось открыть базу данных: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}

const WEEKDAYS = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье',
];

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function full_name(array $worker): string
{
    return trim($worker['last_name'] . ' ' . $worker['first_name'] . ' ' . ($worker['middle_name'] ?? ''));
}

function find_worker(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM workers WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}
