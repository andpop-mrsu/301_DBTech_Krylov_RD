<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'Мастера СТО';

$workers = $pdo->query(
    'SELECT id, last_name, first_name, middle_name, position, status, dismissal_date
       FROM workers
      ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE, middle_name COLLATE NOCASE'
)->fetchAll();

$specRows = $pdo->query(
    'SELECT sp.worker_id, s.name
       FROM specializations sp
       JOIN services s ON s.id = sp.service_id
      GROUP BY sp.worker_id, s.name
      ORDER BY s.name'
)->fetchAll();

$specs = [];
foreach ($specRows as $row) {
    $specs[(int) $row['worker_id']][] = (string) $row['name'];
}
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>Мастера СТО</h1>
<p class="hint">Список отсортирован по фамилии. Специализация — услуги, которые мастер умеет выполнять.</p>

<?php if ($workers === []): ?>
    <p>Мастеров пока нет.</p>
<?php else: ?>
    <table class="grid">
        <thead>
        <tr>
            <th>Фамилия, имя, отчество</th>
            <th>Специализация</th>
            <th>Статус</th>
            <th>Действия</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($workers as $worker): ?>
            <tr>
                <td>
                    <strong><?= e(full_name($worker)) ?></strong>
                    <div class="muted"><?= e($worker['position']) ?></div>
                </td>
                <td>
                    <?php if (!empty($specs[(int) $worker['id']])): ?>
                        <?= e(implode(', ', $specs[(int) $worker['id']])) ?>
                    <?php else: ?>
                        <span class="muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="nowrap">
                    <?php if ($worker['status'] === 'active'): ?>
                        <span class="badge ok">работает</span>
                    <?php else: ?>
                        <span class="badge off">уволен</span>
                        <?php if (!empty($worker['dismissal_date'])): ?>
                            <div class="muted"><?= e($worker['dismissal_date']) ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
                <td class="actions">
                    <a class="btn" href="worker_form.php?id=<?= (int) $worker['id'] ?>">Редактировать</a>
                    <a class="btn danger" href="worker_delete.php?id=<?= (int) $worker['id'] ?>">Удалить</a>
                    <a class="btn" href="schedule.php?id=<?= (int) $worker['id'] ?>">График</a>
                    <a class="btn" href="works.php?id=<?= (int) $worker['id'] ?>">Выполненные работы</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<div class="toolbar">
    <a class="btn primary" href="worker_form.php">Добавить</a>
</div>
<?php require __DIR__ . '/../src/footer.php'; ?>
