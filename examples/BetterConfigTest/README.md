# BetterConfig test plugin

This Axolotl-PM plugin checks synchronous and asynchronous BetterConfig
reads and writes when the server enables it. It also checks nested values and
keeps the sample YAML comment in place.

## Run it from source

1. Install [DEVirion](https://github.com/poggit/devirion) on a PHP 8.4
   Axolotl-PM server.
2. Copy this `BetterConfigTest` directory to the server's `plugins` directory.
3. Copy the BetterConfig repository root, which contains `virion.yml`, to the
   server's `virions/BetterConfig` directory.
4. Start the server and check its console for the smoke test result.

The plugin declares API 5.0.0 and is checked against Axolotl-PM release 5.52.0.
