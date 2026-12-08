<?php

declare(strict_types=1);

namespace KygekTeam\BetterConfig\tasks;

use pocketmine\scheduler\AsyncTask;

abstract class AbstractConfigTask extends AsyncTask {

    public function setCompletionHandler(callable $handler) : void {
        $this->storeLocal("completionHandler", $handler);
    }

    public function onCompletion() : void {
        $handler = $this->fetchLocal("completionHandler");
        if (is_callable($handler)) {
            $handler($this->getResult());
        }
    }

}
