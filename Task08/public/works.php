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
    'SELECT pw.id, pw.performed_at, pw.quantity, pw.price,
            s.name AS service_name, s.duration_min,
            cc.name AS category_name,
            c.brand, c.model, c.state_number
       FROM performed_works pw
       JOIN services s ON s.id = pw.service_id
       JOIN car_categories cc ON cc.id = s.category_id
       LEFT JOIN cars c ON c.id = pw.car_id
      WHERE pw.worker_id = ?
      ORDER BY pw.performed_at DESC, pw.id DESC'
);
$stmt->execute([$id]);
$works = $stmt->fetchAll();

$total = 0.0;
foreach ($works as $work) {
    $total += (float) $work['price'] * (int) $work['quantity'];
}

$pageTitle = 'Выполненные работы: ' . full_name($worker);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>Выполненные работы: <?= e(full_name($worker)) ?></h1>
<p class="hint">Список услуг, оказанных мастером. Здесь можно добавлять, изменять и удалять записи.</p>

<?php if ($works === []): ?>
    <p>У мастера пока нет выполненных работ.</p>
<?php else: ?>
    <table class="grid">
        <thead>
        <tr>
            <th>Дата и время</th>
            <th>Услуга</th>
            <th>Категория авто</th>
            <th>Автомобиль</th>
            <th>Кол-во</th>
            <th>Цена</th>
            <th>Стоимость</th>
            <th>Действия</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($works as $work): ?>
            <tr>
                <td><?= e($work['performed_at']) ?></td>
                <td>
                    <?= e($work['service_name']) ?>
                    <div class="muted"><?= (int) $work['duration_min'] ?> мин</div>
                </td>
                <td><?= e($work['category_name']) ?></td>
                <td>
                    <?php if (!empty($work['brand'])): ?>
                        <?= e(trim($work['brand'] . ' ' . $work['model'])) ?>
                        <div class="muted"><?= e($work['state_number']) ?></div>
                    <?php else: ?>
                        <span class="muted">—</span>
                    <?php endif; ?>
                </td>
                <td><?= (int) $work['quantity'] ?></td>
                <td><?= e(number_format((float) $work['price'], 2, '.', ' ')) ?> ₽</td>
                <td><strong><?= e(number_format((float) $work['price'] * (int) $work['quantity'], 2, '.', ' ')) ?> ₽</strong></td>
                <td class="actions">
                    <a class="btn" href="work_form.php?id=<?= (int) $work['id'] ?>">Редактировать</a>
                    <a class="btn danger" href="work_delete.php?id=<?= (int) $work['id'] ?>">Удалить</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
        <tr>
            <td colspan="6"><strong>Итого</strong></td>
            <td><strong><?= e(number_format($total, 2, '.', ' ')) ?> ₽</strong></td>
            <td></td>
        </tr>
        </tfoot>
    </table>
<?php endif; ?>

<div class="toolbar">
    <a class="btn primary" href="work_form.php?worker_id=<?= (int) $id ?>">Добавить</a>
</div>
<div class="back">
    <a class="btn" href="index.php">← К списку мастеров</a>
</div>
<?php require __DIR__ . '/../src/footer.php'; ?>
