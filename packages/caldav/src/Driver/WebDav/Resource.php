<?php

namespace AiphraCore\CalDav\WebDav;

use AiphraCore\Exceptions\AiphraCoreException;
use DOMElement;

/**
 * URL, свойства и ошибка ресурса WebDAV.
 * @internal
 */
final readonly class Resource {
    /**
     * Сохранить результат чтения ресурса.
     *
     * @param array<string, array<string, DOMElement>> $properties Свойства по пространству имён и имени.
     */
    public function __construct(public string $url, private array $properties, public ?AiphraCoreException $error = null) {}

    /**
     * Вернуть текст свойства или пустую строку.
     */
    public function text(string $namespace, string $property): string {
        return $this->properties[$namespace][$property]->textContent ?? '';
    }

    /**
     * Отличить отсутствующее свойство от переданного пустого значения.
     */
    public function hasProperty(string $namespace, string $property): bool {
        return isset($this->properties[$namespace][$property]);
    }

    /**
     * Извлечь ссылки DAV:href из свойства. Адрес может быть относительным.
     *
     * @return list<string>
     */
    public function links(string $namespace, string $property): array {
        $element = $this->properties[$namespace][$property] ?? null;
        if ($element === null) {
            return [];
        }
        $links = [];
        foreach ($element->getElementsByTagNameNS('DAV:', 'href') as $link) {
            $url = trim($link->textContent);
            if ($url !== '') {
                $links[] = $url;
            }
        }

        return $links;
    }

    /**
     * Найти вложенный элемент по имени и пространству имён.
     */
    public function hasChildElement(string $namespace, string $property, string $childNamespace, string $childName): bool {
        $element = $this->properties[$namespace][$property] ?? null;

        return $element !== null && $element->getElementsByTagNameNS($childNamespace, $childName)->length > 0;
    }
}
