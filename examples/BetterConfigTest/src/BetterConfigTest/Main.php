<?php

declare(strict_types=1);

namespace BetterConfigTest;

use KygekTeam\BetterConfig\Config;
use pocketmine\plugin\PluginBase;

require_once dirname(__DIR__, 2) . "/vendor/autoload.php";

final class Main extends PluginBase {

    private Config $config;

    protected function onEnable() : void {
        $this->saveDefaultConfig();
        $this->config = new Config($this->getDataFolder() . "config.yml");

        try {
            $this->assertSame("BetterConfig is ready", $this->config->get("message"), "sync read");
            $this->assertSame(20, $this->config->getNested("limits.players"), "nested read");

            $this->config->setNested("smoke.last-run", time());
            $this->assertSame(true, $this->config->save(), "sync save");
            $this->assertSame(false, $this->config->hasChanged(), "saved state");
            $savedYaml = file_get_contents($this->getDataFolder() . "config.yml");
            $this->assertSame(true, is_string($savedYaml) && str_contains($savedYaml, "# This comment should remain"), "comment preservation");
        } catch (\Throwable $error) {
            $this->fail($error->getMessage());
            return;
        }

        if (!$this->config->saveAsync(function (bool $saved) : void {
            if (!$saved) {
                $this->fail("Async save failed.");
                return;
            }

            if (!$this->config->reloadAsync(function (bool $reloaded) : void {
                if (!$reloaded) {
                    $this->fail("Async reload failed.");
                    return;
                }
                $this->getLogger()->info("BetterConfig sync and async smoke tests passed.");
            })) {
                $this->fail("Async reload task was not scheduled.");
            }
        })) {
            $this->fail("Async save task was not scheduled.");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $test) : void {
        if ($expected !== $actual) {
            throw new \RuntimeException("BetterConfig $test failed.");
        }
    }

    private function fail(string $message) : void {
        $this->getLogger()->critical("BetterConfig test failed: " . $message);
        $this->getServer()->getPluginManager()->disablePlugin($this);
    }
}
