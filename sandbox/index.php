<?php

use AiphraCore\CalDav\Field\EventField;
use AiphraCore\Enums\Operator;
use AiphraCore\Filters\Filter;
use AiphraCore\Providers\GoogleCalendar\{OAuthCredentials, Provider as Google};
use AiphraCore\Providers\YandexCalendar\Provider as Yandex;
use AiphraCore\Queries\DateRange;

require dirname(__DIR__) . '/vendor/autoload.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$source = $argv[1] ?? 'google';
if (!in_array($source, ['google', 'yandex'], true)) {
    fwrite(STDERR, "Usage: php sandbox/index.php [google|yandex]\n");
    exit(1);
}
if (!is_file(__DIR__ . '/.env')) {
    fwrite(STDERR, "Copy sandbox/.env.example to sandbox/.env and set credentials.\n");
    exit(1);
}
$config = @parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW);
if ($config === false) {
    fwrite(STDERR, "Unable to parse sandbox/.env.\n");
    exit(1);
}
$required = $source === 'google' ? ['GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'GOOGLE_REFRESH_TOKEN', 'GOOGLE_CALENDAR_ID']
    : ['YANDEX_LOGIN', 'YANDEX_APP_PASSWORD'];
foreach ($required as $key) {
    if (!is_string($config[$key] ?? null) || $config[$key] === '') {
        fwrite(STDERR, "Set {$key} in sandbox/.env.\n");
        exit(1);
    }
}

$client = $source === 'google'
    ? new Google(new OAuthCredentials($config['GOOGLE_CLIENT_ID'], $config['GOOGLE_CLIENT_SECRET'], $config['GOOGLE_REFRESH_TOKEN']), $config['GOOGLE_CALENDAR_ID'])
    : new Yandex($config['YANDEX_LOGIN'], $config['YANDEX_APP_PASSWORD']);

$from = new DateTimeImmutable('today', new DateTimeZone('UTC'));
$period = new Filter(EventField::CustomDate, Operator::Between, [new DateRange($from, $from->modify('+7 days'))]);
foreach ($client->calendars()->get() as $calendar) {
    echo $calendar->name . "\n";
    $query = $client->calendar($calendar->id)->events();
    foreach ($query->setFilters($period)->limit(10)->get() as $event) {
        echo '  ' . $event->start->format(DateTimeInterface::ATOM) . '  ' . $event->title . "\n";
    }
}
