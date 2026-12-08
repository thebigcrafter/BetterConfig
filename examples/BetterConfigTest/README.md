# BetterConfig test plugin

This PocketMine-MP 5 plugin checks synchronous and asynchronous BetterConfig
reads and writes when the server enables it. It also checks nested values and
keeps the sample YAML comment in place.

## Run it from source

1. Run `composer install` in this directory.
2. Copy this `BetterConfigTest` directory, including its generated `vendor`
   directory, to the server's `plugins` directory.
3. Start the server and check its console for the smoke test result.

The plugin installs BetterConfig from the `pm5-pmmp` Composer branch. The
server must use PHP 8.2 and PocketMine-MP 5.0.0 through 5.44.3.
