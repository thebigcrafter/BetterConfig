<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

final class WriteConfigTask extends AbstractConfigTask {

    public function __construct(
        private string $path,
        private string $contents,
    ) {}

    public function onRun() : void {
        $temporaryPath = null;
        try {
            $temporaryPath = $this->path . ".tmp." . bin2hex(random_bytes(8));
            $writtenBytes = @file_put_contents($temporaryPath, $this->contents, LOCK_EX);
            if ($writtenBytes !== strlen($this->contents) || !@rename($temporaryPath, $this->path)) {
                @unlink($temporaryPath);
                $this->setResult(false);
                return;
            }

            $this->setResult(true);
        } catch (\Throwable) {
            if ($temporaryPath !== null) {
                @unlink($temporaryPath);
            }
            $this->setResult(false);
        }
    }

}
