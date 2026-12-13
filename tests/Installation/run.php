<?php

use Composer\InstalledVersions;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require $root . '/tools/build-release.php';
require $root . '/tools/build-repository.php';

$temporary = temporaryDirectory('aiphra-install-');
$packages = ['core' => 'aiphra/core', 'caldav' => 'aiphra/caldav', 'google' => 'aiphra/google', 'sync' => 'aiphra/sync', 'yandex' => 'aiphra/yandex'];
$workspace = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$developmentVersions = $workspace['repositories'][0]['options']['versions'];
$license = file_get_contents($root . '/LICENSE');
if (!$license) { throw new RuntimeException('Missing workspace license.'); }
$calendarDependencies = ['sabre/uri', 'sabre/vobject', 'sabre/xml'];
$externalVersions = [];
foreach ($calendarDependencies as $name) {
    $externalVersions[$name] = InstalledVersions::getPrettyVersion($name);
}
$externalRepository = [
    'type' => 'path',
    'url' => $root . '/vendor/sabre/*',
    'options' => ['symlink' => false, 'versions' => $externalVersions],
];
$stableVersion = str_replace('.x-dev', '.0', $developmentVersions['aiphra/core']);
try {
    buildRelease($stableVersion, $temporary . '/archives');
    buildRelease($stableVersion, $temporary . '/releases/v' . $stableVersion);
    $nextVersion = substr($stableVersion, 0, strrpos($stableVersion, '.') + 1) . '1';
    buildRelease($nextVersion, $temporary . '/releases/v' . $nextVersion);
    buildRepository($temporary . '/releases', $temporary . '/repository', 'file://' . $temporary . '/repository');
    foreach (['path', 'artifact', 'composer'] as $mode) {
        foreach ($packages as $suite => $name) {
            $directory = $temporary . '/' . $mode . '-' . $suite;
            mkdir($directory);
            $repository = match ($mode) {
                'path' => ['type' => 'path', 'url' => $root . '/packages/*', 'options' => ['symlink' => false, 'versions' => $developmentVersions]],
                'artifact' => ['type' => 'artifact', 'url' => $temporary . '/archives'],
                'composer' => ['type' => 'composer', 'url' => 'file://' . $temporary . '/repository'],
            };
            $manifest = [
                'name' => 'aiphra/installation-test',
                'type' => 'project',
                'version' => '1.0.0',
                'require' => [$name => $mode === 'path' ? $developmentVersions[$name] : ($mode === 'composer' ? '~' . $stableVersion : $stableVersion)],
                'minimum-stability' => $mode === 'path' ? 'dev' : 'stable',
                'repositories' => [$repository, $externalRepository, ['packagist.org' => false]],
                'config' => ['allow-plugins' => false, 'cache-dir' => $temporary . '/cache'],
            ];
            file_put_contents($directory . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            echo "\nInstalling $name from $mode into a clean project\n";
            runCommand(['composer', 'install', '--no-dev', '--no-interaction', '--no-progress', '--no-scripts'], $directory);
            $environment = array_merge(getenv(), ['AIPHRA_AUTOLOAD' => $directory . '/vendor/autoload.php']);
            /**
             * Запустить тесты пакета с автозагрузчиком чистой установки.
             */
            runCommand([PHP_BINARY, $root . '/tests/run.php', $suite], $root, $environment);
            $expected = match ($suite) {
                'core' => ['aiphra/core'],
                'sync' => ['aiphra/core', 'aiphra/sync'],
                'caldav' => ['aiphra/core', 'aiphra/caldav', ...$calendarDependencies],
                default => ['aiphra/core', 'aiphra/caldav', $name, ...$calendarDependencies],
            };
            $installed = json_decode(file_get_contents($directory . '/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
            $metadata = array_column($installed['packages'], null, 'name');
            if (($metadata[$name]['license'] ?? []) !== [$workspace['license']]
                || file_get_contents($directory . '/vendor/' . $name . '/LICENSE') !== $license) {
                throw new RuntimeException('Incorrect license for ' . $name . ' installed from ' . $mode);
            }
            $actual = array_keys($metadata);
            sort($actual);
            sort($expected);
            if ($expected !== $actual) { throw new RuntimeException('Unwanted or missing dependencies for ' . $name); }
            if ($mode === 'composer') {
                foreach ($installed['packages'] as $package) {
                    if (str_starts_with($package['name'], 'aiphra/') && $package['version'] !== $nextVersion) { throw new RuntimeException('Composer did not select the newest release.'); }
                }
                runCommand(['composer', 'require', $name . ':' . $stableVersion, '--with-all-dependencies', '--no-interaction', '--no-progress', '--no-scripts', '--no-audit'], $directory);
                $lock = json_decode(file_get_contents($directory . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
                foreach ($lock['packages'] as $package) {
                    if ($package['name'] === $name && $package['version'] !== $stableVersion) { throw new RuntimeException('An earlier release disappeared from the catalog.'); }
                }
            }
            if ($suite === 'core' || $suite === 'sync') {
                /**
                 * Проверить ядро без расширений из php.ini.
                 */
                runCommand([PHP_BINARY, '-n', $root . '/tests/run.php', $suite], $root, $environment);
                runCommand([PHP_BINARY, '-r', 'require getenv("AIPHRA_AUTOLOAD"); if (class_exists("AiphraCore\\CalDav\\Client") || class_exists("AiphraCore\\Providers\\GoogleCalendar\\Provider")) { exit(1); }'], $root, $environment);
            } elseif ($suite === 'caldav') {
                runCommand([PHP_BINARY, '-r', 'require getenv("AIPHRA_AUTOLOAD"); if (class_exists("AiphraCore\\Providers\\GoogleCalendar\\Provider")) { exit(1); }'], $root, $environment);
            }
        }
    }
    echo "\nAll fifteen isolated installations passed, including version selection and core/sync tests under php -n.\n";
} finally {
    removeTemporaryDirectory($temporary);
}
