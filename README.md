# BetterConfig

A YAML configuration library for PocketMine-MP 5, installed through Composer.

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

Add the GitHub VCS repository and require the final PM5-PMMP release in your project's `composer.json`:

```json
{
  "repositories": [
    {"type": "vcs", "url": "https://github.com/thebigcrafter/BetterConfig"}
  ],
  "require": {
    "kygekteam/betterconfig": "^1.1.1"
  }
}
```

Version `1.1.1` is the final release for the original PocketMine-MP 5 code line. For ongoing development targeting Axolotl-PM, use the [`main` branch](https://github.com/thebigcrafter/BetterConfig/tree/main).

See the [API guide](docs/API.md) for synchronous and asynchronous methods, or
run the [test plugin](examples/BetterConfigTest/README.md) on a PocketMine server.
See [Composer consumer example](examples/ComposerConsumer/README.md) for a local test.

## Development

```sh
composer install
composer install --working-dir=tools
php tests/run.php
php tools/vendor/bin/phpstan analyse --configuration=phpstan.neon
```

BetterConfig is licensed under [GPL-3.0-or-later](LICENSE).
