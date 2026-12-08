# BetterConfig

A YAML configuration virion for PocketMine-MP 5.

> [!IMPORTANT]
> Since version `1.1.0`, thebigcrafter's BetterConfig virion is tailored mainly to work with the [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) server software. Support on other post-PMMP forks is not guaranteed or endorsed by thebigcrafter. If you would like to expand support into other post-PMMP forks, consider forking the [*`PM5-PMMP`*](https://github.com/thebigcrafter/BetterConfig/tree/pm5-pmmp) branch (which will bring you back to the original PMMP 5 version) into a new repository.

## Features

- Read, update, and remove configuration values
- Access nested values with a configurable separator
- Preserve YAML comments when saving
- Read and write files asynchronously

## Requirements

- PHP 8.2
- PocketMine-MP 5.0.0 to 5.44.3

## Usage

```php
use KygekTeam\BetterConfig\Config;

$config = new Config($this->getDataFolder() . "config.yml", [
    "motd" => "Welcome",
    "limits" => ["players" => 20],
]);

$motd = $config->get("motd");
$config->setNested("limits.players", 32);
$config->save();
```

## Composer

Add BetterConfig as a VCS repository in the consuming project's `composer.json`:

```json
{
  "repositories": [
    {"type": "vcs", "url": "https://github.com/thebigcrafter/BetterConfig"}
  ],
  "require": {
    "kygekteam/betterconfig": "^1.1"
  }
}
```

See the [API guide](docs/API.md) for synchronous and asynchronous methods, or
run the [test plugin](examples/BetterConfigTest/README.md) on a PocketMine server.
See [Composer consumer example](examples/ComposerConsumer/README.md) for a local test.

## Development

```sh
php tests/run.php
php tools/vendor/bin/phpstan analyse --configuration=phpstan.neon
```

BetterConfig is licensed under [GPL-3.0-or-later](LICENSE).
