<?php

/*
 * A YAML configuration manager for PocketMine-MP 5
 * Copyright (C) 2022 KygekTeam
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace KygekTeam\BetterConfig;

require_once __DIR__ . "/libs/autoload.php";

use Throwable;
use pocketmine\Server;
use Symfony\Component\Yaml\Yaml;
use KygekTeam\BetterConfig\tasks\ReadConfigTask;
use KygekTeam\BetterConfig\tasks\WriteConfigTask;

class Config {

    public const VERSION = "1.0.0-BETA";

    protected bool $changed = false;
    private bool $asyncOperationPending = false;

    public function __construct(
        protected string $path,
        protected array $contentsCache = [],
        protected string $nestedSeparator = ".",
        protected bool $alwaysUpdated = false,
    ) {
        if (is_file($this->path)) {
            $this->reload();
        } else {
            $this->save();
        }
    }

    public function getPath() : string {
        return $this->path;
    }

    public function setPath(string $path) {
        $this->path = $path;
    }

    public function get(string $key, mixed $default = null, bool $cached = null) : mixed {
        $this->checkCached($cached);
        return array_key_exists($key, $this->contentsCache) ? $this->contentsCache[$key] : $default;
    }

    public function getNested(string $key, mixed $default = null, string $separator = null, bool $cached = null) : mixed {
        $this->checkCached($cached);
        $keys = explode($separator ?? $this->getNestedSeparator(), $key);
        $contents = $this->contentsCache;
        foreach ($keys as $key) {
            if (!is_array($contents) || !array_key_exists($key, $contents)) {
                return $default;
            }
            $contents = $contents[$key];
        }
        return $contents;
    }

    public function getContents(array $keys, mixed $default = null, bool $cached = null) : array {
        $this->checkCached($cached);
        $result = [];
        foreach ($keys as $key) {
            if (is_array($key)) {
                $result = array_merge($result, $this->getContents($key, $default, $cached));
            } else {
                $result[$key] = array_key_exists($key, $this->contentsCache) ? $this->contentsCache[$key] : $default;
            }
        }
        return $result;
    }

    public function getAll(bool $cached = null) : array {
        $this->checkCached($cached);
        return $this->contentsCache;
    }

    public function set(string $key, mixed $value, bool $update = null) : bool {
        $this->contentsCache[$key] = $value;
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function setNested(string $key, mixed $value, string $separator = null, bool $update = null) : bool {
        $keys = explode($separator ?? $this->getNestedSeparator(), $key);
        $contents = &$this->contentsCache;
        foreach ($keys as $key) {
            if (!isset($contents[$key]) || !is_array($contents[$key])) {
                $contents[$key] = [];
            }
            $contents = &$contents[$key];
        }
        $contents = $value;
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function setContents(array $contents, bool $update = null) : bool {
        // Merge arrays
        $this->contentsCache = array_replace_recursive($this->contentsCache, $contents);
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function setAll(array $contents, bool $update = null) : bool {
        $this->contentsCache = $contents;
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function remove(string $key, bool $update = null) : bool {
        if (!array_key_exists($key, $this->contentsCache)) {
            return false;
        }
        unset($this->contentsCache[$key]);
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function removeNested(string $key, string $separator = null, bool $update = null) : bool {
        $keys = explode($separator ?? $this->getNestedSeparator(), $key);
        $contents = &$this->contentsCache;
        $lastKey = array_pop($keys);
        foreach ($keys as $parentKey) {
            if (!isset($contents[$parentKey]) || !is_array($contents[$parentKey])) {
                return false;
            }
            $contents = &$contents[$parentKey];
        }
        if (!array_key_exists($lastKey, $contents)) {
            return false;
        }
        unset($contents[$lastKey]);
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function removeContents(array $keys, bool $update = null) : bool {
        foreach ($keys as $key) {
            if (is_array($key)) {
                $this->removeContents($key, $update);
            } else {
                unset($this->contentsCache[$key]);
            }
        }
        $this->changed = true;
        return $this->checkUpdate($update);
    }

    public function removeAll(bool $update = null) : bool {
        return $this->setAll([], $update);
    }

    public function exists(string $key, bool $cached = null) : bool {
        $this->checkCached($cached);
        return array_key_exists($key, $this->contentsCache);
    }

    public function existsNested(string $key, string $separator = null, bool $cached = null) : bool {
        $this->checkCached($cached);
        $keys = explode($separator ?? $this->getNestedSeparator(), $key);
        $contents = $this->contentsCache;
        foreach ($keys as $key) {
            if (!is_array($contents) || !array_key_exists($key, $contents)) {
                return false;
            }
            $contents = $contents[$key];
        }
        return true;
    }

    public function existsContents(array $keys, bool $cached = null) : array {
        $this->checkCached($cached);
        $result = [];
        foreach ($keys as $key) {
            if (is_array($key)) {
                $result = array_merge($result, $this->existsContents($key, $cached));
            } else {
                $result[$key] = array_key_exists($key, $this->contentsCache);
            }
        }
        return $result;
    }

    public function isEmpty(bool $cached = null) : bool {
        $this->checkCached($cached);
        return empty($this->contentsCache);
    }

    public function update() : bool {
        return $this->save() && $this->reload();
    }

    public function save() : bool {
        if ($this->asyncOperationPending) {
            return false;
        }

        try {
            $contents = Yaml::dump($this->contentsCache, 2, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
            $writtenBytes = @file_put_contents($this->path, $contents, LOCK_EX);
            if ($writtenBytes === false || $writtenBytes !== strlen($contents)) {
                return false;
            }
            $this->changed = false;
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function reload() : bool {
        if ($this->asyncOperationPending) {
            return false;
        }
        if (!is_file($this->path) || !is_readable($this->path)) {
            return false;
        }

        $yaml = @file_get_contents($this->path);
        if ($yaml === false) {
            return false;
        }

        $contents = $this->parseYaml($yaml);
        if ($contents === false) {
            return false;
        }
        $this->contentsCache = $contents;
        $this->changed = false;
        return true;
    }

    public function saveAsync(?callable $onComplete = null) : bool {
        if ($this->asyncOperationPending) {
            return false;
        }

        try {
            $yaml = Yaml::dump($this->contentsCache, 2, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        } catch (Throwable) {
            return false;
        }

        $contentsSnapshot = $this->contentsCache;
        $task = new WriteConfigTask($this->path, $yaml);
        $task->setCompletionHandler(function (mixed $result) use ($contentsSnapshot, $onComplete) : void {
            $this->asyncOperationPending = false;
            $success = $result === true;
            if ($success && $this->contentsCache === $contentsSnapshot) {
                $this->changed = false;
            }
            if ($onComplete !== null) {
                $onComplete($success);
            }
        });

        $this->asyncOperationPending = true;
        try {
            Server::getInstance()->getAsyncPool()->submitTask($task);
        } catch (Throwable) {
            $this->asyncOperationPending = false;
            return false;
        }

        return true;
    }

    public function reloadAsync(?callable $onComplete = null) : bool {
        if ($this->asyncOperationPending || $this->changed) {
            return false;
        }

        $contentsSnapshot = $this->contentsCache;
        $task = new ReadConfigTask($this->path);
        $task->setCompletionHandler(function (mixed $result) use ($contentsSnapshot, $onComplete) : void {
            $this->asyncOperationPending = false;
            $success = false;
            if (is_string($result) && $this->contentsCache === $contentsSnapshot) {
                $contents = $this->parseYaml($result);
                if ($contents !== false) {
                    $this->contentsCache = $contents;
                    $this->changed = false;
                    $success = true;
                }
            }
            if ($onComplete !== null) {
                $onComplete($success);
            }
        });

        $this->asyncOperationPending = true;
        try {
            Server::getInstance()->getAsyncPool()->submitTask($task);
        } catch (Throwable) {
            $this->asyncOperationPending = false;
            return false;
        }

        return true;
    }

    /** @return array<mixed>|false */
    private function parseYaml(string $yaml) : array|false {
        try {
            $contents = Yaml::parse($yaml, Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        } catch (Throwable) {
            return false;
        }

        if ($contents === null) {
            return [];
        }
        return is_array($contents) ? $contents : false;
    }

    public function hasChanged() : bool {
        return $this->changed;
    }

    public function getNestedSeparator() : string {
        return $this->nestedSeparator;
    }

    public function setNestedSeparator(string $nestedSeparator) {
        $this->nestedSeparator = $nestedSeparator;
    }

    public function isAlwaysUpdated() : bool {
        return $this->alwaysUpdated;
    }

    public function setAlwaysUpdated(bool $alwaysUpdated) {
        $this->alwaysUpdated = $alwaysUpdated;
    }

    protected function checkCached(?bool $cached) {
        if (!($cached ?? !$this->isAlwaysUpdated())) {
            $this->reload();
        }
    }

    protected function checkUpdate(?bool $update) : bool {
        if ($update ?? $this->isAlwaysUpdated()) {
            return $this->update();
        }
        return true;
    }

}
