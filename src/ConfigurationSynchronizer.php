<?php

namespace MitinSany\RouterOS;

use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Enum\ConfigurationDirectiveType;
use MitinSany\RouterOS\Enum\SynchronizationOperation;
use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Synchronization\DesiredRecordIndex;
use MitinSany\RouterOS\Synchronization\ValueComparison;
use MitinSany\RouterOS\Synchronization\SynchronizationEvent;

/**
 * Synchronizes declarative RouterOS configuration with a RouterOS client.
 */
class ConfigurationSynchronizer
{
    private $vars = [];
    private $eventHandler;
    private $hasErrors = false;
    private $showIgnored = false;
    private $currentContext = '--internal--';

    private $configurations = [];
    private $ignoreRules = [];
    private $passRules = [];
    private $sections = [];
    private $commands = [];
    private $continueOnError = false;

    /**
     * Rejects property access; variables are available through explicit methods.
     *
     * @return void
     * @throws \LogicException Always.
     */
    public function __get($name)
    {
        throw new \LogicException('Use getters and setters instead of property access.');
    }

    /** @return void
     * @throws \LogicException Always.
     */
    public function __set($name, $value)
    {
        throw new \LogicException('Use getters and setters instead of property access.');
    }

    /** @return bool */
    public function __isset($name)
    {
        return false;
    }

    /** @return void
     * @throws \LogicException Always.
     */
    public function __unset($name)
    {
        throw new \LogicException('Use unsetVariable() instead of property access.');
    }

    /** @return mixed */
    public function getVariable($key)
    {
        return isset($this->vars[$key]) ? $this->vars[$key] : null;
    }

    /** @return void */
    public function setVariable($key, $value)
    {
        if ($value === null) {
            unset($this->vars[$key]);

            return;
        }
        $this->vars[$key] = $value;
    }

    /** @return bool */
    public function hasVariable($key)
    {
        return isset($this->vars[$key]);
    }

    /** @return void */
    public function unsetVariable($key)
    {
        unset($this->vars[$key]);
    }

    /** @return array */
    public function getVariables()
    {
        return $this->vars;
    }

    /**
     * Replaces the event consumer, or detaches it when null.
     *
     * @param callable|null $handler Receives one SynchronizationEvent.
     * @return self
     * @throws \InvalidArgumentException When the handler is not callable.
     */
    public function setEventHandler($handler)
    {
        if ($handler !== null && !is_callable($handler)) {
            throw new \InvalidArgumentException('Synchronization event handler must be callable or null.');
        }
        $this->eventHandler = $handler;

        return $this;
    }

    /** @return bool */
    public function isShowIgnored()
    {
        return $this->showIgnored;
    }

    /** @return void */
    public function setShowIgnored($enabled)
    {
        $this->showIgnored = (bool) $enabled;
    }

    /** @return mixed */
    public function getCurrentContext()
    {
        return $this->currentContext;
    }

    /** @return void */
    public function setCurrentContext($context)
    {
        $this->currentContext = $context;
    }

    public function variable($key)
    {
        return $this->getVariable($key);
    }

    public function configureWithArguments($cmd)
    {
        $arguments = func_get_args();
        array_shift($arguments);

        return $this->config($cmd, $arguments);
    }

    public function configureReversedWithArguments($cmd)
    {
        $arguments = func_get_args();
        array_shift($arguments);

        return $this->config($cmd, $arguments, true);
    }

    public function ignoreWithArguments($cmd)
    {
        $arguments = func_get_args();
        array_shift($arguments);

        return $this->ignore($cmd, $arguments);
    }

    public function passWithArguments($cmd)
    {
        $arguments = func_get_args();
        array_shift($arguments);

        return $this->pass($cmd, $arguments);
    }

    public function parseFile($file)
    {
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return $this->error('Unable to read configuration file: ' . $file);
        }

        foreach ($lines as $lineNumber => $line) {
            $line = trim($line);
            if ($line === '' || substr($line, 0, 1) === '#') {
                continue;
            }

            $parts = preg_split('/\s+/', $line);
            $directive = array_shift($parts);
            if (count($parts) === 0) {
                return $this->error('Missing arguments at line ' . ($lineNumber + 1) . '.');
            }

            if ($directive === ConfigurationDirectiveType::DEFINE) {
                $key = array_shift($parts);
                $this->define($key, implode(' ', $parts));
                continue;
            }

            $reference = array_shift($parts);
            $attributes = $this->parseAttributes($parts, $lineNumber + 1);
            if ($attributes === false) {
                return false;
            }

            if ($directive === ConfigurationDirectiveType::CONFIG) {
                $this->config($reference, $attributes);
            } elseif ($directive === ConfigurationDirectiveType::IGNORE) {
                $this->ignore($reference, $attributes);
            } elseif ($directive === ConfigurationDirectiveType::PASS) {
                $this->pass($reference, $attributes);
            } else {
                return $this->error('Unknown directive at line ' . ($lineNumber + 1) . '.');
            }
        }

        return true;
    }

    public function replace($string)
    {
        if (!is_string($string)) {
            return $string;
        }

        $synchronizer = $this;

        return preg_replace_callback('/\{\{([^}]+)\}\}/', function ($matches) use ($synchronizer) {
            $value = $synchronizer->variable($matches[1]);

            return $value === null ? $matches[0] : $value;
        }, $string);
    }

    public function error($message)
    {
        return $this->reportError($message);
    }

    /**
     * Keeps reconciling independent records and sections after RouterOS operation failures.
     *
     * Failures are emitted to the configured event handler.
     */
    public function continueOnError($enabled = true)
    {
        $this->continueOnError = (bool) $enabled;

        return $this;
    }

    public function define($key, $value = null)
    {
        $this->vars[$key] = $value;

        return $value;
    }

    public function config($reference, $attributes, $reverse = false)
    {
        $attributes = $this->normaliseAttributes($attributes);
        if ($attributes === false) {
            return $this->error('Configuration attributes must be an array.');
        }

        $key = $this->referenceKey($reference);
        if (!isset($this->configurations[$key])) {
            $this->configurations[$key] = [];
        }

        if ($reverse) {
            array_unshift($this->configurations[$key], $attributes);
        } else {
            $this->configurations[$key][] = $attributes;
        }

        return true;
    }

    public function cmd($alias, $cmd)
    {
        $this->commands[$alias] = $cmd;

        return true;
    }

    public function ignore($reference, $attributes)
    {
        return $this->addRule($this->ignoreRules, $this->referenceKey($reference), $attributes);
    }

    public function pass($reference, $attributes)
    {
        return $this->addRule($this->passRules, $this->referenceKey($reference), $attributes);
    }

    public function section($alias, $path, $type, $keys = false, $defaults = false)
    {
        $allowedTypes = [SectionType::VALUE, SectionType::SET, SectionType::ADD_SET, SectionType::ADD_SET_ORDER];
        if (!in_array($type, $allowedTypes, true)) {
            return $this->error('Unknown configuration section type: ' . $type);
        }

        $normalisedDefaults = $this->normaliseAttributes($defaults === false ? [] : $defaults);
        if ($normalisedDefaults === false) {
            return $this->error('Section defaults must be an array.');
        }

        $this->sections[$alias] = [
            'path' => $path,
            'type' => $type,
            'keys' => $this->normaliseKeys($keys),
            'defaults' => $normalisedDefaults
        ];

        return true;
    }

    /**
     * Limits the properties and records read for one configuration section.
     *
     * Query words must be complete RouterOS API words such as ?comment=sync.
     */
    public function readOptions($reference, $proplist = false, $queryWords = [])
    {
        $alias = $this->sectionForReference($reference);
        if ($alias === false) {
            return $this->error('Unknown configuration section: ' . $reference);
        }
        if ($proplist !== false && !is_array($proplist) && !is_string($proplist)) {
            return $this->error('Read properties must be an array or string.');
        }
        if (!is_array($queryWords)) {
            return $this->error('Query words must be an array.');
        }
        foreach ($queryWords as $queryWord) {
            if (!is_string($queryWord) || substr($queryWord, 0, 1) !== '?') {
                return $this->error('Query words must begin with ?.');
            }
        }

        $this->sections[$alias]['readOptions'] = [
            'proplist' => $proplist,
            'queryWords' => array_values($queryWords)
        ];

        return true;
    }

    public function call($cmd, $args)
    {
        if (!isset($this->commands[$cmd])) {
            return $this->error('Unknown configuration command: ' . $cmd);
        }

        return $this->config($this->commands[$cmd], $args);
    }

    public function update($conn, $ret = false)
    {
        $this->hasErrors = false;

        foreach ($this->sections as $alias => $section) {
            if (!$this->updateSection($conn, $alias)) {
                return false;
            }
        }

        foreach ($this->configurations as $key => $configurations) {
            if ($this->sectionForReference($key) !== false) {
                continue;
            }
            if (!$this->updateStandalone($conn, $key, $configurations)) {
                return false;
            }
        }

        return $this->continueOnError || !$this->hasErrors;
    }

    public function updateSection($conn, $reference)
    {
        $alias = $this->sectionForReference($reference);
        if ($alias === false) {
            return $this->error('Unknown configuration section: ' . $reference);
        }
        if (!is_object($conn) || !method_exists($conn, 'getAll')) {
            return $this->error('RouterOS connection must provide getAll().');
        }

        $section = $this->sections[$alias];
        if (isset($section['readOptions'])) {
            $current = $conn->getAll(
                $section['path'],
                $section['readOptions']['proplist'],
                [],
                false,
                false,
                $section['readOptions']['queryWords']
            );
        } else {
            $current = $conn->getAll($section['path']);
        }
        if ($current === false) {
            return $this->reportError('getAll failed', $section['path']);
        }

        if ($section['type'] === SectionType::VALUE) {
            return $this->updateValueSection($conn, $alias, $section, $current);
        }

        return $this->updateListSection($conn, $alias, $section, $this->normaliseRecords($current));
    }

    private function updateStandalone($conn, $key, array $configurations)
    {
        if (!is_object($conn) || !method_exists($conn, 'set')) {
            return $this->error('RouterOS connection must provide set().');
        }

        $path = $this->pathFromKey($key);
        foreach ($configurations as $configuration) {
            $attributes = $this->replaceAttributes($configuration);
            if ($this->isIgnored($key, $attributes)) {
                $this->log(SynchronizationEventType::IGNORE, $path);
                continue;
            }
            if (!$this->isPassed($key, $attributes)) {
                $this->log(SynchronizationEventType::NO_PASS, $path);
                continue;
            }
            if ($conn->set($path, $attributes) === false) {
                if (!$this->operationFailed(SynchronizationOperation::SET, $path, null, $conn)) {
                    return false;
                }
                continue;
            }
            $this->log(SynchronizationEventType::SET, $path);
        }

        return true;
    }

    private function updateValueSection($conn, $alias, array $section, $current)
    {
        if (!is_object($conn) || !method_exists($conn, 'set')) {
            return $this->error('RouterOS connection must provide set().');
        }

        $desired = [];
        foreach ($this->sectionConfigurations($alias) as $configuration) {
            $configuration = $this->desiredAttributes($section, $configuration);
            if ($this->isIgnored($alias, $configuration)) {
                $this->log(SynchronizationEventType::IGNORE, $section['path']);
                continue;
            }
            if (!$this->isPassed($alias, $configuration)) {
                $this->log(SynchronizationEventType::NO_PASS, $section['path']);
                continue;
            }
            $desired = array_merge($desired, $configuration);
        }

        if (count($desired) === 0) {
            return true;
        }

        $records = $this->normaliseRecords($current);
        if (count($records) === 0) {
            return true;
        }

        $changes = ValueComparison::changes($records[0], $desired);
        if (count($changes) === 0) {
            return true;
        }
        if ($conn->set($section['path'], $changes) === false) {
            return $this->operationFailed(SynchronizationOperation::SET, $section['path'], null, $conn);
        }
        $this->log(SynchronizationEventType::SET, $section['path']);

        return true;
    }

    private function updateListSection($conn, $alias, array $section, array $current)
    {
        $type = $section['type'];
        if (!is_object($conn) || !method_exists($conn, 'set')) {
            return $this->error('RouterOS connection must provide set().');
        }

        $desired = [];
        foreach ($this->sectionConfigurations($alias) as $configuration) {
            $configuration = $this->desiredAttributes($section, $configuration);
            if ($this->isIgnored($alias, $configuration)) {
                $this->log(SynchronizationEventType::IGNORE, $section['path']);
                continue;
            }
            if (!$this->isPassed($alias, $configuration)) {
                $this->log(SynchronizationEventType::NO_PASS, $section['path']);
                continue;
            }
            $desired[] = $configuration;
        }

        $desiredIndex = new DesiredRecordIndex($desired, $section['keys']);
        $matched = [];
        $currentOrder = [];
        foreach ($current as $record) {
            $id = isset($record['.id']) ? $record['.id'] : null;
            if ($this->isIgnored($alias, $record)) {
                $this->log(SynchronizationEventType::IGNORE, $section['path'], $id);
                continue;
            }
            if (!$this->isPassed($alias, $record)) {
                $this->log(SynchronizationEventType::NO_PASS, $section['path'], $id);
                continue;
            }

            $index = $desiredIndex->find($record);
            if ($index !== false) {
                if ($this->isDynamic($record)) {
                    if (!$this->remove($conn, $section['path'], $id) && !$this->continueOnError) {
                        return false;
                    }
                    continue;
                }
                $matched[$index] = $id;
                if ($id !== null) {
                    $desiredIndex->markMatched($index);
                    $currentOrder[] = $id;
                }
                $changes = ValueComparison::changes($record, $desired[$index]);
                if (count($changes) > 0) {
                    $changes['.id'] = $id;
                    if ($conn->set($section['path'], $changes) === false) {
                        if (!$this->operationFailed(SynchronizationOperation::SET, $section['path'], $id, $conn)) {
                            return false;
                        }
                        continue;
                    }
                    $this->log(SynchronizationEventType::SET, $section['path'], $id);
                }
                continue;
            }

            if (
                ($type === SectionType::ADD_SET || $type === SectionType::ADD_SET_ORDER)
                && $this->mayRemove($alias, $section, $record)
            ) {
                if (!$this->remove($conn, $section['path'], $id) && !$this->continueOnError) {
                    return false;
                }
            }
        }

        if ($type === SectionType::ADD_SET || $type === SectionType::ADD_SET_ORDER) {
            if (!$this->addMissing($conn, $section, $desired, $matched)) {
                return false;
            }
        }

        if ($type === SectionType::ADD_SET_ORDER) {
            return $this->orderRecords($conn, $section['path'], $matched, $currentOrder);
        }

        return true;
    }

    private function addMissing($conn, array $section, array $desired, array &$matched)
    {
        if (!method_exists($conn, 'add')) {
            return $this->error('RouterOS connection must provide add().');
        }

        foreach ($desired as $index => $attributes) {
            if (isset($matched[$index])) {
                continue;
            }
            if ($section['type'] === SectionType::ADD_SET_ORDER) {
                $before = $this->nextMatchedId($matched, $index, count($desired));
                if ($before !== null) {
                    $attributes['place-before'] = $before;
                }
            }
            $result = $conn->add($section['path'], $attributes);
            if ($result === false) {
                if (!$this->operationFailed(SynchronizationOperation::ADD, $section['path'], null, $conn)) {
                    return false;
                }
                continue;
            }
            if (is_string($result) && $result !== '') {
                $matched[$index] = $result;
            }
            $this->log(SynchronizationEventType::ADD, $section['path'], is_string($result) ? $result : null);
        }

        return true;
    }

    private function orderRecords($conn, $path, array $matched, array $currentOrder)
    {
        if (!method_exists($conn, 'move')) {
            return $this->error('RouterOS connection must provide move().');
        }

        ksort($matched);
        $desiredOrder = [];
        foreach ($matched as $id) {
            if (is_string($id) && $id !== '') {
                $desiredOrder[] = $id;
            }
        }

        foreach ($desiredOrder as $position => $id) {
            if (isset($currentOrder[$position]) && $currentOrder[$position] === $id) {
                continue;
            }
            $found = array_search($id, $currentOrder, true);
            if ($found === false || !isset($currentOrder[$position])) {
                continue;
            }
            $before = $currentOrder[$position];
            if ($conn->move($path, $id, $before) === false) {
                if (!$this->operationFailed(SynchronizationOperation::MOVE, $path, $id, $conn)) {
                    return false;
                }
                continue;
            }
            array_splice($currentOrder, $found, 1);
            array_splice($currentOrder, $position, 0, [$id]);
            $this->log(SynchronizationEventType::MOVE, $path, $id, $before);
        }

        return true;
    }

    private function remove($conn, $path, $id)
    {
        if ($id === null || !method_exists($conn, 'remove')) {
            return $this->error('RouterOS connection must provide remove().');
        }
        if ($conn->remove($path, $id) === false) {
            return $this->operationFailed(SynchronizationOperation::REMOVE, $path, $id, $conn);
        }
        $this->log(SynchronizationEventType::REMOVE, $path, $id);

        return true;
    }

    private function mayRemove($alias, array $section, array $record)
    {
        if ($this->isDefault($record) || $this->isDynamic($record)) {
            return false;
        }
        if (isset($this->passRules[$alias])) {
            return $this->isPassed($alias, $record);
        }
        if (count($section['defaults']) > 0) {
            return $this->matches($record, $this->replaceAttributes($section['defaults']));
        }

        return false;
    }

    private function desiredAttributes(array $section, array $configuration)
    {
        return $this->replaceAttributes(array_merge($section['defaults'], $configuration));
    }

    private function sectionConfigurations($alias)
    {
        return isset($this->configurations[$alias]) ? $this->configurations[$alias] : [];
    }

    private function referenceKey($reference)
    {
        $alias = $this->sectionForReference($reference);

        return $alias === false ? 'path:' . $reference : $alias;
    }

    private function sectionForReference($reference)
    {
        if (isset($this->sections[$reference])) {
            return $reference;
        }
        foreach ($this->sections as $alias => $section) {
            if ($section['path'] === $reference) {
                return $alias;
            }
        }

        return false;
    }

    private function pathFromKey($key)
    {
        return substr($key, 0, 5) === 'path:' ? substr($key, 5) : $key;
    }

    private function normaliseKeys($keys)
    {
        if ($keys === false || $keys === null || $keys === '') {
            return [];
        }
        if (is_array($keys)) {
            return array_values($keys);
        }

        return preg_split('/\s*,\s*/', $keys);
    }

    private function normaliseAttributes($attributes)
    {
        if ($attributes === false) {
            return [];
        }
        if (!is_array($attributes)) {
            return false;
        }

        $normalised = [];
        foreach ($attributes as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $pair = explode('=', $value, 2);
                if (count($pair) !== 2 || $pair[0] === '') {
                    return false;
                }
                $normalised[$pair[0]] = $pair[1];
            } else {
                $normalised[$key] = $value;
            }
        }

        return $normalised;
    }

    private function normaliseRecords($records)
    {
        if (!is_array($records) || count($records) === 0) {
            return [];
        }
        $first = reset($records);
        if (!is_array($first)) {
            return [$records];
        }

        return $records;
    }

    private function parseAttributes(array $parts, $lineNumber)
    {
        $attributes = [];
        foreach ($parts as $part) {
            $pair = explode('=', $part, 2);
            if (count($pair) !== 2 || $pair[0] === '') {
                $this->error('Invalid attribute at line ' . $lineNumber . '.');

                return false;
            }
            $attributes[$pair[0]] = $pair[1];
        }

        return $attributes;
    }

    private function addRule(&$rules, $key, $attributes)
    {
        $attributes = $this->normaliseAttributes($attributes);
        if ($attributes === false) {
            return $this->error('Rule attributes must be an array.');
        }
        if (!isset($rules[$key])) {
            $rules[$key] = [];
        }
        $rules[$key][] = $attributes;

        return true;
    }

    private function replaceAttributes(array $attributes)
    {
        foreach ($attributes as $key => $value) {
            $attributes[$key] = $this->replace($value);
        }

        return $attributes;
    }

    private function isIgnored($key, array $attributes)
    {
        return $this->matchesRules($this->ignoreRules, $key, $attributes);
    }

    private function isPassed($key, array $attributes)
    {
        if (!isset($this->passRules[$key])) {
            return true;
        }

        return $this->matchesRules($this->passRules, $key, $attributes);
    }

    private function matchesRules(array $rules, $key, array $attributes)
    {
        if (!isset($rules[$key])) {
            return false;
        }
        foreach ($rules[$key] as $rule) {
            if ($this->matches($attributes, $this->replaceAttributes($rule))) {
                return true;
            }
        }

        return false;
    }

    private function matches(array $attributes, array $rule)
    {
        foreach ($rule as $key => $value) {
            if (!array_key_exists($key, $attributes) || !ValueComparison::equivalent($attributes[$key], $value)) {
                return false;
            }
        }

        return true;
    }

    private function isDefault(array $record)
    {
        return isset($record['default']) && ValueComparison::normalise($record['default']) === 'true';
    }

    private function isDynamic(array $record)
    {
        return isset($record['dynamic']) && ValueComparison::normalise($record['dynamic']) === 'true';
    }

    private function nextMatchedId(array $matched, $index, $count)
    {
        for ($position = $index + 1; $position < $count; $position++) {
            if (isset($matched[$position]) && is_string($matched[$position]) && $matched[$position] !== '') {
                return $matched[$position];
            }
        }

        return null;
    }

    /** @return bool Whether reconciliation may continue after this mutation failure. */
    private function operationFailed($operation, $path, $id = null, $conn = null)
    {
        $error = is_object($conn) && method_exists($conn, 'getErrorString') ? $conn->getErrorString() : null;
        $this->reportError(is_string($error) && $error !== '' ? $error : null, $path, $id, $operation);

        return $this->continueOnError;
    }

    /**
     * Marks a failure before notifying the optional caller-owned consumer.
     *
     * @return false
     */
    private function reportError($message, $path = null, $id = null, $operation = null)
    {
        $this->hasErrors = true;
        $this->emit(new SynchronizationEvent(
            SynchronizationEventType::ERROR,
            $path,
            $id,
            null,
            $operation,
            $message
        ));

        return false;
    }

    /**
     * Emits immediately without retaining the event or intercepting handler exceptions.
     *
     * @return void
     */
    private function emit(SynchronizationEvent $event)
    {
        if ($this->eventHandler !== null) {
            call_user_func($this->eventHandler, $event);
        }
    }

    private function log($event, $path, $id = null, $before = null)
    {
        $this->emit(new SynchronizationEvent($event, $path, $id, $before));
    }
}
