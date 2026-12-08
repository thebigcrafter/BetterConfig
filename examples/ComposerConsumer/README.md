# Composer consumer example

This fixture installs the BetterConfig package from GitHub. It checks that the
Composer autoloader loads BetterConfig and its YAML dependencies in a consumer
project.

From this directory, run:

```sh
composer install
php smoke.php
```

The fixture follows the `pm5-pmmp` branch. To test unpushed local changes, use
a Composer path repository from a temporary consumer directory outside the
BetterConfig checkout.
