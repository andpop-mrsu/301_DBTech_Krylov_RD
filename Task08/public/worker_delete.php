<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$id = (int) ($_GET['id'] ?? 0);
$worker = find_worker($pdo, $id);

if ($worker === null) {
    http_response_code(404);
    $pageTitle = 'Мастер не найден';
    require __DIR__ . '/../src/header.php';
    ?>
    <h1>Мастер не найден</h1>
    <p class="hint">Запись с таким идентификатором отсутствует.</p>
    <div class="back"><a class="btn" href="index.php">← К списку мастеров</a></div>
    <?php require __DIR__ . '/../src/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM performed_works WHERE worker_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM appointments WHERE worker_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM work_schedules WHERE worker_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM specializations WHERE worker_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM workers WHERE id = ?')->execute([$id]);
        $pdo->commit();
        redirect('index.php');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        $pageTitle = 'Ошибка удаления';
        require __DIR__ . '/../src/header.php';
        ?>
        <h1>Не удалось удалить мастера</h1>
        <ul class="errors"><li><?= e($e->getMessage()) ?></li></ul>
        <div class="back"><a class="btn" href="index.php">← К списку мастеров</a></div>
        <?php require __DIR__ . '/../src/footer.php';
        exit;
    }
}

$count = static function (PDO $pdo, string $sql, int $param): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$param]);
    return (int) $stmt->fetchColumn();
};

$counts = [
    'Смен в графике'        => $count($pdo, 'SELECT COUNT(*) FROM work_schedules WHERE worker_id = ?', $id),
    'Выполненных работ'     => $count($pdo, 'SELECT COUNT(*) FROM performed_works WHERE worker_id = ?', $id),
    'Предварительных записей' => $count($pdo, 'SELECT COUNT(*) FROM appointments WHERE worker_id = ?', $id),
    'Специализаций'         => $count($pdo, 'SELECT COUNT(*) FROM specializations WHERE worker_id = ?', $id),
];

$pageTitle = 'Удаление мастера: ' . full_name($worker);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>Удаление мастера</h1>
<p class="hint">Вы собираетесь удалить запись мастера <strong><?= e(full_name($worker)) ?></strong> (<?= e($worker['position']) ?>).</p>

<div class="confirm">
    Вместе с мастером будут удалены связанные записи:
    <ul>
        <?php foreach ($counts as $label => $value): ?>
            <li><?= e($label) ?>: <strong><?= (int) $value ?></strong></li>
        <?php endforeach; ?>
    </ul>
    <div class="muted">Действие необратимо.</div>
</div>

<form method="post" action="worker_delete.php?id=<?= (int) $id ?>">
    <button class="btn danger solid" type="submit">Удалить</button>
    <a class="btn" href="index.php">Отмена</a>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
