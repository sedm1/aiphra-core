<?php

/**
 * Найти файлы тестов в порядке путей.
 *
 * @return list<string>
 */
function testFiles(string $directory): array {
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
            $files[] = $file->getPathname();
        }
    }
    sort($files);

    return $files;
}

$package = $argv[1] ?? 'all';
$packages = ['core', 'caldav', 'google', 'sync', 'yandex'];
if (!in_array($package, ['all', 'scenarios', ...$packages], true)) {
    fwrite(STDERR, "Usage: php tests/run.php [all|core|caldav|google|sync|yandex|scenarios]\n");
    exit(1);
}
$root = dirname(__DIR__);
require getenv('AIPHRA_AUTOLOAD') ?: $root . '/vendor/autoload.php';
require __DIR__ . '/bootstrap.php';

$total = 0;
$failed = 0;
$suites = in_array($package, ['all', 'scenarios'], true) ? [...$packages, 'integration'] : [$package];
foreach ($suites as $suite) {
    $files = $package === 'scenarios' || $suite === 'integration' ? [] : testFiles($root . '/packages/' . $suite . '/tests');
    $scenarios = __DIR__ . '/Scenarios/' . ucfirst($suite);
    if (is_dir($scenarios)) {
        array_push($files, ...testFiles($scenarios));
    }
    foreach ($files as $file) {
        $tests = (static fn (string $path): array => require $path)($file);
        $total += count($tests);
        foreach ($tests as $name => $test) {
            try {
                $test();
                echo "OK $suite: $name\n";
            } catch (Throwable $exception) {
                ++$failed;
                fwrite(STDERR, "FAIL $suite: $name\n$file\n$exception\n");
            }
        }
    }
}
echo "$total tests, $failed failures\n";
exit($failed > 0 ? 1 : 0);
