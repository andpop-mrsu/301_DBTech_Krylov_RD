-- Лабораторная работа 7. База данных для приложения автоматизации СТО.
--
-- Предметная область: станция технического обслуживания автомобилей.
--   * кадровый учёт работников (уволенные остаются в базе: dismissal_date + status);
--   * справочник услуг (название, продолжительность, цена) по категориям автомобилей;
--   * специализация мастеров (какие услуги мастер умеет выполнять);
--   * индивидуальный график работы каждого мастера;
--   * предварительная запись клиентов (клиенты, автомобили, заявки);
--   * учёт фактически выполненных работ;
--   * расчёт зарплаты (% от выручки мастера) и статистические отчёты (вьюхи).
--
-- Запуск: sqlite3 sto.db < db_init.sql

PRAGMA foreign_keys = ON;

-- Удаление в порядке, обратном зависимостям (чтобы скрипт можно было запускать повторно)
DROP VIEW  IF EXISTS vw_worker_monthly_salary;
DROP VIEW  IF EXISTS vw_worker_statistics;
DROP VIEW  IF EXISTS vw_service_statistics;
DROP TABLE IF EXISTS performed_works;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS cars;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS work_schedules;
DROP TABLE IF EXISTS specializations;
DROP TABLE IF EXISTS workers;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS car_categories;

-- Категории автомобилей (справочник)
CREATE TABLE car_categories (
    id   INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT    NOT NULL UNIQUE
);

-- Справочник услуг: цена и продолжительность зависят от категории автомобиля
CREATE TABLE services (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id  INTEGER NOT NULL REFERENCES car_categories (id) ON DELETE RESTRICT,
    name         TEXT    NOT NULL,
    duration_min INTEGER NOT NULL CHECK (duration_min > 0),
    price        REAL    NOT NULL CHECK (price >= 0),
    description  TEXT,
    UNIQUE (name, category_id)
);

-- Работники: уволенные не удаляются, а помечаются (dismissal_date + status)
CREATE TABLE workers (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    last_name      TEXT    NOT NULL,
    first_name     TEXT    NOT NULL,
    middle_name    TEXT,
    phone          TEXT    NOT NULL UNIQUE,
    email          TEXT    UNIQUE,
    position       TEXT    NOT NULL DEFAULT 'мастер',
    hire_date      TEXT    NOT NULL DEFAULT CURRENT_DATE,
    dismissal_date TEXT,
    status         TEXT    NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'dismissed')),
    salary_percent REAL    NOT NULL DEFAULT 30 CHECK (salary_percent BETWEEN 0 AND 100),
    notes          TEXT,
    CHECK (dismissal_date IS NULL OR dismissal_date >= hire_date),
    CHECK ((status = 'active' AND dismissal_date IS NULL)
        OR (status = 'dismissed' AND dismissal_date IS NOT NULL))
);

-- Специализация мастера: какие услуги он умеет выполнять (M:N)
CREATE TABLE specializations (
    worker_id  INTEGER NOT NULL REFERENCES workers (id)  ON DELETE CASCADE,
    service_id INTEGER NOT NULL REFERENCES services (id) ON DELETE CASCADE,
    PRIMARY KEY (worker_id, service_id)
);

-- Индивидуальный график: день недели (1 = понедельник ... 7 = воскресенье)
CREATE TABLE work_schedules (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    worker_id INTEGER NOT NULL REFERENCES workers (id) ON DELETE CASCADE,
    weekday   INTEGER NOT NULL CHECK (weekday BETWEEN 1 AND 7),
    start_time TEXT   NOT NULL,
    end_time   TEXT   NOT NULL,
    UNIQUE (worker_id, weekday),
    CHECK (time(start_time) < time(end_time))
);

-- Клиенты станции
CREATE TABLE clients (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    last_name  TEXT NOT NULL,
    first_name TEXT NOT NULL,
    phone      TEXT NOT NULL UNIQUE,
    email      TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Автомобили клиентов
CREATE TABLE cars (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id   INTEGER NOT NULL REFERENCES clients (id)       ON DELETE CASCADE,
    category_id INTEGER NOT NULL REFERENCES car_categories (id) ON DELETE RESTRICT,
    brand       TEXT NOT NULL,
    model       TEXT NOT NULL,
    year        INTEGER CHECK (year IS NULL OR year BETWEEN 1900 AND 2100),
    state_number TEXT UNIQUE,
    vin         TEXT UNIQUE
);

-- Предварительная запись клиента к мастеру на услугу
CREATE TABLE appointments (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id        INTEGER NOT NULL REFERENCES clients (id)  ON DELETE CASCADE,
    car_id           INTEGER NOT NULL REFERENCES cars (id)     ON DELETE CASCADE,
    worker_id        INTEGER NOT NULL REFERENCES workers (id)  ON DELETE RESTRICT,
    service_id       INTEGER NOT NULL REFERENCES services (id) ON DELETE RESTRICT,
    appointment_date TEXT    NOT NULL,
    start_time       TEXT    NOT NULL,
    status           TEXT    NOT NULL DEFAULT 'booked'
                     CHECK (status IN ('booked', 'done', 'canceled')),
    created_at       TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    comment          TEXT,
    UNIQUE (worker_id, appointment_date, start_time)
);

-- Фактически выполненные работы: выручка и зарплата считаются по этой таблице
CREATE TABLE performed_works (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER REFERENCES appointments (id) ON DELETE SET NULL,
    worker_id      INTEGER NOT NULL REFERENCES workers (id)  ON DELETE RESTRICT,
    service_id     INTEGER NOT NULL REFERENCES services (id) ON DELETE RESTRICT,
    car_id         INTEGER REFERENCES cars (id) ON DELETE SET NULL,
    performed_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    quantity       INTEGER NOT NULL DEFAULT 1 CHECK (quantity > 0),
    price          REAL    NOT NULL CHECK (price >= 0)
);

-- Индексы для типовых запросов (запись на дату, учёт работ, отчёты)
CREATE INDEX idx_workers_last_name       ON workers (last_name);
CREATE INDEX idx_services_category       ON services (category_id);
CREATE INDEX idx_specializations_service ON specializations (service_id);
CREATE INDEX idx_cars_client             ON cars (client_id);
CREATE INDEX idx_appointments_worker     ON appointments (worker_id, appointment_date);
CREATE INDEX idx_appointments_client     ON appointments (client_id);
CREATE INDEX idx_works_worker_date       ON performed_works (worker_id, performed_at);
CREATE INDEX idx_works_service           ON performed_works (service_id);

-- ------------------------------------------------------------------
-- ТРИГГЕРЫ (логическая целостность, которую нельзя выразить CHECK/FK)
-- ------------------------------------------------------------------

-- Мастер должен иметь специализацию на выбранную услугу
CREATE TRIGGER trg_appointment_specialization
BEFORE INSERT ON appointments
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1 FROM specializations sp
    WHERE sp.worker_id = NEW.worker_id AND sp.service_id = NEW.service_id
)
BEGIN
    SELECT RAISE(ABORT, 'Мастер не выполняет эту услугу');
END;

CREATE TRIGGER trg_appointment_specialization_upd
BEFORE UPDATE OF worker_id, service_id ON appointments
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1 FROM specializations sp
    WHERE sp.worker_id = NEW.worker_id AND sp.service_id = NEW.service_id
)
BEGIN
    SELECT RAISE(ABORT, 'Мастер не выполняет эту услугу');
END;

-- Услуга и автомобиль должны относиться к одной категории
CREATE TRIGGER trg_appointment_category
BEFORE INSERT ON appointments
FOR EACH ROW
WHEN (SELECT category_id FROM cars WHERE id = NEW.car_id)
  <> (SELECT category_id FROM services WHERE id = NEW.service_id)
BEGIN
    SELECT RAISE(ABORT, 'Категория автомобиля не соответствует категории услуги');
END;

-- Мастер не может быть записан на две пересекающиеся по времени заявки.
-- Длительность берётся из справочника услуг.
CREATE TRIGGER trg_appointment_no_overlap
BEFORE INSERT ON appointments
FOR EACH ROW
WHEN NEW.status <> 'canceled'
BEGIN
    SELECT RAISE(ABORT, 'Мастер уже занят в это время')
    WHERE EXISTS (
        SELECT 1
        FROM appointments a
        JOIN services old_s ON old_s.id = a.service_id
        JOIN services new_s ON new_s.id = NEW.service_id
        WHERE a.worker_id = NEW.worker_id
          AND a.appointment_date = NEW.appointment_date
          AND a.status <> 'canceled'
          AND time(NEW.start_time) < time(a.start_time, '+' || old_s.duration_min || ' minutes')
          AND time(NEW.start_time, '+' || new_s.duration_min || ' minutes') > time(a.start_time)
    );
END;

-- Работу может выполнять только мастер с соответствующей специализацией
CREATE TRIGGER trg_performed_specialization
BEFORE INSERT ON performed_works
FOR EACH ROW
WHEN NOT EXISTS (
    SELECT 1 FROM specializations sp
    WHERE sp.worker_id = NEW.worker_id AND sp.service_id = NEW.service_id
)
BEGIN
    SELECT RAISE(ABORT, 'Мастер не выполняет эту услугу');
END;

-- Фактическая работа: автомобиль и услуга той же категории
CREATE TRIGGER trg_performed_category
BEFORE INSERT ON performed_works
FOR EACH ROW
WHEN NEW.car_id IS NOT NULL
 AND (SELECT category_id FROM cars WHERE id = NEW.car_id)
     <> (SELECT category_id FROM services WHERE id = NEW.service_id)
BEGIN
    SELECT RAISE(ABORT, 'Категория автомобиля не соответствует категории услуги');
END;

-- ------------------------------------------------------------------
-- ПРЕДСТАВЛЕНИЯ (views): отчёты и расчёт зарплаты
-- ------------------------------------------------------------------

-- Выручка и зарплата мастера по месяцам.
-- Зарплата за произвольный период: SUM(salary) по month BETWEEN :d1 AND :d2
CREATE VIEW vw_worker_monthly_salary AS
SELECT w.id                                             AS worker_id,
       w.last_name || ' ' || w.first_name               AS worker_name,
       w.status,
       strftime('%Y-%m', pw.performed_at)               AS month,
       SUM(pw.price * pw.quantity)                      AS revenue,
       w.salary_percent,
       ROUND(SUM(pw.price * pw.quantity) * w.salary_percent / 100.0, 2) AS salary
FROM performed_works pw
JOIN workers w ON w.id = pw.worker_id
GROUP BY w.id, w.status, w.salary_percent, month;

-- Сводные показатели по работникам (работающим и уволенным)
CREATE VIEW vw_worker_statistics AS
SELECT w.id                                             AS worker_id,
       w.last_name || ' ' || w.first_name               AS worker_name,
       w.position,
       w.status,
       COUNT(pw.id)                                     AS works_count,
       COALESCE(SUM(pw.price * pw.quantity), 0)         AS total_revenue,
       ROUND(COALESCE(SUM(pw.price * pw.quantity), 0) * w.salary_percent / 100.0, 2) AS total_salary
FROM workers w
LEFT JOIN performed_works pw ON pw.worker_id = w.id
GROUP BY w.id, w.position, w.status, w.salary_percent;

-- Статистика по услугам: сколько раз выполнялась, какая выручка
CREATE VIEW vw_service_statistics AS
SELECT s.id                                             AS service_id,
       s.name                                           AS service_name,
       cc.name                                          AS category_name,
       COUNT(pw.id)                                     AS works_count,
       COALESCE(SUM(pw.price * pw.quantity), 0)         AS revenue
FROM services s
JOIN car_categories cc ON cc.id = s.category_id
LEFT JOIN performed_works pw ON pw.service_id = s.id
GROUP BY s.id, s.name, cc.name;

BEGIN TRANSACTION;

-- --------------------------- справочники ---------------------------
INSERT INTO car_categories (id, name) VALUES
    (1, 'Седан'),
    (2, 'Хэтчбек'),
    (3, 'Кроссовер'),
    (4, 'Внедорожник'),
    (5, 'Минивэн'),
    (6, 'Грузовой');

INSERT INTO services (id, category_id, name, duration_min, price, description) VALUES
    (1, 1, 'Замена масла и фильтров', 30, 2500, 'Работа «Замена масла и фильтров» для категории «Седан»'),
    (2, 2, 'Замена масла и фильтров', 30, 2400, 'Работа «Замена масла и фильтров» для категории «Хэтчбек»'),
    (3, 3, 'Замена масла и фильтров', 35, 2800, 'Работа «Замена масла и фильтров» для категории «Кроссовер»'),
    (4, 4, 'Замена масла и фильтров', 40, 3200, 'Работа «Замена масла и фильтров» для категории «Внедорожник»'),
    (5, 5, 'Замена масла и фильтров', 35, 2900, 'Работа «Замена масла и фильтров» для категории «Минивэн»'),
    (6, 1, 'Диагностика подвески', 40, 1500, 'Работа «Диагностика подвески» для категории «Седан»'),
    (7, 3, 'Диагностика подвески', 45, 1800, 'Работа «Диагностика подвески» для категории «Кроссовер»'),
    (8, 4, 'Диагностика подвески', 45, 2000, 'Работа «Диагностика подвески» для категории «Внедорожник»'),
    (9, 6, 'Диагностика подвески', 60, 2500, 'Работа «Диагностика подвески» для категории «Грузовой»'),
    (10, 1, 'Замена тормозных колодок', 60, 4000, 'Работа «Замена тормозных колодок» для категории «Седан»'),
    (11, 2, 'Замена тормозных колодок', 55, 3800, 'Работа «Замена тормозных колодок» для категории «Хэтчбек»'),
    (12, 3, 'Замена тормозных колодок', 70, 4500, 'Работа «Замена тормозных колодок» для категории «Кроссовер»'),
    (13, 4, 'Замена тормозных колодок', 80, 5000, 'Работа «Замена тормозных колодок» для категории «Внедорожник»'),
    (14, 1, 'Развал-схождение', 60, 5000, 'Работа «Развал-схождение» для категории «Седан»'),
    (15, 2, 'Развал-схождение', 55, 5000, 'Работа «Развал-схождение» для категории «Хэтчбек»'),
    (16, 3, 'Развал-схождение', 60, 5500, 'Работа «Развал-схождение» для категории «Кроссовер»'),
    (17, 4, 'Развал-схождение', 75, 6000, 'Работа «Развал-схождение» для категории «Внедорожник»'),
    (18, 5, 'Развал-схождение', 60, 5200, 'Работа «Развал-схождение» для категории «Минивэн»'),
    (19, 1, 'Шиномонтаж (комплект)', 40, 3000, 'Работа «Шиномонтаж (комплект)» для категории «Седан»'),
    (20, 2, 'Шиномонтаж (комплект)', 40, 3000, 'Работа «Шиномонтаж (комплект)» для категории «Хэтчбек»'),
    (21, 3, 'Шиномонтаж (комплект)', 50, 3500, 'Работа «Шиномонтаж (комплект)» для категории «Кроссовер»'),
    (22, 4, 'Шиномонтаж (комплект)', 60, 4000, 'Работа «Шиномонтаж (комплект)» для категории «Внедорожник»'),
    (23, 6, 'Шиномонтаж (комплект)', 90, 6000, 'Работа «Шиномонтаж (комплект)» для категории «Грузовой»'),
    (24, 1, 'Замена ремня ГРМ', 120, 8000, 'Работа «Замена ремня ГРМ» для категории «Седан»'),
    (25, 3, 'Замена ремня ГРМ', 150, 9500, 'Работа «Замена ремня ГРМ» для категории «Кроссовер»'),
    (26, 5, 'Замена ремня ГРМ', 150, 9000, 'Работа «Замена ремня ГРМ» для категории «Минивэн»'),
    (27, 1, 'Ремонт двигателя (капитальный)', 480, 45000, 'Работа «Ремонт двигателя (капитальный)» для категории «Седан»'),
    (28, 4, 'Ремонт двигателя (капитальный)', 600, 55000, 'Работа «Ремонт двигателя (капитальный)» для категории «Внедорожник»'),
    (29, 6, 'Ремонт двигателя (капитальный)', 720, 70000, 'Работа «Ремонт двигателя (капитальный)» для категории «Грузовой»'),
    (30, 1, 'Заправка кондиционера', 60, 4500, 'Работа «Заправка кондиционера» для категории «Седан»'),
    (31, 3, 'Заправка кондиционера', 60, 4800, 'Работа «Заправка кондиционера» для категории «Кроссовер»'),
    (32, 4, 'Заправка кондиционера', 75, 5200, 'Работа «Заправка кондиционера» для категории «Внедорожник»'),
    (33, 5, 'Заправка кондиционера', 75, 5000, 'Работа «Заправка кондиционера» для категории «Минивэн»'),
    (34, 1, 'Замена аккумулятора', 20, 1500, 'Работа «Замена аккумулятора» для категории «Седан»'),
    (35, 2, 'Замена аккумулятора', 20, 1500, 'Работа «Замена аккумулятора» для категории «Хэтчбек»'),
    (36, 3, 'Замена аккумулятора', 25, 1800, 'Работа «Замена аккумулятора» для категории «Кроссовер»'),
    (37, 4, 'Замена аккумулятора', 25, 1800, 'Работа «Замена аккумулятора» для категории «Внедорожник»'),
    (38, 1, 'Кузовной ремонт (царапина, покраска)', 180, 12000, 'Работа «Кузовной ремонт (царапина, покраска)» для категории «Седан»'),
    (39, 3, 'Кузовной ремонт (царапина, покраска)', 200, 14000, 'Работа «Кузовной ремонт (царапина, покраска)» для категории «Кроссовер»'),
    (40, 4, 'Кузовной ремонт (царапина, покраска)', 240, 16000, 'Работа «Кузовной ремонт (царапина, покраска)» для категории «Внедорожник»'),
    (41, 1, 'Замена сцепления', 240, 15000, 'Работа «Замена сцепления» для категории «Седан»'),
    (42, 3, 'Замена сцепления', 300, 18000, 'Работа «Замена сцепления» для категории «Кроссовер»'),
    (43, 6, 'Замена сцепления', 360, 22000, 'Работа «Замена сцепления» для категории «Грузовой»'),
    (44, 1, 'Техническое обслуживание (ТО-2)', 180, 12000, 'Работа «Техническое обслуживание (ТО-2)» для категории «Седан»'),
    (45, 3, 'Техническое обслуживание (ТО-2)', 210, 14000, 'Работа «Техническое обслуживание (ТО-2)» для категории «Кроссовер»'),
    (46, 4, 'Техническое обслуживание (ТО-2)', 240, 16000, 'Работа «Техническое обслуживание (ТО-2)» для категории «Внедорожник»'),
    (47, 6, 'Техническое обслуживание (ТО-2)', 300, 20000, 'Работа «Техническое обслуживание (ТО-2)» для категории «Грузовой»');

-- --------------------------- работники -----------------------------
INSERT INTO workers (id, last_name, first_name, middle_name, phone, email, position,
                    hire_date, dismissal_date, status, salary_percent, notes) VALUES
    (1, 'Петров', 'Алексей', 'Иванович', '+7-900-101-01-01', 'petrov.a@stomaster.ru', 'мастер', '2023-03-01', NULL, 'active', 30, NULL),
    (2, 'Смирнов', 'Дмитрий', 'Олегович', '+7-900-102-02-02', 'smirnov.d@stomaster.ru', 'мастер', '2024-06-15', NULL, 'active', 25, NULL),
    (3, 'Кузнецов', 'Игорь', 'Сергеевич', '+7-900-103-03-03', 'kuznetsov.i@stomaster.ru', 'старший мастер', '2022-01-10', NULL, 'active', 35, NULL),
    (4, 'Волков', 'Максим', 'Андреевич', '+7-900-104-04-04', 'volkov.m@stomaster.ru', 'мастер', '2025-02-01', NULL, 'active', 28, NULL),
    (5, 'Соколова', 'Ольга', 'Викторовна', '+7-900-105-05-05', 'sokolova.o@stomaster.ru', 'мастер', '2024-09-01', NULL, 'active', 27, NULL),
    (6, 'Морозов', 'Андрей', 'Николаевич', '+7-900-106-06-06', 'morozov.a@stomaster.ru', 'мастер', '2023-05-20', '2026-08-31', 'dismissed', 32, NULL),
    (7, 'Лебедев', 'Павел', 'Сергеевич', '+7-900-107-07-07', 'lebedev.p@stomaster.ru', 'администратор', '2021-11-01', NULL, 'active', 0, NULL);

-- Специализация мастеров: все категории услуг выбранных названий
INSERT INTO specializations (worker_id, service_id) VALUES
    (1, 1),
    (1, 2),
    (1, 3),
    (1, 4),
    (1, 5),
    (1, 6),
    (1, 7),
    (1, 8),
    (1, 9),
    (1, 10),
    (1, 11),
    (1, 12),
    (1, 13),
    (1, 24),
    (1, 25),
    (1, 26),
    (2, 1),
    (2, 2),
    (2, 3),
    (2, 4),
    (2, 5),
    (2, 6),
    (2, 7),
    (2, 8),
    (2, 9),
    (2, 14),
    (2, 15),
    (2, 16),
    (2, 17),
    (2, 18),
    (2, 19),
    (2, 20),
    (2, 21),
    (2, 22),
    (2, 23),
    (3, 24),
    (3, 25),
    (3, 26),
    (3, 27),
    (3, 28),
    (3, 29),
    (3, 41),
    (3, 42),
    (3, 43),
    (3, 44),
    (3, 45),
    (3, 46),
    (3, 47),
    (4, 19),
    (4, 20),
    (4, 21),
    (4, 22),
    (4, 23),
    (4, 34),
    (4, 35),
    (4, 36),
    (4, 37),
    (4, 38),
    (4, 39),
    (4, 40),
    (5, 1),
    (5, 2),
    (5, 3),
    (5, 4),
    (5, 5),
    (5, 19),
    (5, 20),
    (5, 21),
    (5, 22),
    (5, 23),
    (5, 30),
    (5, 31),
    (5, 32),
    (5, 33),
    (5, 34),
    (5, 35),
    (5, 36),
    (5, 37),
    (6, 6),
    (6, 7),
    (6, 8),
    (6, 9),
    (6, 10),
    (6, 11),
    (6, 12),
    (6, 13),
    (6, 27),
    (6, 28),
    (6, 29);

-- Индивидуальные графики работы
INSERT INTO work_schedules (worker_id, weekday, start_time, end_time) VALUES
    (1, 1, '09:00', '18:00'),
    (1, 2, '09:00', '18:00'),
    (1, 3, '09:00', '18:00'),
    (1, 4, '09:00', '18:00'),
    (1, 5, '09:00', '18:00'),
    (2, 1, '09:00', '18:00'),
    (2, 2, '09:00', '18:00'),
    (2, 3, '09:00', '18:00'),
    (2, 4, '09:00', '18:00'),
    (2, 5, '09:00', '18:00'),
    (3, 1, '08:00', '17:00'),
    (3, 2, '08:00', '17:00'),
    (3, 3, '08:00', '17:00'),
    (3, 4, '08:00', '17:00'),
    (3, 5, '08:00', '17:00'),
    (4, 1, '09:00', '18:00'),
    (4, 2, '09:00', '18:00'),
    (4, 3, '09:00', '18:00'),
    (4, 4, '09:00', '18:00'),
    (4, 5, '09:00', '18:00'),
    (5, 2, '10:00', '19:00'),
    (5, 3, '10:00', '19:00'),
    (5, 4, '10:00', '19:00'),
    (5, 5, '10:00', '19:00'),
    (5, 6, '10:00', '19:00'),
    (6, 1, '09:00', '18:00'),
    (6, 2, '09:00', '18:00'),
    (6, 3, '09:00', '18:00'),
    (6, 4, '09:00', '18:00'),
    (6, 5, '09:00', '18:00'),
    (7, 1, '09:00', '18:00'),
    (7, 2, '09:00', '18:00'),
    (7, 3, '09:00', '18:00'),
    (7, 4, '09:00', '18:00'),
    (7, 5, '09:00', '18:00');

-- --------------------------- клиенты и автомобили ------------------
INSERT INTO clients (id, last_name, first_name, phone, email, created_at) VALUES
    (1, 'Иванов', 'Сергей', '+7-900-201-01-01', 'ivanov.sp@mail.ru', '2026-01-15 10:20:00'),
    (2, 'Смирнова', 'Елена', '+7-900-202-02-02', 'smirnova.ev@mail.ru', '2026-02-03 12:45:00'),
    (3, 'Козлов', 'Андрей', '+7-900-203-03-03', 'kozlov.an@mail.ru', '2026-03-11 09:10:00'),
    (4, 'Новикова', 'Татьяна', '+7-900-204-04-04', 'novikova.to@mail.ru', '2026-04-22 16:30:00'),
    (5, 'Фёдоров', 'Павел', '+7-900-205-05-05', 'fedorov.pi@mail.ru', '2026-05-05 11:05:00'),
    (6, 'Морозова', 'Ирина', '+7-900-206-06-06', 'morozova.ia@mail.ru', '2026-06-18 14:15:00'),
    (7, 'Орлов', 'Виктор', '+7-900-207-07-07', 'orlov.vs@mail.ru', '2026-07-09 08:40:00');

INSERT INTO cars (id, client_id, category_id, brand, model, year, state_number, vin) VALUES
    (1, 1, 1, 'Lada', 'Vesta', 2021, 'О111ОО 26', 'XTA210990Y2763172'),
    (2, 1, 3, 'Hyundai', 'Creta', 2023, 'О222ОО 26', 'Z94K241BBMR123456'),
    (3, 2, 2, 'Kia', 'Rio', 2019, 'О333ОО 26', 'Z94C241BBKR654321'),
    (4, 3, 4, 'Toyota', 'Land Cruiser', 2020, 'О444ОО 26', 'JTMHV05J104123789'),
    (5, 4, 3, 'Chery', 'Tiggo 7', 2022, 'О555ОО 26', 'LVVDB21B8ND123654'),
    (6, 5, 6, 'ГАЗ', 'ГАЗель Next', 2021, 'О666ОО 26', 'X96330500M2712345'),
    (7, 6, 1, 'Skoda', 'Octavia', 2020, 'О777ОО 26', 'TMBAG7NE0L0312345'),
    (8, 7, 5, 'Toyota', 'Alphard', 2021, 'О888ОО 26', 'JTNGH32H704512345');

-- --------------------------- предварительная запись ----------------
INSERT INTO appointments (id, client_id, car_id, worker_id, service_id,
                          appointment_date, start_time, status, comment) VALUES
    (1, 1, 1, 1, 1, '2026-10-05', '09:00', 'done', NULL),
    (2, 3, 4, 3, 28, '2026-10-05', '10:00', 'done', NULL),
    (3, 2, 3, 2, 2, '2026-10-06', '09:30', 'done', NULL),
    (4, 4, 5, 5, 31, '2026-10-08', '14:00', 'done', NULL),
    (5, 5, 6, 3, 43, '2026-10-12', '09:00', 'done', NULL),
    (6, 6, 7, 6, 10, '2026-10-14', '10:00', 'done', NULL),
    (7, 7, 8, 1, 5, '2026-10-15', '12:00', 'done', NULL),
    (8, 4, 5, 4, 39, '2026-10-20', '09:00', 'done', NULL),
    (9, 2, 3, 2, 15, '2026-10-22', '15:00', 'canceled', NULL),
    (10, 2, 3, 1, 11, '2026-11-03', '09:00', 'done', NULL),
    (11, 5, 6, 3, 47, '2026-11-06', '09:00', 'done', NULL),
    (12, 6, 7, 5, 1, '2026-11-10', '11:00', 'done', NULL),
    (13, 7, 8, 5, 33, '2026-11-13', '13:00', 'done', NULL),
    (14, 3, 4, 3, 46, '2026-11-17', '09:00', 'done', NULL),
    (15, 4, 5, 4, 21, '2026-11-20', '10:00', 'done', NULL),
    (16, 1, 2, 4, 36, '2026-11-24', '16:00', 'done', NULL),
    (17, 2, 3, 2, 20, '2026-12-01', '09:00', 'done', NULL),
    (18, 5, 6, 3, 29, '2026-12-03', '09:00', 'done', NULL),
    (19, 6, 7, 1, 1, '2026-12-08', '10:00', 'done', NULL),
    (20, 7, 8, 2, 5, '2026-12-11', '09:00', 'done', NULL),
    (21, 3, 4, 4, 40, '2026-12-15', '09:00', 'done', NULL),
    (22, 4, 5, 5, 36, '2026-12-29', '10:00', 'booked', NULL),
    (23, 1, 1, 1, 1, '2026-12-29', '09:00', 'booked', NULL),
    (24, 2, 3, 5, 35, '2026-12-30', '12:00', 'booked', NULL);

-- --------------------------- фактически выполненные работы ---------
INSERT INTO performed_works (appointment_id, worker_id, service_id, car_id,
                             performed_at, quantity, price) VALUES
    (1, 1, 1, 1, '2026-10-05 09:00:00', 1, 2500),
    (2, 3, 28, 4, '2026-10-05 10:00:00', 1, 55000),
    (3, 2, 2, 3, '2026-10-06 09:30:00', 1, 2400),
    (4, 5, 31, 5, '2026-10-08 14:00:00', 1, 4800),
    (5, 3, 43, 6, '2026-10-12 09:00:00', 1, 22000),
    (6, 6, 10, 7, '2026-10-14 10:00:00', 1, 4000),
    (7, 1, 5, 8, '2026-10-15 12:00:00', 1, 2900),
    (8, 4, 39, 5, '2026-10-20 09:00:00', 1, 14000),
    (10, 1, 11, 3, '2026-11-03 09:00:00', 1, 3800),
    (11, 3, 47, 6, '2026-11-06 09:00:00', 1, 20000),
    (12, 5, 1, 7, '2026-11-10 11:00:00', 1, 2500),
    (13, 5, 33, 8, '2026-11-13 13:00:00', 1, 5000),
    (14, 3, 46, 4, '2026-11-17 09:00:00', 1, 16000),
    (15, 4, 21, 5, '2026-11-20 10:00:00', 1, 3500),
    (16, 4, 36, 2, '2026-11-24 16:00:00', 1, 1800),
    (17, 2, 20, 3, '2026-12-01 09:00:00', 1, 3000),
    (18, 3, 29, 6, '2026-12-03 09:00:00', 1, 70000),
    (19, 1, 1, 7, '2026-12-08 10:00:00', 1, 2500),
    (20, 2, 5, 8, '2026-12-11 09:00:00', 1, 2900),
    (21, 4, 40, 4, '2026-12-15 09:00:00', 1, 16000);

COMMIT;
