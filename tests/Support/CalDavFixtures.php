<?php

use AiphraCore\Http\Response;

/**
 * Экранировать текст XML.
 */
function xmlText(string $value): string {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Собрать WebDAV-ответ по одному ресурсу.
 */
function entry(string $href, string $properties, string $extra = ''): string {
    return '<d:response><d:href>' . xmlText($href) . '</d:href><d:propstat><d:prop>' . $properties
        . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat>' . $extra . '</d:response>';
}

/**
 * Обернуть записи в ответ 207 Multi-Status.
 */
function multi(string $entries): Response {
    return new Response(207, '<d:multistatus xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">' . $entries . '</d:multistatus>');
}

/**
 * Собрать iCalendar с одним событием.
 */
function eventIcs(string $title, string $start = '20260513T100000Z', string $end = '20260513T110000Z', string $extra = ''): string {
    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Aiphra test//EN\r\nBEGIN:VEVENT\r\nUID:test\r\n"
        . "DTSTAMP:20260512T100000Z\r\nDTSTART:$start\r\nDTEND:$end\r\nSUMMARY:$title\r\n"
        . $extra . "END:VEVENT\r\nEND:VCALENDAR\r\n";
}

/**
 * Включить iCalendar в запись отчёта CalDAV.
 */
function eventEntry(string $href, string $ics): string {
    return entry($href, '<c:calendar-data>' . xmlText($ics) . '</c:calendar-data>');
}
