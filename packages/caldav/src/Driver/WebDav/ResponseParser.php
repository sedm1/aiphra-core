<?php

namespace AiphraCore\CalDav\WebDav;

use AiphraCore\Exceptions\{AiphraCoreException, ProviderResponseException};
use AiphraCore\Http\{Errors, Response};
use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;

/**
 * Свойства и статусы ресурсов из ответа WebDAV.
 *
 * @internal
 */
final class ResponseParser {
    /**
     * Проверить наличие указанного условия в XML-ответе об ошибке.
     */
    public static function hasError(string $xml, string $namespace, string ...$conditions): bool {
        $document = self::loadXml($xml);
        if ($document === null) {
            return false;
        }
        foreach ($conditions as $condition) {
            if ($document->getElementsByTagNameNS($namespace, $condition)->length > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Разобрать 207 Multi-Status и ошибки отдельных ресурсов.
     *
     * @return list<Resource>
     */
    public static function parse(Response $response, bool $allowResourceErrors = false): array {
        Errors::check($response);
        if ($response->status !== 207) {
            throw new ProviderResponseException('Expected CalDAV 207 Multi-Status.');
        }
        $xpath = new DOMXPath(self::document($response->body));
        $xpath->registerNamespace('d', 'DAV:');

        /**
         * @var DOMNodeList<DOMElement> $entries
         */
        $entries = $xpath->query('/d:multistatus/d:response');
        $resources = [];
        foreach ($entries as $entry) {
            $url = trim($xpath->evaluate('string(d:href)', $entry));
            if ($url === '') {
                throw new ProviderResponseException('CalDAV response omitted href.');
            }
            try {
                $resources[] = new Resource($url, self::properties($xpath, $entry));
            } catch (AiphraCoreException $error) {
                if (!$allowResourceErrors) {
                    throw $error;
                }
                $resources[] = new Resource($url, [], $error);
            }
        }

        return $resources;
    }

    /**
     * Проверить статусы и собрать доступные свойства. Пропустить 404 у propstat.
     *
     * @return array<string, array<string, DOMElement>>
     */
    private static function properties(DOMXPath $xpath, DOMElement $entry): array {
        $status = $xpath->evaluate('string(d:status)', $entry);
        if ($status !== '') {
            Errors::check(new Response(self::status($status)));
        }
        $properties = [];
        foreach ($xpath->query('d:propstat', $entry) as $group) {
            $code = self::status($xpath->evaluate('string(d:status)', $group));
            if ($code === 404) {
                continue;
            }
            // Отдельный запрет на просмотр прав не делает недоступными метаданные календаря.
            if ($code === 403 && $xpath->evaluate('count(d:prop/*) = 1 and d:prop/d:current-user-privilege-set', $group)) {
                continue;
            }
            Errors::check(new Response($code));
            /**
             * @var DOMNodeList<DOMElement> $elements
             */
            $elements = $xpath->query('d:prop/*', $group);
            foreach ($elements as $property) {
                $properties[$property->namespaceURI ?? ''][$property->localName] = $property;
            }
        }

        return $properties;
    }

    /**
     * Разобрать XML и проверить корень DAV:multistatus.
     */
    private static function document(string $xml): DOMDocument {
        $document = self::loadXml($xml);
        $root = $document?->documentElement;
        if ($document === null || $root?->localName !== 'multistatus' || $root->namespaceURI !== 'DAV:') {
            throw new ProviderResponseException('Invalid CalDAV multistatus XML.');
        }

        return $document;
    }

    /**
     * Разобрать XML без DTD и сетевых обращений.
     */
    private static function loadXml(string $xml): ?DOMDocument {
        if ($xml === '') {
            return null;
        }
        $document = new DOMDocument();
        $valid = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $valid && $document->doctype === null ? $document : null;
    }

    /**
     * Извлечь числовой статус из HTTP-строки внутри XML.
     */
    private static function status(string $line): int {
        if (!preg_match('/^HTTP\/\S+ ([1-9][0-9]{2})(?:\s|$)/', $line, $matches)) {
            throw new ProviderResponseException('Invalid CalDAV resource status.');
        }

        return intval($matches[1]);
    }
}
