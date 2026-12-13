<?php

namespace AiphraCore\CalDav\Calendar;

use AiphraCore\CalDav\WebDav\{Connection, Resource, UrlResolver};
use AiphraCore\Exceptions\{ProviderResponseException, ResourceNotFoundException};
use AiphraCore\Objects\Calendars\{Calendar, EventPermissions};
use Closure;

/**
 * Поиск календарей и сопоставление ID с URL CalDAV.
 *
 * @internal
 */
final readonly class CalendarCollection {
    /**
     * Подключить преобразователи ID календарей.
     *
     * @param (Closure(string): string)|null $calendarUrl Преобразователь ID в URL.
     * @param (Closure(string): string)|null $calendarId Преобразователь URL в ID.
     */
    public function __construct(
        private Connection $connection,
        private ?Closure $calendarUrl,
        private ?Closure $calendarId,
    ) {}

    /**
     * Вернуть уникальные календари пользователя.
     *
     * @return iterable<Calendar>
     */
    public function all(): iterable {
        $folders = $this->folders();
        if ($folders === []) {
            throw new ProviderResponseException('CalDAV discovery did not return calendar-home-set.');
        }

        $seen = [];
        foreach ($folders as $folder) {
            foreach ($this->read($folder, includeChildren: true) as $calendar) {
                $key = $this->key($calendar->id);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                yield $calendar;
            }
        }
    }

    /**
     * Прочитать метаданные календаря по ID.
     */
    public function get(string $id): Calendar {
        $url = $this->url($id);
        $id = $this->id($url);
        $key = $this->key($id);
        foreach ($this->read($url) as $calendar) {
            if ($this->key($calendar->id) === $key) {
                return new Calendar($id, $calendar->name, $calendar->timezone, $calendar->eventPermissions);
            }
        }
        throw new ResourceNotFoundException('Calendar not found.');
    }

    /**
     * Получить проверенный URL календаря по публичному ID.
     */
    public function url(string $id): string {
        $url = $this->calendarUrl === null ? $id : ($this->calendarUrl)($id);

        return $this->connection->urls->resolve($url);
    }

    /**
     * Прочитать свойства календаря или дочерних календарей папки.
     *
     * @return iterable<Calendar>
     */
    private function read(string $url, bool $includeChildren = false): iterable {
        $base = $includeChildren ? UrlResolver::collectionBase($url) : $url;
        $properties = '<d:resourcetype/><d:displayname/><d:current-user-privilege-set/>';
        foreach ($this->connection->propfind($url, $properties, $includeChildren) as $resource) {
            // Календарь помечен элементом calendar в resourcetype.
            if (!$resource->hasChildElement('DAV:', 'resourcetype', 'urn:ietf:params:xml:ns:caldav', 'calendar')) {
                continue;
            }
            $href = $this->connection->urls->resolve($resource->url, str_starts_with($resource->url, '?') ? $url : $base);
            yield new Calendar($this->id($href), $resource->text('DAV:', 'displayname'), eventPermissions: self::permissions($resource));
        }
    }

    /**
     * Прочитать права коллекции по RFC 3744. Отдельные ресурсы могут иметь собственные ограничения.
     */
    private static function permissions(Resource $resource): ?EventPermissions {
        $property = 'current-user-privilege-set';
        if (!$resource->hasProperty('DAV:', $property)) {
            return null;
        }
        $has = static fn (string $name): bool => $resource->hasChildElement('DAV:', $property, 'DAV:', $name);
        $write = $has('all') || $has('write');

        return new EventPermissions(
            create: $write || $has('bind'),
            update: $write || $has('write-content'),
            delete: $write || $has('unbind'),
        );
    }

    /**
     * Найти папки календарей, при необходимости через адрес пользователя.
     *
     * @return list<string>
     */
    private function folders(): array {
        $serverUrl = $this->connection->serverUrl;
        [$folders, $principal] = $this->discovery($serverUrl);
        if ($folders === [] && $principal !== null && $principal !== $serverUrl) {
            [$folders] = $this->discovery($principal);
        }

        return array_values(array_unique($folders));
    }

    /**
     * Прочитать адреса папок и текущего пользователя одним PROPFIND.
     *
     * @return array{list<string>, ?string}
     */
    private function discovery(string $url): array {
        $folders = [];
        $principal = null;
        foreach ($this->connection->propfind($url, '<d:current-user-principal/><c:calendar-home-set/>') as $resource) {
            foreach ($resource->links('urn:ietf:params:xml:ns:caldav', 'calendar-home-set') as $href) {
                $folders[] = $this->connection->urls->resolve($href, $url);
            }
            $href = array_first($resource->links('DAV:', 'current-user-principal'));
            if ($href !== null) {
                $principal = $this->connection->urls->resolve($href, $url);
            }
        }

        return [$folders, $principal];
    }

    /**
     * Перевести URL календаря в формат ID провайдера.
     */
    private function id(string $url): string {
        return $this->calendarId === null ? $url : ($this->calendarId)($url);
    }

    /**
     * Собрать ключ календаря с учётом слеша в URL.
     */
    private function key(string $id): string {
        return $this->calendarId === null ? UrlResolver::collectionBase($id) : $id;
    }
}
