<?php

namespace AiphraCore\Providers\GoogleCalendar\Internal;

use AiphraCore\Exceptions\ProviderResponseException;
use AiphraCore\Http\{Errors, HttpClient};
use AiphraCore\Objects\Calendars\Calendar;

/**
 * Создание календаря через Google REST API.
 *
 * @internal
 */
final readonly class CalendarWriter {
    /**
     * Подключить авторизованный HTTP-транспорт.
     */
    public function __construct(private HttpClient $http) {}

    /**
     * Создать календарь и вернуть метаданные из ответа.
     */
    public function create(string $name, ?string $timezone): Calendar {
        $body = ['summary' => $name];
        if ($timezone !== null) {
            $body['timeZone'] = $timezone;
        }
        $response = $this->http->request('POST', 'https://www.googleapis.com/calendar/v3/calendars', [
            'Content-Type' => 'application/json',
        ], json_encode($body, JSON_THROW_ON_ERROR));
        Errors::check($response);

        $calendar = $response->json();
        $id = $calendar['id'] ?? null;
        $summary = $calendar['summary'] ?? $name;
        $zone = $calendar['timeZone'] ?? $timezone;
        if (!is_string($id) || $id === '' || !is_string($summary) || ($zone !== null && !is_string($zone))) {
            throw new ProviderResponseException('Google returned invalid calendar metadata.');
        }

        return new Calendar($id, $summary, $zone);
    }
}
