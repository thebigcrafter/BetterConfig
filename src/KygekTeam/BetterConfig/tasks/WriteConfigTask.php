<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

/** Writes configuration data through a temporary file and atomic rename. */
final class WriteConfigTask extends AbstractConfigTask {

    /** @param string $path Destination file path
     * @param string $contents Complete serialized YAML contents
     */
    public function __construct(
        private string $path,
        private string $contents,
    ) {}

    /** Stores whether the complete write and rename succeeded. */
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
