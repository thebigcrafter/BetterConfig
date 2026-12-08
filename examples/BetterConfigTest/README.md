# BetterConfig test plugin

This Axolotl-PM plugin checks synchronous and asynchronous BetterConfig
reads and writes when the server enables it. It also checks nested values and
keeps the sample YAML comment in place.

## Run it from source

1. Run `composer install` in this directory.
2. Copy this `BetterConfigTest` directory, including its generated `vendor`
   directory, to the server's `plugins` directory.
3. Start the server and check its console for the smoke test result.

The plugin installs BetterConfig 2.x through Composer. It requires PHP 8.4 and
Axolotl-PM API 5.0.0 through release 5.52.0.
