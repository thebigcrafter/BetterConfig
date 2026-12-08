<?php

declare(strict_types=1);

$projectRoot = realpath(__DIR__ . "/..");
$libraryDirectory = realpath(__DIR__ . "/../src/KygekTeam/BetterConfig/libs");

if ($projectRoot === false || $libraryDirectory === false || !is_dir($libraryDirectory)) {
    fwrite(STDERR, "Composer libraries were not found. Run Composer install first.\n");
    exit(1);
}

$libraryPrefix = $projectRoot . DIRECTORY_SEPARATOR . "src" . DIRECTORY_SEPARATOR . "KygekTeam" . DIRECTORY_SEPARATOR . "BetterConfig" . DIRECTORY_SEPARATOR . "libs" . DIRECTORY_SEPARATOR;
if (!str_starts_with($libraryDirectory . DIRECTORY_SEPARATOR, $libraryPrefix)) {
    fwrite(STDERR, "Refusing to modify files outside the BetterConfig library directory.\n");
    exit(1);
}

$dryRun = in_array("--dry-run", $argv, true);
$minifiedFiles = 0;
$bytesSaved = 0;
$prunedFiles = 0;
$unusedFileNames = [
    ".gitignore",
    ".travis.yml",
    "CHANGELOG.md",
    "README.md",
    "appveyor.yml",
    "composer.json",
    "composer.lock",
    "phpunit.xml.dist",
];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($libraryDirectory, FilesystemIterator::SKIP_DOTS)) as $file) {
    if (!$file->isFile()) {
        continue;
    }

    $path = $file->getPathname();
    if (in_array($file->getFilename(), $unusedFileNames, true)) {
        if (!$dryRun && !unlink($path)) {
            fwrite(STDERR, "Unable to remove $path\n");
            exit(1);
        }
        $prunedFiles++;
        continue;
    }

    if ($file->getExtension() !== "php") {
        continue;
    }

    $original = file_get_contents($path);
    if ($original === false) {
        fwrite(STDERR, "Unable to read $path\n");
        exit(1);
    }

    $process = proc_open(
        [PHP_BINARY, "-w", $path],
        [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]],
        $pipes,
    );
    if (!is_resource($process)) {
        fwrite(STDERR, "Unable to start the PHP minifier for $path\n");
        exit(1);
    }

    fclose($pipes[0]);
    $minified = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0 || $minified === false || $minified === "") {
        fwrite(STDERR, "Unable to minify $path: " . trim($error) . "\n");
        exit(1);
    }

    $minified = rtrim($minified);
    if ($minified === $original || strlen($minified) > strlen($original)) {
        continue;
    }

    $saved = max(0, strlen($original) - strlen($minified));
    if (!$dryRun && file_put_contents($path, $minified, LOCK_EX) === false) {
        fwrite(STDERR, "Unable to write $path\n");
        exit(1);
    }

    $minifiedFiles++;
    $bytesSaved += $saved;
}

foreach ([
    $libraryDirectory . "/bin",
    $libraryDirectory . "/consolidation/comments/tests",
    $libraryDirectory . "/symfony/yaml/Resources/bin",
] as $directory) {
    if (!is_dir($directory)) {
        continue;
    }

    $resolvedDirectory = realpath($directory);
    if ($resolvedDirectory === false || !str_starts_with($resolvedDirectory . DIRECTORY_SEPARATOR, $libraryPrefix)) {
        fwrite(STDERR, "Refusing to remove files outside the BetterConfig library directory.\n");
        exit(1);
    }

    if ($dryRun) {
        continue;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($resolvedDirectory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($resolvedDirectory);
}

$mode = $dryRun ? "Would minify" : "Minified";
$modeVerb = $dryRun ? "Would prune" : "Pruned";
printf("%s %d PHP files, saving %d bytes. %s %d package files.\n", $mode, $minifiedFiles, $bytesSaved, $modeVerb, $prunedFiles);
