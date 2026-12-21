<?php

declare(strict_types=1);

/**
 * 发版前检查 git archive 源码包不含开发文件。
 *
 * git archive 打包的是 HEAD 里的树，并使用该提交中的 .gitattributes。
 * 在尚未提交这些文件的工作区上运行会失败，这是预期行为。
 *
 * 用法（仓库根目录）：
 *   composer check-dist
 *   php tests/scripts/check_dist_archive.php
 */

$root = dirname(__DIR__, 2);
$mustBeTracked = array(
    'composer.json',
    'composer.lock',
    'phpcs.xml.dist',
    'phpstan.neon.dist',
    'phpstan-baseline.neon',
    'phpstan/stubs/Kernel.php',
    'tests',
    'docs',
);
$mustBeAbsent = array(
    'composer.json',
    'composer.lock',
    'phpunit.xml.dist',
    'phpcs.xml.dist',
    'phpstan.neon.dist',
    'phpstan.neon',
    'phpstan-baseline.neon',
    'phpstan/',
    'vendor/',
    'tests/',
    'docs/',
);
$mustBePresent = array(
    'index.php',
    'admin.php',
    'api.php',
    'core/basic/Kernel.php',
    'core/start.php',
);

$failed = 0;

function dist_fail(string $message): void
{
    global $failed;
    echo "FAIL: $message\n";
    $failed++;
}

function dist_run(string $cmd, string $cwd): array
{
    $descriptors = array(
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $pipes = array();
    $proc = proc_open($cmd, $descriptors, $pipes, $cwd);
    if ($proc === false || (! is_resource($proc) && ! is_object($proc))) {
        return array('code' => 1, 'stdout' => '', 'stderr' => 'proc_open failed');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return array(
        'code' => (int) $code,
        'stdout' => $stdout === false ? '' : $stdout,
        'stderr' => $stderr === false ? '' : $stderr,
    );
}

$tracked = dist_run('git ls-tree -r -z --name-only HEAD', $root);
if ($tracked['code'] !== 0) {
    fwrite(STDERR, $tracked['stderr']);
    dist_fail('git ls-tree HEAD failed');
    exit(1);
}
$trackedPaths = array();
foreach (explode("\0", rtrim($tracked['stdout'], "\0")) as $path) {
    if ($path !== '') {
        $trackedPaths[$path] = true;
    }
}
foreach ($mustBeTracked as $path) {
    $found = isset($trackedPaths[$path]);
    if (! $found) {
        foreach ($trackedPaths as $trackedPath => $_) {
            if ($trackedPath === $path || strpos($trackedPath, rtrim($path, '/') . '/') === 0) {
                $found = true;
                break;
            }
        }
    }
    if (! $found) {
        dist_fail($path . ' is not in HEAD; commit the dev files before checking the archive');
    }
}
foreach ($trackedPaths as $path => $_) {
    if ($path === 'vendor' || strpos($path, 'vendor/') === 0) {
        dist_fail('vendor/ is tracked: ' . $path);
    }
}

$tar = $root . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'tmp_dist.tar';
if (is_file($tar)) {
    unlink($tar);
}
$archive = dist_run('git archive --format=tar --prefix=pbootcms/ -o ' . escapeshellarg($tar) . ' HEAD', $root);
if ($archive['code'] !== 0 || ! is_file($tar)) {
    fwrite(STDERR, $archive['stderr']);
    dist_fail('git archive failed');
    exit(1);
}
$listing = dist_run('tar -tf ' . escapeshellarg($tar), $root);
unlink($tar);
if ($listing['code'] !== 0) {
    fwrite(STDERR, $listing['stderr']);
    dist_fail('tar -tf failed');
    exit(1);
}

$members = array();
foreach (preg_split("/\r\n|\n|\r/", $listing['stdout']) as $line) {
    $line = str_replace('\\', '/', trim($line));
    if ($line === '' || strpos($line, 'pbootcms/') !== 0) {
        if ($line !== '') {
            dist_fail('archive entry is outside prefix pbootcms/: ' . $line);
        }
        continue;
    }
    $rel = substr($line, strlen('pbootcms/'));
    if ($rel !== '') {
        $members[$rel] = true;
    }
}

foreach ($mustBeAbsent as $forbidden) {
    $dir = substr($forbidden, -1) === '/';
    $prefix = $dir ? $forbidden : $forbidden;
    foreach ($members as $rel => $_) {
        $hit = $dir ? (strpos($rel, $prefix) === 0) : ($rel === $prefix);
        if ($hit) {
            dist_fail('archive contains ' . $rel);
            break;
        }
    }
}
foreach ($mustBePresent as $required) {
    if (! isset($members[$required])) {
        dist_fail('archive is missing ' . $required);
    }
}

if ($failed > 0) {
    echo "Archive check failed ($failed)\n";
    exit(1);
}

echo "OK: git archive has runtime files and no dev files\n";
exit(0);
