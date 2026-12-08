<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

/** Reads a configuration file without blocking the server thread. */
final class ReadConfigTask extends AbstractConfigTask {

    /** @param string $path File path to read */
    public function __construct(private string $path) {}

    /** Stores the file contents, or false when the read fails. */
    public function onRun() : void {
        $this->setResult(@file_get_contents($this->path));
    }

}
