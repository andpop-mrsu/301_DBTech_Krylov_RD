<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$slotId = isset($_GET['id']) ? (int) $_GET['id'] : null;
$workerId = isset($_GET['worker_id']) ? (int) $_GET['worker_id'] : 0;
$slot = null;

if ($slotId !== null) {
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
    $workerId = (int) $slot['worker_id'];
}

$worker = find_worker($pdo, $workerId);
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

$form = [
    'weekday'    => (string) ($slot['weekday'] ?? 1),
    'start_time' => $slot === null ? '09:00' : substr((string) $slot['start_time'], 0, 5),
    'end_time'   => $slot === null ? '18:00' : substr((string) $slot['end_time'], 0, 5),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'weekday'    => post_string('weekday'),
        'start_time' => post_string('start_time'),
        'end_time'   => post_string('end_time'),
    ];

    $weekday = (int) $form['weekday'];
    if ($weekday < 1 || $weekday > 7) {
        $errors[] = 'Выберите день недели.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $form['start_time'])) {
        $errors[] = 'Укажите корректное время начала смены.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $form['end_time'])) {
        $errors[] = 'Укажите корректное время окончания смены.';
    }
    if ($errors === [] && $form['start_time'] >= $form['end_time']) {
        $errors[] = 'Время начала смены должно быть раньше времени окончания.';
    }
    if ($errors === []) {
        $dup = $pdo->prepare(
            'SELECT id FROM work_schedules WHERE worker_id = ? AND weekday = ? AND id <> ?'
        );
        $dup->execute([$workerId, $weekday, $slotId ?? 0]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'У мастера уже есть смена в этот день недели: отредактируйте существующую запись.';
        }
    }

    if ($errors === []) {
        try {
            if ($slotId === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO work_schedules (worker_id, weekday, start_time, end_time) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$workerId, $weekday, $form['start_time'], $form['end_time']]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE work_schedules SET weekday = ?, start_time = ?, end_time = ? WHERE id = ?'
                );
                $stmt->execute([$weekday, $form['start_time'], $form['end_time'], $slotId]);
            }
            redirect('schedule.php?id=' . $workerId);
        } catch (PDOException $e) {
            $errors[] = 'Не удалось сохранить смену: ' . $e->getMessage();
        }
    }
}

$pageTitle = ($slotId === null ? 'Новая смена' : 'Смена') . ': ' . full_name($worker);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1><?= $slotId === null ? 'Новая смена' : 'Редактирование смены' ?> — <?= e(full_name($worker)) ?></h1>
<p class="hint">У мастера может быть одна смена в день недели. Время указывается в формате ЧЧ:ММ.</p>

<?php if ($errors !== []): ?>
    <ul class="errors">
        <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form class="form" method="post" action="schedule_form.php<?= $slotId === null ? '?worker_id=' . (int) $workerId : '?id=' . (int) $slotId ?>">
    <label for="weekday">День недели <span class="req">*</span></label>
    <select id="weekday" name="weekday">
        <?php foreach (WEEKDAYS as $number => $name): ?>
            <option value="<?= (int) $number ?>"<?= (string) $number === $form['weekday'] ? ' selected' : '' ?>><?= e($name) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="start_time">Начало смены <span class="req">*</span></label>
    <input id="start_time" type="time" name="start_time" value="<?= e($form['start_time']) ?>" required>

    <label for="end_time">Окончание смены <span class="req">*</span></label>
    <input id="end_time" type="time" name="end_time" value="<?= e($form['end_time']) ?>" required>

    <div class="form-actions">
        <button class="btn primary" type="submit">Сохранить</button>
        <a class="btn" href="schedule.php?id=<?= (int) $workerId ?>">Отмена</a>
    </div>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
