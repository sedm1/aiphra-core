-- Схема принадлежит приложению. Выполнять один раз в пустой тестовой БД MySQL.
CREATE TABLE calendars (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    INDEX ix_owner (owner_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    calendar_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    starts_at DATETIME(6) NOT NULL COMMENT 'UTC',
    ends_at DATETIME(6) NOT NULL COMMENT 'UTC, exclusive',
    all_day BOOLEAN NOT NULL DEFAULT FALSE,
    description TEXT NOT NULL,
    location VARCHAR(255) NULL,
    status ENUM('CONFIRMED', 'TENTATIVE', 'CANCELLED') NOT NULL DEFAULT 'CONFIRMED',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    INDEX ix_calendar_start (calendar_id, starts_at, id),
    FOREIGN KEY (calendar_id) REFERENCES calendars (id),
    CHECK (ends_at >= starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
