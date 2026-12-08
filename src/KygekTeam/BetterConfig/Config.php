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
use Consolidation\Comments\Comments;
use Symfony\Component\Yaml\Yaml;
use KygekTeam\BetterConfig\tasks\ReadConfigTask;
use KygekTeam\BetterConfig\tasks\WriteConfigTask;

class Config {

    public const VERSION = "1.0.0-BETA";

    protected bool $changed = false;
    private bool $asyncOperationPending = false;
    private ?Comments $comments = null;
    private array $inlineComments = [];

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
            $contents = $this->dumpYaml();
            $writtenBytes = @file_put_contents($this->path, $contents, LOCK_EX);
            if ($writtenBytes === false || $writtenBytes !== strlen($contents)) {
                return false;
            }
            $this->changed = false;
            $this->collectComments($contents);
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
        $this->collectComments($yaml);
        return true;
    }

    public function saveAsync(?callable $onComplete = null) : bool {
        if ($this->asyncOperationPending) {
            return false;
        }

        try {
            $yaml = $this->dumpYaml();
        } catch (Throwable) {
            return false;
        }

        $contentsSnapshot = $this->contentsCache;
        $task = new WriteConfigTask($this->path, $yaml);
        $task->setCompletionHandler(function (mixed $result) use ($contentsSnapshot, $onComplete, $yaml) : void {
            $this->asyncOperationPending = false;
            $success = $result === true;
            if ($success) {
                $this->collectComments($yaml);
                if ($this->contentsCache === $contentsSnapshot) {
                    $this->changed = false;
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
                    $this->collectComments($result);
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

    private function dumpYaml() : string {
        $yaml = Yaml::dump($this->contentsCache, 2, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK);
        $lines = preg_split('/\r\n|\r|\n/', $yaml);
        if ($lines === false) {
            return $yaml;
        }
        if ($this->comments !== null) {
            $comments = clone $this->comments;
            $identities = $this->getCommentIdentities($lines);
            $injected = $comments->inject($identities);
            $outputLinesByIdentity = [];
            $inlineComments = $this->inlineComments;
            foreach ($lines as $index => $line) {
                $identity = $identities[$index];
                $outputLinesByIdentity[$identity][] = $line;
            }

            $lines = [];
            foreach ($injected as $line) {
                if ($line === "" || preg_match('/^ *#/', $line) === 1) {
                    $lines[] = $line;
                    continue;
                }
                if (!isset($outputLinesByIdentity[$line]) || $outputLinesByIdentity[$line] === []) {
                    $lines[] = $line;
                    continue;
                }
                $outputLine = array_shift($outputLinesByIdentity[$line]);
                if (isset($inlineComments[$line]) && $inlineComments[$line] !== []) {
                    $inlineComment = array_shift($inlineComments[$line]);
                    if ($inlineComment !== null) {
                        $outputLine = rtrim($outputLine) . " " . $inlineComment;
                    }
                }
                $lines[] = $outputLine;
            }
        }
        return implode("\n", $lines);
    }

    private function collectComments(string $yaml) : void {
        $lines = preg_split('/\r\n|\r|\n/', $yaml);
        $comments = new Comments();
        $lines = $lines === false ? [] : $lines;
        $identities = $this->getCommentIdentities($lines);
        $comments->collect($identities);
        $this->comments = $comments;

        $this->inlineComments = [];
        foreach ($lines as $index => $line) {
            if ($line === "" || preg_match('/^ *#/', $line) === 1) {
                continue;
            }
            $identity = $identities[$index];
            if (str_starts_with($identity, "\0betterconfig-block\0")) {
                continue;
            }
            $content = ltrim($line);
            $isSequenceItem = str_starts_with($content, "-") && (strlen($content) === 1 || ctype_space($content[1]));
            if (!$isSequenceItem && $this->findMappingDelimiter($content) === null) {
                continue;
            }
            $this->inlineComments[$identity][] = $this->extractInlineComment($line);
        }
    }

    /** @param list<string> $lines
     * @return list<string>
     */
    private function getCommentIdentities(array $lines) : array {
        $identities = [];
        $blockIndent = null;
        foreach ($lines as $line) {
            $indentLength = strspn($line, " \t");
            $content = substr($line, $indentLength);
            if ($blockIndent !== null) {
                if ($content === "" || $indentLength > $blockIndent) {
                    $identities[] = "\0betterconfig-block\0" . $line;
                    continue;
                }
                $blockIndent = null;
            }

            $identities[] = $this->getCommentIdentity($line);
            if ($this->isBlockScalarHeader($content)) {
                $blockIndent = $indentLength;
            }
        }
        return $identities;
    }

    private function isBlockScalarHeader(string $content) : bool {
        $delimiter = $this->findMappingDelimiter($content);
        if ($delimiter !== null) {
            $value = trim(substr($content, $delimiter + 1));
        } elseif (str_starts_with($content, "-") && (strlen($content) === 1 || ctype_space($content[1]))) {
            $value = trim(substr($content, 1));
        } else {
            return false;
        }

        $value = preg_replace('/\s+#.*$/', "", $value) ?? $value;
        $value = preg_replace('/^(?:[&*!][^\s]+\s+)*/', "", $value) ?? $value;
        return preg_match('/^[|>](?:[1-9][+-]?|[+-]?[1-9])?$/', trim($value)) === 1;
    }

    private function getCommentIdentity(string $line) : string {
        $indentLength = strspn($line, " \t");
        $indent = substr($line, 0, $indentLength);
        $content = substr($line, $indentLength);
        if ($content === "" || str_starts_with($content, "#")) {
            return $line;
        }

        if (str_starts_with($content, "-")) {
            $item = substr($content, 1);
            if ($item === "" || ctype_space($item[0])) {
                $item = ltrim($item);
                $delimiter = $this->findMappingDelimiter($item);
                return $delimiter === null ? $indent . "-" : $indent . "- " . substr($item, 0, $delimiter) . ":";
            }
        }

        $delimiter = $this->findMappingDelimiter($content);
        return $delimiter === null ? $line : $indent . substr($content, 0, $delimiter) . ":";
    }

    private function findMappingDelimiter(string $line) : ?int {
        $length = strlen($line);
        if ($length === 0) {
            return null;
        }

        $quote = $line[0] === "'" || $line[0] === '"' ? $line[0] : null;
        for ($index = 0; $index < $length; $index++) {
            $character = $line[$index];
            if ($quote !== null) {
                if ($index === 0) {
                    continue;
                }
                if ($quote === '"' && $character === "\\") {
                    $index++;
                    continue;
                }
                if ($character === $quote) {
                    if ($quote === "'" && ($line[$index + 1] ?? null) === "'") {
                        $index++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }

            if ($character === ":" && ($index + 1 === $length || ctype_space($line[$index + 1]))) {
                return $index;
            }
        }
        return null;
    }

    private function extractInlineComment(string $line) : ?string {
        $singleQuoted = false;
        $doubleQuoted = false;
        for ($index = 0, $length = strlen($line); $index < $length; $index++) {
            $character = $line[$index];
            if ($doubleQuoted) {
                if ($character === "\\") {
                    $index++;
                } elseif ($character === '"') {
                    $doubleQuoted = false;
                }
                continue;
            }
            if ($singleQuoted) {
                if ($character === "'" && ($line[$index + 1] ?? null) === "'") {
                    $index++;
                } elseif ($character === "'") {
                    $singleQuoted = false;
                }
                continue;
            }
            if ($character === '"') {
                $doubleQuoted = true;
            } elseif ($character === "'") {
                $singleQuoted = true;
            } elseif ($character === "#" && $index > 0 && ctype_space($line[$index - 1])) {
                return substr($line, $index);
            }
        }
        return null;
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
