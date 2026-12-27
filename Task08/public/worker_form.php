<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

$defaults = [
    'last_name'      => '',
    'first_name'     => '',
    'middle_name'    => '',
    'phone'          => '',
    'email'          => '',
    'position'       => 'мастер',
    'hire_date'      => date('Y-m-d'),
    'dismissal_date' => '',
    'salary_percent' => '30',
    'notes'          => '',
];

$positions = ['мастер', 'старший мастер', 'администратор'];
$selectedSpecs = [];
$errors = [];

if ($id !== null) {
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
    $form = array_merge($defaults, $worker);
    $stmt = $pdo->prepare(
        'SELECT DISTINCT s.name
           FROM specializations sp
           JOIN services s ON s.id = sp.service_id
          WHERE sp.worker_id = ?
          ORDER BY s.name'
    );
    $stmt->execute([$id]);
    $selectedSpecs = $stmt->fetchAll(PDO::FETCH_COLUMN);
} else {
    $form = $defaults;
}

$allSpecs = $pdo->query('SELECT DISTINCT name FROM services ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);

$isValidDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'last_name'      => post_string('last_name'),
        'first_name'     => post_string('first_name'),
        'middle_name'    => post_string('middle_name'),
        'phone'          => post_string('phone'),
        'email'          => post_string('email'),
        'position'       => post_string('position'),
        'hire_date'      => post_string('hire_date'),
        'dismissal_date' => post_string('dismissal_date'),
        'salary_percent' => post_string('salary_percent'),
        'notes'          => post_string('notes'),
    ];
    $postedSpecs = $_POST['spec'] ?? [];
    $selectedSpecs = is_array($postedSpecs)
        ? array_values(array_unique(array_map('strval', $postedSpecs)))
        : [];

    if ($form['last_name'] === '') {
        $errors[] = 'Укажите фамилию.';
    }
    if ($form['first_name'] === '') {
        $errors[] = 'Укажите имя.';
    }
    if ($form['phone'] === '') {
        $errors[] = 'Укажите телефон.';
    }
    if (!in_array($form['position'], $positions, true)) {
        $errors[] = 'Выберите должность из списка.';
    }
    if (!$isValidDate($form['hire_date'])) {
        $errors[] = 'Укажите корректную дату приёма на работу.';
    }
    if ($form['dismissal_date'] !== '') {
        if (!$isValidDate($form['dismissal_date'])) {
            $errors[] = 'Укажите корректную дату увольнения или оставьте поле пустым.';
        } elseif ($isValidDate($form['hire_date']) && $form['dismissal_date'] < $form['hire_date']) {
            $errors[] = 'Дата увольнения не может быть раньше даты приёма.';
        }
    }
    if (!is_numeric($form['salary_percent'])
        || (float) $form['salary_percent'] < 0
        || (float) $form['salary_percent'] > 100) {
        $errors[] = 'Процент зарплаты должен быть числом от 0 до 100.';
    }
    if ($form['email'] !== '' && filter_var($form['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Укажите корректный адрес электронной почты.';
    }

    if ($form['phone'] !== '') {
        $dup = $pdo->prepare('SELECT id FROM workers WHERE phone = ? AND id <> ?');
        $dup->execute([$form['phone'], $id ?? 0]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'Телефон уже используется другим мастером.';
        }
    }
    if ($form['email'] !== '') {
        $dup = $pdo->prepare('SELECT id FROM workers WHERE email = ? AND id <> ?');
        $dup->execute([$form['email'], $id ?? 0]);
        if ($dup->fetchColumn() !== false) {
            $errors[] = 'Электронная почта уже используется другим мастером.';
        }
    }
    foreach ($selectedSpecs as $name) {
        if (!in_array($name, $allSpecs, true)) {
            $errors[] = 'Недопустимая специализация: ' . $name;
            break;
        }
    }

    if ($errors === []) {
        $email = $form['email'] === '' ? null : $form['email'];
        $dismissal = $form['dismissal_date'] === '' ? null : $form['dismissal_date'];
        $status = $dismissal === null ? 'active' : 'dismissed';
        $salary = round((float) $form['salary_percent'], 2);

        try {
            $pdo->beginTransaction();
            if ($id === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO workers
                        (last_name, first_name, middle_name, phone, email, position,
                         hire_date, dismissal_date, status, salary_percent, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $form['last_name'], $form['first_name'], $form['middle_name'],
                    $form['phone'], $email, $form['position'], $form['hire_date'],
                    $dismissal, $status, $salary, $form['notes'],
                ]);
                $id = (int) $pdo->lastInsertId();
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE workers
                        SET last_name = ?, first_name = ?, middle_name = ?, phone = ?, email = ?,
                            position = ?, hire_date = ?, dismissal_date = ?, status = ?,
                            salary_percent = ?, notes = ?
                      WHERE id = ?'
                );
                $stmt->execute([
                    $form['last_name'], $form['first_name'], $form['middle_name'],
                    $form['phone'], $email, $form['position'], $form['hire_date'],
                    $dismissal, $status, $salary, $form['notes'], $id,
                ]);
            }

            $pdo->prepare('DELETE FROM specializations WHERE worker_id = ?')->execute([$id]);
            $insertSpec = $pdo->prepare(
                'INSERT OR IGNORE INTO specializations (worker_id, service_id)
                 SELECT ?, id FROM services WHERE name = ?'
            );
            foreach ($selectedSpecs as $name) {
                $insertSpec->execute([$id, $name]);
            }
            $pdo->commit();
            redirect('index.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Не удалось сохранить мастера: ' . $e->getMessage();
        }
    }
}

$pageTitle = $id === null ? 'Новый мастер' : 'Мастер: ' . trim($form['last_name'] . ' ' . $form['first_name']);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1><?= $id === null ? 'Новый мастер' : 'Редактирование мастера' ?></h1>
<p class="hint">Поля со звёздочкой обязательны. Оставьте дату увольнения пустой, если мастер работает.</p>

<?php if ($errors !== []): ?>
    <ul class="errors">
        <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form class="form" method="post" action="worker_form.php<?= $id === null ? '' : '?id=' . (int) $id ?>">
    <label for="last_name">Фамилия <span class="req">*</span></label>
    <input id="last_name" type="text" name="last_name" value="<?= e($form['last_name']) ?>" required>

    <label for="first_name">Имя <span class="req">*</span></label>
    <input id="first_name" type="text" name="first_name" value="<?= e($form['first_name']) ?>" required>

    <label for="middle_name">Отчество</label>
    <input id="middle_name" type="text" name="middle_name" value="<?= e($form['middle_name']) ?>">

    <label for="phone">Телефон <span class="req">*</span></label>
    <input id="phone" type="text" name="phone" value="<?= e($form['phone']) ?>" required>

    <label for="email">Электронная почта</label>
    <input id="email" type="email" name="email" value="<?= e($form['email']) ?>">

    <label for="position">Должность</label>
    <select id="position" name="position">
        <?php foreach ($positions as $position): ?>
            <option value="<?= e($position) ?>"<?= $form['position'] === $position ? ' selected' : '' ?>><?= e($position) ?></option>
        <?php endforeach; ?>
    </select>

    <label for="hire_date">Дата приёма на работу <span class="req">*</span></label>
    <input id="hire_date" type="date" name="hire_date" value="<?= e($form['hire_date']) ?>" required>

    <label for="dismissal_date">Дата увольнения</label>
    <div>
        <input id="dismissal_date" type="date" name="dismissal_date" value="<?= e($form['dismissal_date']) ?>">
        <div class="muted">Пусто — мастер работает.</div>
    </div>

    <label for="salary_percent">Процент зарплаты, %</label>
    <input id="salary_percent" type="number" name="salary_percent" min="0" max="100" step="0.01" value="<?= e($form['salary_percent']) ?>">

    <label for="notes">Примечания</label>
    <textarea id="notes" name="notes"><?= e($form['notes']) ?></textarea>

    <label>Специализация</label>
    <div class="checks">
        <?php foreach ($allSpecs as $spec): ?>
            <label>
                <input type="checkbox" name="spec[]" value="<?= e($spec) ?>"<?= in_array($spec, $selectedSpecs, true) ? ' checked' : '' ?>>
                <?= e($spec) ?>
            </label>
        <?php endforeach; ?>
    </div>

    <div class="form-actions">
        <button class="btn primary" type="submit">Сохранить</button>
        <a class="btn" href="index.php">Отмена</a>
    </div>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
