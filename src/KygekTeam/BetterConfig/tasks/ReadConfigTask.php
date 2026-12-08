<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

final class ReadConfigTask extends AbstractConfigTask {

    public function __construct(private string $path) {}

    public function onRun() : void {
        $this->setResult(@file_get_contents($this->path));
    }

}
