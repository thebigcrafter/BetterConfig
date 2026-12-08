# BetterConfig API

`KygekTeam\BetterConfig\Config` reads and writes YAML files for Axolotl-PM.
It keeps values in memory and writes them when requested.

## Create a config

```php
use KygekTeam\BetterConfig\Config;

$config = new Config($this->getDataFolder() . "settings.yml", [
    "motd" => "A PocketMine server",
    "limits" => ["players" => 20],
]);
```

An existing file is loaded and kept. If the path does not exist, BetterConfig
creates the file from the initial values. The nested-key separator defaults to
`.`. The final constructor option controls automatic reloads and writes.

## Read values

```php
$motd = $config->get("motd", "Default message");
$limit = $config->getNested("limits.players", 20);
$values = $config->getContents(["motd", "limits"]);
$everything = $config->getAll();

$hasMotd = $config->exists("motd");
$hasLimit = $config->existsNested("limits.players");
$existence = $config->existsContents(["motd", "missing"]);
$empty = $config->isEmpty();
```

Read methods accept an optional `$cached` flag. `true` reads the in-memory
values. `false` reloads the file first. When omitted, the `alwaysUpdated`
setting controls the behavior. A stored `null` is different from a missing key.

## Change values

```php
$config->set("motd", "Welcome");
$config->setNested("limits.players", 32);
$config->setContents(["limits" => ["slots" => 4]]);
$config->remove("old-setting");
$config->removeNested("limits.slots");
$config->removeContents(["unused-a", "unused-b"]);
$config->removeAll();

$config->save();
```

`setContents()` merges the provided values recursively. `setAll()` replaces all
values. `set()`, `setNested()`, `setContents()`, `setAll()`, and the remove
methods accept an optional `$update` flag. `true` writes the change immediately;
`false` leaves it in memory. When omitted, `alwaysUpdated` is used. These methods
return whether the requested write or change succeeded. `hasChanged()` reports
whether values need saving.

`getPath()` and `setPath()` read or change the file path. `getNestedSeparator()`
and `setNestedSeparator()` read or change the separator. The separator must not
be empty. `isAlwaysUpdated()` and `setAlwaysUpdated()` read or change the
automatic update setting.

## Reload and write

`save()` writes the current values and preserves YAML comments collected from
the loaded file. `reload()` loads and parses the file. `update()` saves, then
reloads. These methods return `false` if file access or YAML parsing fails.

## Async file I/O

```php
$scheduled = $config->saveAsync(static function (bool $success): void {
    if (!$success) {
        // Report the failed write.
    }
});

$scheduled = $config->reloadAsync(static function (bool $success): void {
    // The callback runs on the PocketMine server thread.
});
```

An async method returns `true` when it schedules its task. The callback receives
the I/O result on the server thread. Only one async operation may run on a config
at a time. Reload is rejected while there are unsaved changes. A write uses a
snapshot, so later in-memory changes remain marked as unsaved.

## Axolotl-PM compatibility

BetterConfig targets PHP 8.4 and Axolotl-PM API 5.0.0 through release 5.52.0.
Its async operations use PocketMine's `AsyncTask` API.
