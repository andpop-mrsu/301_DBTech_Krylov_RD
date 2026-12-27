<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

$workId = isset($_GET['id']) ? (int) $_GET['id'] : null;
$workerId = isset($_GET['worker_id']) ? (int) $_GET['worker_id'] : 0;
$work = null;

if ($workId !== null) {
    $stmt = $pdo->prepare('SELECT * FROM performed_works WHERE id = ?');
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

$services = $pdo->query(
    'SELECT s.id, s.name, s.price, s.duration_min, s.category_id, cc.name AS category_name
       FROM services s
       JOIN car_categories cc ON cc.id = s.category_id
      ORDER BY cc.name, s.name'
)->fetchAll();

$cars = $pdo->query(
    'SELECT c.id, c.brand, c.model, c.state_number, c.category_id, cc.name AS category_name
       FROM cars c
       JOIN car_categories cc ON cc.id = c.category_id
      ORDER BY c.brand, c.model, c.state_number'
)->fetchAll();

$serviceById = [];
foreach ($services as $service) {
    $serviceById[(int) $service['id']] = $service;
}
$carById = [];
foreach ($cars as $car) {
    $carById[(int) $car['id']] = $car;
}

$form = [
    'service_id'   => $work === null ? '' : (string) $work['service_id'],
    'car_id'       => $work === null || $work['car_id'] === null ? '' : (string) $work['car_id'],
    'performed_at' => $work === null
        ? date('Y-m-d\TH:i')
        : str_replace(' ', 'T', substr((string) $work['performed_at'], 0, 16)),
    'quantity'     => $work === null ? '1' : (string) $work['quantity'],
    'price'        => $work === null ? '' : (string) $work['price'],
];
$errors = [];

$specializations = $pdo->prepare('SELECT service_id FROM specializations WHERE worker_id = ?');
$specializations->execute([$workerId]);
$workerServiceIds = array_map('intval', $specializations->fetchAll(PDO::FETCH_COLUMN));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'service_id'   => post_string('service_id'),
        'car_id'       => post_string('car_id'),
        'performed_at' => post_string('performed_at'),
        'quantity'     => post_string('quantity'),
        'price'        => post_string('price'),
    ];

    $serviceId = (int) $form['service_id'];
    $service = $serviceById[$serviceId] ?? null;
    if ($service === null) {
        $errors[] = 'Выберите услугу из списка.';
    }
    if ($service !== null && !in_array($serviceId, $workerServiceIds, true)) {
        $errors[] = 'Мастер не имеет специализации на услугу «' . $service['name'] . '».'
            . ' Добавьте специализацию в карточке мастера.';
    }

    $carId = null;
    if ($form['car_id'] !== '') {
        $carId = (int) $form['car_id'];
        $car = $carById[$carId] ?? null;
        if ($car === null) {
            $errors[] = 'Выберите автомобиль из списка или оставьте поле пустым.';
            $carId = null;
        } elseif ($service !== null && (int) $car['category_id'] !== (int) $service['category_id']) {
            $errors[] = 'Категория автомобиля «' . $car['category_name'] . '» не совпадает с категорией услуги «'
                . $service['category_name'] . '».';
        }
    }

    $rawDate = str_replace('T', ' ', $form['performed_at']);
    if (strlen($rawDate) === 16) {
        $rawDate .= ':00';
    }
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $rawDate);
    if ($date === false || $date->format('Y-m-d H:i:s') !== $rawDate) {
        $errors[] = 'Укажите корректные дату и время выполнения.';
    }

    if (!preg_match('/^[1-9]\d*$/', $form['quantity']) || (int) $form['quantity'] < 1) {
        $errors[] = 'Количество должно быть целым числом не меньше 1.';
    }

    if ($form['price'] === '') {
        if ($service !== null) {
            $price = (float) $service['price'];
        } else {
            $price = 0.0;
            $errors[] = 'Укажите цену.';
        }
    } elseif (!is_numeric($form['price']) || (float) $form['price'] < 0) {
        $price = 0.0;
        $errors[] = 'Цена должна быть неотрицательным числом.';
    } else {
        $price = round((float) $form['price'], 2);
    }

    if ($errors === []) {
        try {
            if ($workId === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO performed_works
                        (appointment_id, worker_id, service_id, car_id, performed_at, quantity, price)
                     VALUES (NULL, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$workerId, $serviceId, $carId, $rawDate, (int) $form['quantity'], $price]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE performed_works
                        SET service_id = ?, car_id = ?, performed_at = ?, quantity = ?, price = ?
                      WHERE id = ?'
                );
                $stmt->execute([$serviceId, $carId, $rawDate, (int) $form['quantity'], $price, $workId]);
            }
            redirect('works.php?id=' . $workerId);
        } catch (PDOException $e) {
            $errors[] = 'Не удалось сохранить работу: ' . $e->getMessage();
        }
    }
}

$pageTitle = ($workId === null ? 'Новая работа' : 'Работа') . ': ' . full_name($worker);
?>
<?php require __DIR__ . '/../src/header.php'; ?>
<h1><?= $workId === null ? 'Новая выполненная работа' : 'Редактирование работы' ?> — <?= e(full_name($worker)) ?></h1>
<p class="hint">Доступны услуги, на которые у мастера есть специализация. Автомобиль можно не указывать.</p>

<?php if ($errors !== []): ?>
    <ul class="errors">
        <?php foreach ($errors as $error): ?>
            <li><?= e($error) ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<form class="form" method="post" action="work_form.php<?= $workId === null ? '?worker_id=' . (int) $workerId : '?id=' . (int) $workId ?>">
    <label for="service_id">Услуга <span class="req">*</span></label>
    <select id="service_id" name="service_id">
        <option value="">— выберите услугу —</option>
        <?php foreach ($services as $service): ?>
            <option value="<?= (int) $service['id'] ?>"<?= $form['service_id'] === (string) $service['id'] ? ' selected' : '' ?>>
                <?= e($service['category_name'] . ' — ' . $service['name']) ?>
                (<?= e(number_format((float) $service['price'], 2, '.', ' ')) ?> ₽, <?= (int) $service['duration_min'] ?> мин)
                <?php if (!in_array((int) $service['id'], $workerServiceIds, true)): ?>
                    — нет специализации
                <?php endif; ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label for="car_id">Автомобиль</label>
    <select id="car_id" name="car_id">
        <option value="">— без автомобиля —</option>
        <?php foreach ($cars as $car): ?>
            <option value="<?= (int) $car['id'] ?>"<?= $form['car_id'] === (string) $car['id'] ? ' selected' : '' ?>>
                <?= e(trim($car['brand'] . ' ' . $car['model']) . ', ' . $car['state_number'] . ' (' . $car['category_name'] . ')') ?>
            </option>
        <?php endforeach; ?>
    </select>

    <label for="performed_at">Дата и время выполнения <span class="req">*</span></label>
    <input id="performed_at" type="datetime-local" name="performed_at" value="<?= e($form['performed_at']) ?>" required>

    <label for="quantity">Количество <span class="req">*</span></label>
    <input id="quantity" type="number" name="quantity" min="1" step="1" value="<?= e($form['quantity']) ?>" required>

    <label for="price">Цена, ₽</label>
    <div>
        <input id="price" type="number" name="price" min="0" step="0.01" value="<?= e($form['price']) ?>">
        <div class="muted">Пусто — подставится цена из прайса услуги.</div>
    </div>

    <div class="form-actions">
        <button class="btn primary" type="submit">Сохранить</button>
        <a class="btn" href="works.php?id=<?= (int) $workerId ?>">Отмена</a>
    </div>
</form>
<?php require __DIR__ . '/../src/footer.php'; ?>
