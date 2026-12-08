<?php

declare(strict_types=1);

use KygekTeam\BetterConfig\Config;
use pocketmine\Server;

require_once __DIR__ . "/stubs/PocketMine.php";
require_once __DIR__ . "/../src/KygekTeam/BetterConfig/Config.php";

$temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "betterconfig-tests-" . bin2hex(random_bytes(6));
if (!mkdir($temporaryDirectory) && !is_dir($temporaryDirectory)) {
    throw new RuntimeException("Unable to create the test directory.");
}

$passed = 0;
$failed = 0;

function test(string $name, callable $test): void {
    global $passed, $failed;

    try {
        $test();
        $passed++;
        echo "PASS $name\n";
    } catch (Throwable $error) {
        $failed++;
        fwrite(STDERR, "FAIL $name: {$error->getMessage()}\n");
    }
}

function expectSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message . " Expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ".");
    }
}

function expectTrue(bool $actual, string $message): void {
    expectSame(true, $actual, $message);
}

function expectFalse(bool $actual, string $message): void {
    expectSame(false, $actual, $message);
}

function configPath(string $name): string {
    global $temporaryDirectory;
    return $temporaryDirectory . DIRECTORY_SEPARATOR . $name . ".yml";
}

test("construction loads an existing YAML file without overwriting it", static function (): void {
    $path = configPath("existing");
    file_put_contents($path, "name: Existing\nnested:\n  value: 3\n");

    $config = new Config($path);

    expectSame("Existing", $config->get("name"), "The constructor must read the existing file.");
    expectSame(3, $config->getNested("nested.value"), "Nested existing values must remain available.");
});

test("get and exists distinguish a stored null from a missing key", static function (): void {
    $config = new Config(configPath("null-values"));
    $config->set("nullable", null);

    expectSame(null, $config->get("nullable", "fallback"), "A stored null must not use the default.");
    expectTrue($config->exists("nullable"), "A stored null key must exist.");
});

test("nested access distinguishes stored null values", static function (): void {
    $config = new Config(configPath("nested-null"));
    $config->setNested("section.nullable", null);

    expectSame(null, $config->getNested("section.nullable", "fallback"), "A nested null must not use the default.");
    expectTrue($config->existsNested("section.nullable"), "A nested null key must exist.");
});

test("nested key separators must not be empty", static function (): void {
    $config = new Config(configPath("empty-separator"));

    try {
        $config->getNested("section.value", null, "");
        throw new RuntimeException("An empty nested-key separator must be rejected.");
    } catch (InvalidArgumentException) {
    }

    try {
        $config->setNestedSeparator("");
        throw new RuntimeException("An empty configured separator must be rejected.");
    } catch (InvalidArgumentException) {
    }
});

test("remove deletes a key whose value is null", static function (): void {
    $config = new Config(configPath("remove-null"));
    $config->set("nullable", null);

    expectTrue($config->remove("nullable"), "A stored null key should be removable.");
    expectFalse($config->exists("nullable"), "The removed key should no longer exist.");
});

test("removeNested removes the requested child", static function (): void {
    $config = new Config(configPath("remove-nested"));
    $config->setAll(["section" => ["remove" => true, "keep" => true]]);

    expectTrue($config->removeNested("section.remove"), "The nested key should be removed.");
    expectSame(["keep" => true], $config->get("section"), "Other nested keys should remain.");
});

test("removeNested returns false when the requested child is missing", static function (): void {
    $config = new Config(configPath("missing-nested"));

    expectFalse($config->removeNested("missing.child"), "Missing nested keys should not report a change.");
    expectFalse($config->hasChanged(), "Missing nested keys should not mark the config as changed.");
});

test("reload treats an empty file as an empty configuration", static function (): void {
    $path = configPath("empty");
    $config = new Config($path);
    file_put_contents($path, "");

    expectTrue($config->reload(), "An empty YAML file is valid.");
    expectSame([], $config->getAll(), "An empty YAML file should load as an empty array.");
});

test("reload keeps cached values when the YAML file is invalid", static function (): void {
    $path = configPath("invalid");
    $config = new Config($path);
    $config->set("kept", true);
    file_put_contents($path, "value: [unterminated\n");

    expectFalse($config->reload(), "Invalid YAML should fail to reload.");
    expectSame(["kept" => true], $config->getAll(), "A failed reload should not erase the cached configuration.");
});

test("save reports filesystem failures", static function (): void {
    $config = new Config(configPath("missing-parent" . DIRECTORY_SEPARATOR . "file"));
    $config->set("value", true);

    set_error_handler(static fn (): bool => true);
    try {
        expectFalse($config->save(), "A failed write must return false.");
    } finally {
        restore_error_handler();
    }

    expectTrue($config->hasChanged(), "A failed write must leave the config marked as changed.");
});

test("setNested replaces a scalar intermediate value with an array", static function (): void {
    $config = new Config(configPath("scalar-parent"));
    $config->set("section", "scalar");

    expectTrue($config->setNested("section.child", true), "The nested value should be stored.");
    expectSame(["child" => true], $config->get("section"), "The scalar parent should be replaced with a mapping.");
});

test("saveAsync writes a snapshot and reports completion", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-save");
    $config = new Config($path);
    $config->setAll(["value" => "saved"]);
    $results = [];

    expectTrue($config->saveAsync(static function (bool $success) use (&$results) : void {
        $results[] = $success;
    }), "The async save should be scheduled.");
    expectFalse($config->saveAsync(), "A second async operation should be rejected while one is pending.");
    expectTrue($config->hasChanged(), "The config stays dirty until the write completes.");
    $server->getAsyncPool()->runNext();

    expectSame([true], $results, "The callback should report a successful write.");
    expectFalse($config->hasChanged(), "A successful write of the current snapshot clears the dirty flag.");
    expectSame(["value" => "saved"], (new Config($path))->getAll(), "The new YAML should be on disk.");
});

test("saveAsync leaves later changes dirty", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-save-changed");
    $config = new Config($path);
    $config->set("value", "snapshot");
    $config->saveAsync();
    $config->set("value", "newer");
    $server->getAsyncPool()->runNext();

    expectTrue($config->hasChanged(), "Changes made during a write must stay dirty.");
    expectSame(["value" => "snapshot"], (new Config($path))->getAll(), "The queued write should contain its original snapshot.");
});

test("reloadAsync reads new data on completion", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-reload");
    file_put_contents($path, "value: old\n");
    $config = new Config($path);
    file_put_contents($path, "value: new\n");
    $results = [];

    expectTrue($config->reloadAsync(static function (bool $success) use (&$results) : void {
        $results[] = $success;
    }), "The async reload should be scheduled.");
    expectSame("old", $config->get("value"), "Cached contents should remain until completion.");
    $server->getAsyncPool()->runNext();

    expectSame([true], $results, "The callback should report a successful reload.");
    expectSame("new", $config->get("value"), "The new file contents should be applied on completion.");
});

test("reloadAsync does not overwrite changes made while it is running", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-reload-changed");
    file_put_contents($path, "value: disk\n");
    $config = new Config($path);
    file_put_contents($path, "value: newer-disk\n");
    $results = [];

    $config->reloadAsync(static function (bool $success) use (&$results) : void {
        $results[] = $success;
    });
    $config->set("value", "memory");
    $server->getAsyncPool()->runNext();

    expectSame([false], $results, "A stale reload should report failure.");
    expectSame("memory", $config->get("value"), "A stale reload must not discard in-memory changes.");
});

test("async I/O failures report false and preserve cached data", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-missing");
    file_put_contents($path, "value: cached\n");
    $config = new Config($path);
    unlink($path);
    $results = [];

    expectTrue($config->reloadAsync(static function (bool $success) use (&$results) : void {
        $results[] = $success;
    }), "The file read should be scheduled even if it later fails.");
    $server->getAsyncPool()->runNext();

    expectSame([false], $results, "The callback should report a failed read.");
    expectSame("cached", $config->get("value"), "A failed read must preserve cached data.");
});

test("failed async writes leave the config dirty", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $config = new Config(configPath("async-missing-parent" . DIRECTORY_SEPARATOR . "file"));
    $config->set("value", true);
    $results = [];

    expectTrue($config->saveAsync(static function (bool $success) use (&$results) : void {
        $results[] = $success;
    }), "The write should be scheduled.");
    $server->getAsyncPool()->runNext();

    expectSame([false], $results, "The callback should report the failed write.");
    expectTrue($config->hasChanged(), "A failed async write must not clear the dirty flag.");
});

test("save preserves YAML comments around unchanged settings", static function (): void {
    $path = configPath("comments");
    file_put_contents($path, "# File header\nversion: 1\n# Name comment\nname: before # display name\n# Keep this note\nkeep: true\n# File footer\n");
    $config = new Config($path);
    $config->set("name", "after");

    expectTrue($config->save(), "The modified config should save.");
    $saved = file_get_contents($path);
    expectTrue(is_string($saved), "The saved YAML should be readable.");
    expectTrue(str_contains($saved, "# File header"), "The header comment should remain.");
    expectTrue(str_contains($saved, "# Name comment"), "The modified setting comment should remain.");
    expectTrue(str_contains($saved, "name: after # display name"), "An inline comment on the modified setting should remain.");
    expectTrue(str_contains($saved, "# Keep this note"), "The unchanged setting comment should remain.");
    expectTrue(str_contains($saved, "# File footer"), "The footer comment should remain.");
});

test("saveAsync preserves YAML comments", static function (): void {
    $server = new Server();
    Server::setInstance($server);
    $path = configPath("async-comments");
    file_put_contents($path, "# File header\nvalue: before\n");
    $config = new Config($path);
    $config->set("value", "after");

    expectTrue($config->saveAsync(), "The async save should be scheduled.");
    $server->getAsyncPool()->runNext();
    $saved = file_get_contents($path);
    expectTrue(is_string($saved) && str_contains($saved, "# File header"), "The async save should keep the header comment.");
});

test("save does not treat hash lines inside literal blocks as comments", static function (): void {
    $path = configPath("literal-block");
    file_put_contents($path, "message: |\n  # this is data\n  hello\n");
    $config = new Config($path);
    $original = $config->get("message");
    $config->set("other", true);

    expectTrue($config->save(), "The config should save.");
    expectSame($original, (new Config($path))->get("message"), "Literal block contents must be preserved exactly.");
});

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($temporaryDirectory, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST,
);
foreach ($iterator as $item) {
    if ($item->isDir() && !$item->isLink()) {
        rmdir($item->getPathname());
    } else {
        unlink($item->getPathname());
    }
}
rmdir($temporaryDirectory);

printf("%d passed, %d failed.\n", $passed, $failed);
if ($failed > 0) {
    exit(1);
}
