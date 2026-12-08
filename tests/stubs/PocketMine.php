<?php

declare(strict_types=1);

namespace pocketmine\scheduler;

abstract class AsyncTask {

    /** @var array<string, mixed> */
    private array $localData = [];
    private mixed $result = null;

    protected function storeLocal(string $key, mixed $value) : void {
        $this->localData[$key] = $value;
    }

    protected function fetchLocal(string $key) : mixed {
        return $this->localData[$key] ?? throw new \InvalidArgumentException("Missing async task data: $key");
    }

    public function getResult() : mixed {
        return $this->result;
    }

    public function setResult(mixed $result) : void {
        $this->result = $result;
    }

    abstract public function onRun() : void;

    public function onCompletion() : void {}

}

namespace pocketmine;

use pocketmine\scheduler\AsyncTask;

final class AsyncPool {

    /** @var list<AsyncTask> */
    private array $tasks = [];

    public function submitTask(AsyncTask $task) : void {
        $this->tasks[] = $task;
    }

    public function runNext() : void {
        $task = array_shift($this->tasks);
        if ($task === null) {
            throw new \UnderflowException("No async task is queued.");
        }
        $task->onRun();
        $task->onCompletion();
    }

}

final class Server {

    private static ?self $instance = null;
    private AsyncPool $asyncPool;

    public function __construct() {
        $this->asyncPool = new AsyncPool();
    }

    public static function getInstance() : self {
        return self::$instance ??= new self();
    }

    public static function setInstance(?self $server) : void {
        self::$instance = $server;
    }

    public function getAsyncPool() : AsyncPool {
        return $this->asyncPool;
    }

}
