<?php

declare(strict_types=1);

use KygekTeam\BetterConfig\Config;

require_once __DIR__ . "/vendor/autoload.php";

$path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "betterconfig-composer-smoke.yml";
$config = new Config($path, ["composer" => ["loaded" => true]]);

if ($config->getNested("composer.loaded") !== true || !$config->set("verified", true) || !$config->save()) {
    throw new RuntimeException("BetterConfig did not work after Composer installation.");
}

if (is_file($path)) {
    unlink($path);
}

echo "Composer consumer smoke test passed.\n";
