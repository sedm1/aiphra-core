<?php

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

return (new Config())
    ->setFinder(Finder::create()->in([
        __DIR__ . '/packages/core/src',
        __DIR__ . '/packages/core/tests',
        __DIR__ . '/packages/caldav/src',
        __DIR__ . '/packages/caldav/tests',
        __DIR__ . '/packages/google/src',
        __DIR__ . '/packages/google/tests',
        __DIR__ . '/packages/yandex/src',
        __DIR__ . '/packages/yandex/tests',
        __DIR__ . '/tests',
    ]))
    ->setRules([
        'blank_line_before_statement' => ['statements' => ['return']],
    ]);
