<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Http\Response;
use AiphraCore\Providers\YandexCalendar\Provider;

return [
    'Провайдер поддерживает запись событий' => static function (): void {
        $provider = new Provider('me@yandex.ru', 'app-password', new FakeHttp());
        $query = $provider->calendar('https://caldav.yandex.ru/calendars/me/work/')->events();
        $methods = new ReflectionObject($query);
        same(true, $methods->hasMethod('edit'));
        same(true, $methods->hasMethod('add'));
        same(true, $methods->hasMethod('del'));
        same(false, (new ReflectionObject($provider->calendars()))->hasMethod('add'));
    },
    /**
     * Фильтр и offset выбирают событие до PUT. При limit(0) запросов нет.
     */
    'Правка учитывает выбранную страницу и ETag события' => static function (): void {
        $calendar = 'https://caldav.yandex.ru/calendars/me/work/';
        $rows = '';
        foreach (['First match', 'Other', 'Second match', 'Last match'] as $index => $title) {
            $rows .= entry('/calendars/me/work/' . $index . '.ics', '<d:getetag>"v' . $index . '"</d:getetag><c:calendar-data>' . xmlText(eventIcs($title)) . '</c:calendar-data>');
        }
        $http = (new FakeHttp())->expect('REPORT', $calendar, static function (array $headers, string $body) use ($rows): Response {
            same(true, str_contains($body, '<d:getetag/>'));

            return multi($rows);
        })->expect('PUT', $calendar . '2.ics', static function (array $headers, string $body): Response {
            same('"v2"', $headers['If-Match']);
            same(true, str_contains($body, 'DESCRIPTION:Updated'));

            return new Response(204);
        });
        $events = (new Provider('me@yandex.ru', 'app-password', $http))->calendar($calendar)->events();
        $query = $events->setFilters(new Filter(EventField::Title, Operator::Contains, ['match']))->offset(1);
        same([], $query->limit(0)->set([[EventField::Description, 'Skipped']])->edit()->succeeded);
        $result = $query->limit(1)->set([[EventField::Description, 'Updated']])->edit();
        same([$calendar . '2.ics'], array_keys($result->succeeded));
        same([], $result->failed);
        $http->done();
    },
];
