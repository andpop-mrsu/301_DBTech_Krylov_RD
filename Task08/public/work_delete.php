<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$workId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT pw.*, s.name AS service_name
       FROM performed_works pw
       JOIN services s ON s.id = pw.service_id
      WHERE pw.id = ?'
);
$stmt->execute([$workId]);
$work = $stmt->fetch();

if ($work === false) {
    http_response_code(404);
    $pageTitle = 'Работа не найдена';
    require __DIR__ . '/../src/header.php';
    ?>
    <h1>Работа не найдена</h1>
    <p class="hint">Запись о выполненной работе с таким идентификатором отсутствует.</p>
    <div class="back"><a class="btn" href="index.php">← К списку мастеров</a></div>
    <?php require __DIR__ . '/../src/footer.php';
    exit;
}

$workerId = (int) $work['worker_id'];
$worker = find_worker($pdo, $workerId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->prepare('DELETE FROM performed_works WHERE id = ?')->execute([$workId]);
        redirect('works.php?id=' . $workerId);
    } catch (PDOException $e) {
        http_response_code(500);
        $pageTitle = 'Ошибка удаления';
        require __DIR__ . '/../src/header.php';
        ?>
        <h1>Не удалось удалить работу</h1>
        <ul class="errors"><li><?= e($e->getMessage()) ?></li></ul>
        <div class="back"><a class="btn" href="works.php?id=<?= (int) $workerId ?>">← К списку работ</a></div>
        <?php require __DIR__ . '/../src/footer.php';
        exit;
    }
}

$pageTitle = 'Удаление работы';
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1>Удаление выполненной работы</h1>
<p class="hint">
    Мастер: <strong><?= e($worker === null ? '—' : full_name($worker)) ?></strong>.
    Услуга: <strong><?= e($work['service_name']) ?></strong>,
    дата: <strong><?= e($work['performed_at']) ?></strong>,
    стоимость: <strong><?= e(number_format((float) $work['price'] * (int) $work['quantity'], 2, '.', ' ')) ?> ₽</strong>.
</p>

<div class="confirm">
    Удалить запись о выполненной работе?
    <div class="muted">Действие необратимо.</div>
</div>

<form method="post" action="work_delete.php?id=<?= (int) $workId ?>">
    <button class="btn danger solid" type="submit">Удалить</button>
    <a class="btn" href="works.php?id=<?= (int) $workerId ?>">Отмена</a>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
