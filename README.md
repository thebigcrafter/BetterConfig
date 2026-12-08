# BetterConfig

A YAML configuration library for Axolotl-PM, installed through Composer.

[![CI Check](https://github.com/thebigcrafter/BetterConfig/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/thebigcrafter/BetterConfig/actions/workflows/ci.yml) [![License](https://img.shields.io/github/license/thebigcrafter/BetterConfig?label=License)](LICENSE) [![Latest release](https://img.shields.io/github/v/release/thebigcrafter/BetterConfig?label=Latest%20release)](https://github.com/thebigcrafter/BetterConfig/releases/latest) [![Discord](https://img.shields.io/discord/1087729577004122112?label=Discord&color=5865F2&logo=discord)](https://discord.gg/PykBfE2TZ9)

> [!IMPORTANT]
> Since version `2.0.0`, thebigcrafter's BetterConfig package is tailored mainly to work with the [Axolotl-PM](https://github.com/axolotl-pm/PocketMine-MP) server software. Support on other post-PMMP forks is not guaranteed or endorsed by thebigcrafter. If you would like to expand support into other post-PMMP forks, consider forking the [*`PM5-PMMP`*](https://github.com/thebigcrafter/BetterConfig/tree/pm5-pmmp) branch (which will bring you back to the original PMMP 5 version) into a new repository.

## Features

- Read, update, and remove configuration values
- Access nested values with a configurable separator
- Preserve YAML comments when saving
- Read and write files asynchronously

## Requirements

- PHP 8.4
- Axolotl-PM API 5.0.0 through release 5.52.0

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

Add the GitHub VCS repository and require the stable `2.0` release in your project's `composer.json`:

```json
{
  "repositories": [
    {"type": "vcs", "url": "https://github.com/thebigcrafter/BetterConfig"}
  ],
  "require": {
    "kygekteam/betterconfig": "^2.0"
  }
}
```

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
