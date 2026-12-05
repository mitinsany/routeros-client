<?php

declare(strict_types=1);

namespace MitinSany\RouterOS;

use MitinSany\RouterOS\Enum\SectionType;
use MitinSany\RouterOS\Enum\ConfigurationDirectiveType;
use MitinSany\RouterOS\Enum\SynchronizationOperation;
use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Synchronization\DesiredRecordIndex;
use MitinSany\RouterOS\Synchronization\ReadOptions;
use MitinSany\RouterOS\Synchronization\ValueComparison;
use MitinSany\RouterOS\Synchronization\SynchronizationEvent;

/**
 * Synchronizes declarative RouterOS configuration with a RouterOS client.
 */
class ConfigurationSynchronizer
{
    /**
     * @var array Caller-defined variables.
     */
    private $vars = [];
    /**
     * @var callable|null Synchronous caller-owned event consumer.
     */
    private $eventHandler;
    /**
     * @var bool Failure flag reset at the start of update().
     */
    private bool $hasErrors = false;
    /**
     * @var bool Stored legacy setting; currently does not filter events.
     */
    private $showIgnored = false;
    /**
     * @var mixed Caller context metadata; not included in events automatically.
     */
    private $currentContext = '--internal--';

    /**
     * @var array Desired records indexed by internal section key.
     */
    private array $configurations = [];
    /**
     * @var array Ignore rules indexed by section key.
     */
    private array $ignoreRules = [];
    /**
     * @var array Pass rules indexed by section key.
     */
    private array $passRules = [];
    /**
     * @var array Registered section definitions and read options.
     */
    private array $sections = [];
    /**
     * @var string[] Configuration aliases mapped to RouterOS paths.
     */
    private array $commands = [];
    /**
     * @var bool Whether mutation failures permit independent work to continue.
     */
    private bool $continueOnError = false;

    /**
     * Rejects property reads; use explicit variable accessors.
     *
     * @param string $name Requested property name.
     * @return mixed
     * @throws \LogicException Always; no value is returned.
     */
    public function __get($name)
    {
        throw new \LogicException('Use getters and setters instead of property access.');
    }

    /**
     * Rejects property writes; use setVariable() or a setting method.
     *
     * @param string $name Requested property name.
     * @param mixed $value Rejected property value.
     * @return void
     * @throws \LogicException Always.
     */
    public function __set($name, $value)
    {
        throw new \LogicException('Use getters and setters instead of property access.');
    }

    /**
     * Reports inaccessible properties as absent.
     *
     * @param string $name Requested property name.
     * @return bool
     */
    public function __isset($name)
    {
        return false;
    }

    /**
     * Rejects property removal; use unsetVariable().
     *
     * @param string $name Requested property name.
     * @return void
     * @throws \LogicException Always.
     */
    public function __unset($name)
    {
        throw new \LogicException('Use unsetVariable() instead of property access.');
    }

    /**
     * Returns a variable value or null when not set.
     *
     * @param string $key Variable name.
     * @return mixed
     */
    public function getVariable($key)
    {
        return isset($this->vars[$key]) ? $this->vars[$key] : null;
    }

    /**
     * Assigns a variable, removing it when the value is null.
     *
     * @param string $key Variable name.
     * @param mixed $value Variable value; null removes the entry.
     * @return void
     */
    public function setVariable($key, $value): void
    {
        if ($value === null) {
            unset($this->vars[$key]);

            return;
        }
        $this->vars[$key] = $value;
    }

    /**
     * Checks whether a variable has a non-null value.
     *
     * @param string $key Variable name.
     * @return bool
     */
    public function hasVariable($key): bool
    {
        return isset($this->vars[$key]);
    }

    /**
     * Removes a variable by name.
     *
     * @param string $key Variable name.
     * @return void
     */
    public function unsetVariable($key): void
    {
        unset($this->vars[$key]);
    }

    /**
     * Returns a copy of the variable array, not a reference.
     *
     * Objects contained in values are not deep-cloned.
     *
     * @return array
     */
    public function getVariables(): array
    {
        return $this->vars;
    }

    /**
     * Replaces the event consumer, or detaches it when null.
     *
     * Consumers run synchronously; their exceptions propagate when events are emitted.
     *
     * @param callable|null $handler Receives one SynchronizationEvent; its return value is ignored.
     * @return self
     * @throws \InvalidArgumentException The consumer is not callable or null.
     */
    public function setEventHandler($handler): self
    {
        if ($handler !== null && !is_callable($handler)) {
            throw new \InvalidArgumentException('Synchronization event handler must be callable or null.');
        }
        $this->eventHandler = $handler;

        return $this;
    }

    /**
     * Returns the stored legacy show-ignored setting.
     *
     * Skip events currently do not depend on this setting.
     *
     * @return bool
     */
    public function isShowIgnored(): bool
    {
        return $this->showIgnored;
    }

    /**
     * Stores the legacy show-ignored setting without filtering emitted events.
     *
     * @param mixed $enabled Boolean-cast setting.
     * @return void
     */
    public function setShowIgnored($enabled): void
    {
        $this->showIgnored = (bool) $enabled;
    }

    /**
     * Returns caller-defined context metadata.
     *
     * This metadata is not automatically included in emitted events.
     *
     * @return mixed
     */
    public function getCurrentContext()
    {
        return $this->currentContext;
    }

    /**
     * Stores context metadata without changing event payloads.
     *
     * @param mixed $context Caller-defined metadata.
     * @return void
     */
    public function setCurrentContext($context): void
    {
        $this->currentContext = $context;
    }

    /**
     * Returns a variable through the explicit variable getter.
     *
     * @param string $key Variable name.
     * @return mixed
     */
    public function variable($key)
    {
        return $this->getVariable($key);
    }

    /**
     * Adds configuration from the trailing key=value arguments.
     *
     * Trailing words are accepted through the variadic arguments parameter.
     * Named attributes retain their keys on the PHP 8 branches.
     *
     * @param string $cmd Section alias or RouterOS path.
     * @param mixed[] ...$arguments Named attributes or positional key=value words.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function configureWithArguments($cmd, ...$arguments)
    {
        return $this->config($cmd, $arguments);
    }

    /**
     * Prepends configuration from the trailing key=value arguments.
     *
     * Trailing words are accepted through the variadic arguments parameter.
     * Named attributes retain their keys on the PHP 8 branches.
     *
     * @param string $cmd Section alias or RouterOS path.
     * @param mixed[] ...$arguments Named attributes or positional key=value words.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function configureReversedWithArguments($cmd, ...$arguments)
    {
        return $this->config($cmd, $arguments, true);
    }

    /**
     * Adds an ignore rule from the trailing key=value arguments.
     *
     * Trailing words are accepted through the variadic arguments parameter.
     * Named attributes retain their keys on the PHP 8 branches.
     *
     * @param string $cmd Section alias or RouterOS path.
     * @param mixed[] ...$arguments Named attributes or positional key=value words.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function ignoreWithArguments($cmd, ...$arguments)
    {
        return $this->ignore($cmd, $arguments);
    }

    /**
     * Adds a pass rule from the trailing key=value arguments.
     *
     * Trailing words are accepted through the variadic arguments parameter.
     * Named attributes retain their keys on the PHP 8 branches.
     *
     * @param string $cmd Section alias or RouterOS path.
     * @param mixed[] ...$arguments Named attributes or positional key=value words.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function passWithArguments($cmd, ...$arguments)
    {
        return $this->pass($cmd, $arguments);
    }

    /**
     * Reads and applies define/config/ignore/pass directives in file order.
     *
     * Returns false for file or grammar errors. Earlier directives may already have
     * been applied; parsing is not transactional.
     *
     * @param string $file Configuration file path.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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
            $directive = ConfigurationDirectiveType::tryFrom(array_shift($parts));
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

    /**
     * Substitutes known {{variable}} placeholders, leaving unknown ones intact.
     *
     * @param mixed $string String to substitute; non-strings are returned unchanged.
     * @return mixed
     */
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

    /**
     * Marks failure and synchronously emits a general ERROR event.
     *
     * @param string $message Diagnostic text.
     * @return false
     * @throws \Throwable An event-consumer exception propagates to the caller.
     */
    public function error($message)
    {
        return $this->reportError($message);
    }

    /**
     * Allows independent records to continue after mutation failures.
     *
     * Read/validation failures remain terminal. Event-handler failures are not caught.
     *
     * @param mixed $enabled Boolean-cast setting.
     * @return self
     */
    public function continueOnError($enabled = true)
    {
        $this->continueOnError = (bool) $enabled;

        return $this;
    }

    /**
     * Stores and returns a variable value, including null.
     *
     * @param string $key Variable name.
     * @param mixed $value Value to store without null-as-removal handling.
     * @return mixed
     */
    public function define($key, $value = null)
    {
        $this->vars[$key] = $value;

        return $value;
    }

    /**
     * Stores one desired record after normalizing its attributes.
     *
     * @param string $reference Section alias or RouterOS path.
     * @param array|false $attributes Attribute map, key=value word list, or false for none.
     * @param bool $reverse Prepend rather than append the desired record.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Registers a named configuration path for call().
     *
     * @param string $alias Configuration command alias.
     * @param string $cmd RouterOS section path.
     * @return bool
     */
    public function cmd($alias, $cmd)
    {
        $this->commands[$alias] = $cmd;

        return true;
    }

    /**
     * Registers attributes that protect matching records from synchronization.
     *
     * @param string $reference Section alias or RouterOS path.
     * @param array|false $attributes Attribute map or key=value word list.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function ignore($reference, $attributes)
    {
        return $this->addRule($this->ignoreRules, $this->referenceKey($reference), $attributes);
    }

    /**
     * Registers a rule limiting which records synchronization manages.
     *
     * @param string $reference Section alias or RouterOS path.
     * @param array|false $attributes Attribute map or key=value word list.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function pass($reference, $attributes)
    {
        return $this->addRule($this->passRules, $this->referenceKey($reference), $attributes);
    }

    /**
     * Registers a section path, reconciliation mode, matching keys and defaults.
     *
     * @param string $alias Section alias.
     * @param string $path RouterOS section path.
     * @param \MitinSany\RouterOS\Enum\SectionType $type Native reconciliation mode; strings are rejected.
     * @param string[]|string|false|null $keys Matching field names or a comma-separated list.
     * @param array|false $defaults Default attributes applied before matching and mutation.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     * @throws \TypeError The section mode is not a SectionType case.
     */
    public function section($alias, $path, SectionType $type, $keys = false, $defaults = false)
    {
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
     * Restricts a section read using optional properties and ordered query words.
     *
     * @param string $reference Section alias or RouterOS path.
     * @param string[]|string|false $proplist Requested properties, or false for no restriction.
     * @param string[] $queryWords Ordered raw RouterOS query words beginning with ?.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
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

        $this->sections[$alias]['readOptions'] = new ReadOptions($proplist, array_values($queryWords));

        return true;
    }

    /**
     * Stores desired attributes under a previously registered command alias.
     *
     * @param string $cmd Registered configuration command alias.
     * @param array|false $args Desired attributes.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    public function call($cmd, $args)
    {
        if (!isset($this->commands[$cmd])) {
            return $this->error('Unknown configuration command: ' . $cmd);
        }

        return $this->config($this->commands[$cmd], $args);
    }

    /**
     * Synchronizes all configured sections and standalone configurations.
     *
     * Resets only the per-run failure flag, not the caller's event collection.
     * Tolerant mode returns true after completed processing despite mutation errors.
     *
     * @param object $conn RouterOS-compatible client with the required command methods.
     * @param mixed $ret Reserved compatibility argument; currently ignored.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Synchronizes one registered section by alias or path.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $reference Registered section alias or path.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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
                $section['readOptions']->getProplist(),
                [],
                false,
                false,
                $section['readOptions']->getQueryWords()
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

    /**
     * Applies standalone set requests after pass/ignore filtering.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $key Internal section key.
     * @param array[] $configurations Desired attribute records.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Updates only changed fields of a singleton section.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $alias Section alias.
     * @param array $section Normalized section definition.
     * @param array $current Current singleton record or record list.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Matches current records and applies the section reconciliation mode.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $alias Section alias.
     * @param array $section Normalized section definition.
     * @param array[] $current Current RouterOS records.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Adds desired records that have no matched static record.
     *
     * @param object $conn RouterOS-compatible client.
     * @param array $section Normalized section definition.
     * @param array[] $desired Normalized desired records.
     * @param array $matched Desired indexes mapped to matched IDs; updated by reference.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Moves matched record IDs toward their desired relative order.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $path RouterOS section path.
     * @param array $matched Desired indexes mapped to matched IDs.
     * @param string[] $currentOrder Current order of matched IDs.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Removes one identified record and reports its result.
     *
     * @param object $conn RouterOS-compatible client.
     * @param string $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Checks default/dynamic protection and ownership rules before deletion.
     *
     * @param string $alias Section alias.
     * @param array $section Normalized section definition.
     * @param array $record Current RouterOS record.
     * @return bool
     */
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

    /**
     * Merges defaults and desired attributes, then substitutes variables.
     *
     * @param array $section Normalized section definition.
     * @param array $configuration Desired attributes.
     * @return array
     */
    private function desiredAttributes(array $section, array $configuration)
    {
        return $this->replaceAttributes(array_merge($section['defaults'], $configuration));
    }

    /**
     * Returns desired records registered under a section alias.
     *
     * @param string $alias Section alias.
     * @return array[]
     */
    private function sectionConfigurations($alias)
    {
        return isset($this->configurations[$alias]) ? $this->configurations[$alias] : [];
    }

    /**
     * Resolves a section alias or creates an internal standalone path key.
     *
     * @param string $reference Section alias or RouterOS path.
     * @return string
     */
    private function referenceKey($reference)
    {
        $alias = $this->sectionForReference($reference);

        return $alias === false ? 'path:' . $reference : $alias;
    }

    /**
     * Resolves a registered section alias by alias or path.
     *
     * @param string $reference Section alias or RouterOS path.
     * @return string|false
     */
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

    /**
     * Extracts a RouterOS path from an internal configuration key.
     *
     * @param string $key Internal path key.
     * @return string
     */
    private function pathFromKey($key)
    {
        return substr($key, 0, 5) === 'path:' ? substr($key, 5) : $key;
    }

    /**
     * Converts a matching-key list to its array representation.
     *
     * @param string[]|string|false|null $keys Matching keys.
     * @return string[]
     */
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

    /**
     * Normalizes attribute maps and legacy key=value word lists.
     *
     * @param mixed $attributes Candidate attribute array, or false for none.
     * @return array|false
     */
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

    /**
     * Converts a singleton record or a record list to a record list.
     *
     * @param mixed $records Current read result to normalize.
     * @return array[]
     */
    private function normaliseRecords($records)
    {
        if (!is_array($records) || count($records) === 0) {
            return [];
        }
        $first = array_first($records);
        if (!is_array($first)) {
            return [$records];
        }

        return $records;
    }

    /**
     * Parses key=value words and reports malformed attributes with a line number.
     *
     * @param string[] $parts Attribute words.
     * @param int $lineNumber One-based configuration line number.
     * @return array|false
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Normalizes and appends a pass or ignore rule.
     *
     * @param array $rules Rules indexed by section key; updated by reference.
     * @param string $key Internal section key.
     * @param array|false $attributes Rule attribute map or key=value word list.
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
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

    /**
     * Substitutes variable placeholders in string attribute values.
     *
     * @param array $attributes Attribute names and values.
     * @return array
     */
    private function replaceAttributes(array $attributes)
    {
        foreach ($attributes as $key => $value) {
            $attributes[$key] = $this->replace($value);
        }

        return $attributes;
    }

    /**
     * Checks whether an ignore rule matches a record.
     *
     * @param string $key Internal section key.
     * @param array $attributes Candidate record attributes.
     * @return bool
     */
    private function isIgnored($key, array $attributes)
    {
        return $this->matchesRules($this->ignoreRules, $key, $attributes);
    }

    /**
     * Checks pass rules, allowing all records when no pass rules exist.
     *
     * @param string $key Internal section key.
     * @param array $attributes Candidate record attributes.
     * @return bool
     */
    private function isPassed($key, array $attributes)
    {
        if (!isset($this->passRules[$key])) {
            return true;
        }

        return $this->matchesRules($this->passRules, $key, $attributes);
    }

    /**
     * Checks whether any rule registered for a section matches.
     *
     * @param array $rules Rules indexed by section key.
     * @param string $key Internal section key.
     * @param array $attributes Candidate record attributes.
     * @return bool
     */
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

    /**
     * Compares all rule attributes using legacy value comparison.
     *
     * @param array $attributes Candidate record attributes.
     * @param array $rule Required attribute values.
     * @return bool
     */
    private function matches(array $attributes, array $rule)
    {
        foreach ($rule as $key => $value) {
            if (!array_key_exists($key, $attributes) || !ValueComparison::equivalent($attributes[$key], $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks the normalized default-record marker.
     *
     * @param array $record Current RouterOS record.
     * @return bool
     */
    private function isDefault(array $record)
    {
        return isset($record['default']) && ValueComparison::normalise($record['default']) === 'true';
    }

    /**
     * Checks the normalized dynamic-record marker.
     *
     * @param array $record Current RouterOS record.
     * @return bool
     */
    private function isDynamic(array $record)
    {
        return isset($record['dynamic']) && ValueComparison::normalise($record['dynamic']) === 'true';
    }

    /**
     * Finds the next desired record that already has a matched ID.
     *
     * @param array $matched Desired indexes mapped to matched IDs.
     * @param int $index Current desired position.
     * @param int $count Number of desired records.
     * @return string|null
     */
    private function nextMatchedId(array $matched, $index, $count): ?string
    {
        for ($position = $index + 1; $position < $count; $position++) {
            if (isset($matched[$position]) && is_string($matched[$position]) && $matched[$position] !== '') {
                return $matched[$position];
            }
        }

        return null;
    }

    /**
     * Reports a mutation error and returns whether processing may continue.
     *
     * @param \MitinSany\RouterOS\Enum\SynchronizationOperation $operation Mutation kind.
     * @param string $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @param object|null $conn Optional client exposing getErrorString().
     * @return bool
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    private function operationFailed(SynchronizationOperation $operation, $path, $id = null, ?object $conn = null): bool
    {
        $error = $conn !== null && method_exists($conn, 'getErrorString') ? $conn->getErrorString() : null;
        $this->reportError(is_string($error) && $error !== '' ? $error : null, $path, $id, $operation);

        return $this->continueOnError;
    }

    /**
     * Marks failure before synchronously reporting structured ERROR metadata.
     *
     * @param string|null $message Unformatted diagnostic text.
     * @param string|null $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @param \MitinSany\RouterOS\Enum\SynchronizationOperation|null $operation Mutation kind.
     * @return false
     * @throws \Throwable An event consumer or client exception propagates to the caller.
     */
    private function reportError($message, $path = null, $id = null, $operation = null): bool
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
     * Calls the optional consumer without storing the event or catching its exceptions.
     *
     * @param \MitinSany\RouterOS\Synchronization\SynchronizationEvent $event Immutable event metadata.
     * @return void
     * @throws \Throwable An event-consumer exception propagates to the caller.
     */
    private function emit(SynchronizationEvent $event): void
    {
        if ($this->eventHandler !== null) {
            call_user_func($this->eventHandler, $event);
        }
    }

    /**
     * Emits successful operation or skip metadata without formatting or storage.
     *
     * @param \MitinSany\RouterOS\Enum\SynchronizationEventType $event Event kind.
     * @param string $path RouterOS section path.
     * @param string|null $id Record identifier.
     * @param string|null $before Destination identifier for a move.
     * @return void
     * @throws \Throwable An event-consumer exception propagates to the caller.
     */
    private function log(SynchronizationEventType $event, $path, $id = null, $before = null): void
    {
        $this->emit(new SynchronizationEvent($event, $path, $id, $before));
    }
}
