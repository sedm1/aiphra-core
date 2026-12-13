<?php

namespace Example\Calendar;

use AiphraCore\Enums\EventStatus;
use AiphraCore\Exceptions\{ProviderException, ResourceNotFoundException, ValidationException};
use AiphraCore\Objects\Calendars\{Calendar, EventPermissions};
use AiphraCore\Objects\Events\{Event, EventData};
use AiphraCore\Queries\Selection;
use AiphraCore\Sources\{EventWriteValidator, EventWriter, Reader};
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

/**
 * Открыть календари одного владельца. Схему и SQL определяет приложение.
 */
final readonly class MySqlDriver implements Reader, EventWriter, EventWriteValidator {
    /**
     * Получить подключение и ID владельца из приложения.
     */
    public function __construct(private PDO $db, private int $ownerId) {}

    /**
     * Перечислить доступные календари.
     */
    public function calendars(): iterable {
        $sql = 'SELECT id, name, timezone FROM calendars WHERE owner_id = ? ORDER BY id';
        $query = $this->db->prepare($sql);
        $query->execute([$this->ownerId]);
        foreach ($query as $row) {
            yield new Calendar((string) $row['id'], $row['name'], $row['timezone'], new EventPermissions(true, true, true));
        }
    }

    /**
     * Вернуть один календарь, не раскрывая чужие записи.
     */
    public function calendar(string $id): Calendar {
        $query = $this->db->prepare('SELECT id, name, timezone FROM calendars WHERE id = ? AND owner_id = ?');
        $query->execute([$id, $this->ownerId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || (string) $row['id'] !== $id) {
            throw new ResourceNotFoundException('Календарь недоступен.');
        }

        return new Calendar($id, $row['name'], $row['timezone'], new EventPermissions(true, true, true));
    }

    /**
     * Отобрать кандидатов в MySQL. Точные фильтры, offset и limit применит ядро.
     */
    public function events(string $calendarId, Selection $selection): iterable {
        $calendar = $this->calendar($calendarId);
        $zone = new DateTimeZone($calendar->timezone ?? 'UTC');
        $utc = new DateTimeZone('UTC');
        $sql = 'SELECT e.* FROM events e JOIN calendars c ON c.id = e.calendar_id
                WHERE c.id = ? AND c.owner_id = ?';
        $params = [$calendarId, $this->ownerId];

        $ids = $selection->candidateIds();
        if ($ids === []) {
            return;
        }
        if ($ids !== null && count($ids) <= 500) {
            $sql .= ' AND e.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }
        $range = $selection->candidateRange();
        if ($range !== null) {
            // Включить точки на левой границе. Точное пересечение проверит DateRange.
            $sql .= ' AND e.starts_at < ? AND e.ends_at >= ?';
            $params[] = self::utc($range->to);
            $params[] = self::utc($range->from);
        }
        $query = $this->db->prepare($sql . ' ORDER BY e.starts_at, e.id');
        $query->execute($params);
        foreach ($query as $row) {
            yield new Event(
                id: (string) $row['id'],
                title: $row['title'],
                start: (new DateTimeImmutable($row['starts_at'], $utc))->setTimezone($zone),
                end: (new DateTimeImmutable($row['ends_at'], $utc))->setTimezone($zone),
                allDay: (bool) $row['all_day'],
                status: EventStatus::from($row['status']),
                attendees: null,
                description: $row['description'],
                location: $row['location'],
                nativeData: ['revision' => (int) $row['revision']],
                knownAbsentFields: $row['location'] === null ? ['location'] : [],
            );
        }
    }

    /**
     * Заранее проверить ограничения VARCHAR(255) и TEXT без обращения к MySQL.
     */
    public function validateEvent(string $calendarId, ?Event $current, ?EventData $data): void {
        if ($data === null) {
            return;
        }
        foreach ([$data->title, $data->location ?? ''] as $value) {
            if (preg_match('/\A.{0,255}\z/us', $value) !== 1) {
                throw new ValidationException('Заголовок и место могут содержать до 255 символов UTF-8.');
            }
        }
        if (strlen($data->description) > 65535 || preg_match('//u', $data->description) !== 1) {
            throw new ValidationException('Описание должно занимать до 65 535 байт в UTF-8.');
        }
    }

    /**
     * Создать запись с новой версией.
     */
    public function createEvent(string $calendarId, EventData $data): Event {
        try {
            return $this->save($calendarId, $data);
        } catch (PDOException $error) {
            throw new ProviderException('Ошибка добавления в MySQL.', previous: $error);
        }
    }

    /**
     * Изменить только ту версию записи, которую выбрало ядро.
     */
    public function updateEvent(string $calendarId, Event $current, EventData $data): Event {
        try {
            return $this->save($calendarId, $data, $current);
        } catch (PDOException $error) {
            throw new ProviderException('Ошибка изменения в MySQL.', previous: $error);
        }
    }

    /**
     * Привести даты к формату хранилища и проверить владельца в запросе записи.
     */
    private function save(string $calendarId, EventData $data, ?Event $old = null): Event {
        $this->validateEvent($calendarId, $old, $data);
        $calendar = $this->calendar($calendarId);
        $zone = new DateTimeZone($calendar->timezone ?? 'UTC');
        // Для целого дня сохраняются именно даты, в том числе при импорте из другого пояса.
        $start = $data->allDay ? new DateTimeImmutable($data->start->format('Y-m-d'), $zone) : $data->start->setTimezone($zone);
        $end = $data->allDay ? new DateTimeImmutable($data->end->format('Y-m-d'), $zone) : $data->end->setTimezone($zone);
        $values = [$data->title, self::utc($start), self::utc($end), $data->allDay ? 1 : 0, $data->description, $data->location];
        if ($old === null) {
            $query = $this->db->prepare(
                'INSERT INTO events (title, starts_at, ends_at, all_day, description, location, calendar_id)
                 SELECT ?, ?, ?, ?, ?, ?, id FROM calendars WHERE id = ? AND owner_id = ?'
            );
            $query->execute([...$values, $calendarId, $this->ownerId]);
            if ($query->rowCount() !== 1) {
                throw new ResourceNotFoundException('Календарь недоступен.');
            }
            $id = $this->db->lastInsertId();
            $revision = 1;
        } else {
            $id = $old->id;
            $revision = $old->native()['revision'];
            $query = $this->db->prepare(
                'UPDATE events e JOIN calendars c ON c.id = e.calendar_id
                 SET e.title = ?, e.starts_at = ?, e.ends_at = ?, e.all_day = ?, e.description = ?,
                     e.location = ?, e.revision = e.revision + 1
                 WHERE c.id = ? AND c.owner_id = ? AND e.id = ? AND e.revision = ?'
            );
            $query->execute([...$values, $calendarId, $this->ownerId, $id, $revision]);
            if ($query->rowCount() !== 1) {
                throw new ProviderException('Событие уже изменено или недоступно.', 409);
            }
            ++$revision;
        }

        return new Event(
            $id, $data->title, $start, $end, $data->allDay, $old->status ?? EventStatus::Confirmed,
            description: $data->description, location: $data->location, nativeData: ['revision' => $revision],
            knownAbsentFields: $data->location === null ? ['location'] : [],
        );
    }

    /**
     * Удалить запись, только если её версия не изменилась с момента выборки.
     */
    public function deleteEvent(string $calendarId, Event $current): void {
        try {
            $query = $this->db->prepare(
                'DELETE e FROM events e JOIN calendars c ON c.id = e.calendar_id
                 WHERE c.id = ? AND c.owner_id = ? AND e.id = ? AND e.revision = ?'
            );
            $query->execute([$calendarId, $this->ownerId, $current->id, $current->native()['revision']]);
        } catch (PDOException $error) {
            throw new ProviderException('Ошибка удаления в MySQL.', previous: $error);
        }
        if ($query->rowCount() !== 1) {
            throw new ProviderException('Событие уже изменено или недоступно.', 409);
        }
    }

    /**
     * Сериализовать момент времени в DATETIME(6).
     */
    private static function utc(DateTimeImmutable $time): string {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }
}
