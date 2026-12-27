<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$slotId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM work_schedules WHERE id = ?');
$stmt->execute([$slotId]);
$slot = $stmt->fetch();

if ($slot === false) {
    http_response_code(404);
    $pageTitle = 'Смена не найдена';
    require __DIR__ . '/../src/header.php';
    ?>
    <h1>Смена не найдена</h1>
    <p class="hint">Запись графика с таким идентификатором отсутствует.</p>
    <div class="back"><a class="btn" href="index.php">← К списку мастеров</a></div>
    <?php require __DIR__ . '/../src/footer.php';
    exit;
}

$worker = find_worker($pdo, (int) $slot['worker_id']);
$workerId = (int) $slot['worker_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->prepare('DELETE FROM work_schedules WHERE id = ?')->execute([$slotId]);
        redirect('schedule.php?id=' . $workerId);
    } catch (PDOException $e) {
        http_response_code(500);
        $pageTitle = 'Ошибка удаления';
        require __DIR__ . '/../src/header.php';
        ?>
        <h1>Не удалось удалить смену</h1>
        <ul class="errors"><li><?= e($e->getMessage()) ?></li></ul>
        <div class="back"><a class="btn" href="schedule.php?id=<?= (int) $workerId ?>">← К графику</a></div>
        <?php require __DIR__ . '/../src/footer.php';
        exit;
    }
}

$pageTitle = 'Удаление смены';
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>Удаление смены</h1>
<p class="hint">
    Мастер: <strong><?= e($worker === null ? '—' : full_name($worker)) ?></strong>.
    Смена: <strong><?= e(WEEKDAYS[(int) $slot['weekday']] ?? $slot['weekday']) ?>,
    <?= e(substr((string) $slot['start_time'], 0, 5)) ?>–<?= e(substr((string) $slot['end_time'], 0, 5)) ?></strong>.
</p>

<div class="confirm">
    Удалить эту смену из графика мастера?
    <div class="muted">Действие необратимо.</div>
</div>

<form method="post" action="schedule_delete.php?id=<?= (int) $slotId ?>">
    <button class="btn danger solid" type="submit">Удалить</button>
    <a class="btn" href="schedule.php?id=<?= (int) $workerId ?>">Отмена</a>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
