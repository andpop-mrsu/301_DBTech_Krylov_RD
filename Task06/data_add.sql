-- Лабораторная работа 6. Добавление новых данных.
-- Запуск: sqlite3 movies_rating.db < data_add.sql
-- Все запросы не зависят от количества и конкретных id уже существующих записей:
-- строки ищутся по содержательным полям (email, название, жанр).

PRAGMA foreign_keys = ON;

-- 1. Пять новых пользователей (я и четыре соседа по списку группы).
--    Дата регистрации берётся из системного времени.
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES
    ('Роман', 'Крылов', 'krylov3103@mail.ru', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'engineer')),
    ('Иван', 'Иванов', 'ivanov6336@mail.ru', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
    ('Алексей', 'Смирнов', 'smirnov3820@mail.ru', 'male', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
    ('Анна', 'Сидорова', 'sidorova9009@mail.ru', 'female', date('now'), (SELECT id FROM occupations WHERE name = 'student')),
    ('Мария', 'Кузнецова', 'kuznetsova8666@mail.ru', 'female', date('now'), (SELECT id FROM occupations WHERE name = 'student'));

-- 2. Три новых фильма разных жанров.
INSERT INTO movies (title, year)
VALUES
    ('Мой первый фильм (2025)', 2025),
    ('Мой второй фильм (2025)', 2025),
    ('Мой третий фильм (2025)', 2025);

--    Привязка фильмов к жанрам через справочник genres. Жанры уже есть в базе,
--    INSERT OR IGNORE страхует от их отсутствия в другой версии датасета.
INSERT OR IGNORE INTO genres (name) VALUES ('Drama'), ('Comedy'), ('Sci-Fi');

WITH v (title, genre) AS (
    VALUES
    ('Мой первый фильм (2025)', 'Drama'),
    ('Мой второй фильм (2025)', 'Comedy'),
    ('Мой третий фильм (2025)', 'Sci-Fi')
)
INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id
FROM v
JOIN movies AS m ON m.title = v.title
JOIN genres AS g ON g.name  = v.genre;

-- 3. Три новых отзыва о добавленных фильмах от меня.
--    Пользователь и фильм выбираются по e-mail и названию, а не по id.
WITH v (email, title, rating) AS (
    VALUES
    ('krylov3103@mail.ru', 'Мой первый фильм (2025)', 5.0),
    ('krylov3103@mail.ru', 'Мой второй фильм (2025)', 4.0),
    ('krylov3103@mail.ru', 'Мой третий фильм (2025)', 3.5)
)
INSERT INTO ratings (user_id, movie_id, rating, timestamp)
SELECT u.id, m.id, v.rating, strftime('%s', 'now')
FROM v
JOIN users  AS u ON u.email = v.email
JOIN movies AS m ON m.title = v.title;
