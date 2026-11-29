<?php

use AiphraCore\CalDav\WebDav\UrlResolver;

return [
    'Ссылка без пути сохраняет путь исходного URL' => static function (): void {
        $resolver = new UrlResolver('https://dav.test/dav/principal?old=1');
        same('https://dav.test/dav/principal?new=2', $resolver->resolve('?new=2'));
        same('https://dav.test/dav/principal?old=1', $resolver->resolve(''));
    },
    'Переходы между папками сохраняют слеши пути' => static function (): void {
        $resolver = new UrlResolver('https://dav.test/');
        same('https://dav.test/a//', $resolver->resolve('/a//b/..'));
        same('https://dav.test/a/b/', $resolver->resolve('/a/b/.'));
    },
];
