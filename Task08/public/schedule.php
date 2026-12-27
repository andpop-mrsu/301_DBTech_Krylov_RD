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

$stmt = $pdo->prepare(
    'SELECT id, weekday, start_time, end_time
       FROM work_schedules
      WHERE worker_id = ?
      ORDER BY weekday, start_time'
);
$stmt->execute([$id]);
$slots = $stmt->fetchAll();

$pageTitle = 'График: ' . full_name($worker);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>График работы: <?= e(full_name($worker)) ?></h1>
<p class="hint">Индивидуальный график мастера. Здесь можно добавлять, изменять и удалять смены.</p>

<?php if ($slots === []): ?>
    <p>У мастера пока нет записей в графике.</p>
<?php else: ?>
    <table class="grid">
        <thead>
        <tr>
            <th>День недели</th>
            <th>Начало</th>
            <th>Конец</th>
            <th>Действия</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($slots as $slot): ?>
            <tr>
                <td><?= e(WEEKDAYS[(int) $slot['weekday']] ?? $slot['weekday']) ?></td>
                <td><?= e(substr((string) $slot['start_time'], 0, 5)) ?></td>
                <td><?= e(substr((string) $slot['end_time'], 0, 5)) ?></td>
                <td class="actions">
                    <a class="btn" href="schedule_form.php?id=<?= (int) $slot['id'] ?>">Редактировать</a>
                    <a class="btn danger" href="schedule_delete.php?id=<?= (int) $slot['id'] ?>">Удалить</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<div class="toolbar">
    <a class="btn primary" href="schedule_form.php?worker_id=<?= (int) $id ?>">Добавить</a>
</div>
<div class="back">
    <a class="btn" href="index.php">← К списку мастеров</a>
</div>
<?php require __DIR__ . '/../src/footer.php'; ?>
