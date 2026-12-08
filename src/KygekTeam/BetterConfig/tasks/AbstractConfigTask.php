<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

use pocketmine\scheduler\AsyncTask;

/** Base class for BetterConfig file I/O tasks and their main-thread callbacks. */
abstract class AbstractConfigTask extends AsyncTask {

    /** @param callable(mixed): void $handler */
    public function setCompletionHandler(callable $handler) : void {
        $this->storeLocal("completionHandler", $handler);
    }

    /** Runs the stored completion handler on the server thread. */
    public function onCompletion() : void {
        $handler = $this->fetchLocal("completionHandler");
        if (is_callable($handler)) {
            $handler($this->getResult());
        }
    }

}
