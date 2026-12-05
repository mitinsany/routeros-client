<?php

/**
 * Checks PHPDoc completeness through reflection without application dependencies.
 */
$root = dirname(__DIR__);
spl_autoload_register(function ($class) use ($root) {
    $prefix = 'MitinSany\\RouterOS\\';
    if (strpos($class, $prefix) === 0) {
        $path = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

$failures = array();
$methods = 0;
$properties = 0;
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
foreach ($files as $file) {
    if (!$file->isFile() || substr($file->getFilename(), -4) !== '.php') {
        continue;
    }
    $source = file_get_contents($file->getPathname());
    preg_match('/namespace\\s+([^;]+);/', $source, $namespace);
    $class = $namespace[1] . '\\' . substr($file->getFilename(), 0, -4);
    $reflection = new ReflectionClass($class);
    if (!$reflection->getDocComment()) {
        $failures[] = $class . ': missing class PHPDoc';
    }
    foreach ($reflection->getMethods() as $method) {
        if ($method->getDeclaringClass()->getName() !== $class || !$method->isUserDefined()) {
            continue;
        }
        $methods++;
        $label = $class . '::' . $method->getName();
        $doc = $method->getDocComment();
        if (!$doc) {
            $failures[] = $label . ': missing method PHPDoc';
            continue;
        }
        preg_match_all('/@param\\s+(.+?)\\s+(?:&)?(?:\\.\\.\\.)?\\$(\\w+)/', $doc, $matches);
        $actual = array();
        foreach ($method->getParameters() as $parameter) {
            $actual[] = $parameter->getName();
        }
        if ($actual !== $matches[2]) {
            $failures[] = $label . ': @param names/order differ from signature';
        }
        if (!$method->isConstructor() && !preg_match('/@return\\s+\\S+/', $doc)) {
            $failures[] = $label . ': missing @return';
        }
        if (
            method_exists($method, 'getReturnType') && $method->getReturnType()
            && (string) $method->getReturnType() === 'void'
            && !preg_match('/@return\\s+void\\b/', $doc)
        ) {
            $failures[] = $label . ': native void must have @return void';
        }
    }
    foreach ($reflection->getProperties() as $property) {
        if ($property->getDeclaringClass()->getName() !== $class) {
            continue;
        }
        // Backed enum name/value properties are supplied by PHP itself.
        if (
            method_exists($reflection, 'isEnum') && $reflection->isEnum()
            && in_array($property->getName(), array('name', 'value'), true)
        ) {
            continue;
        }
        $properties++;
        $doc = $property->getDocComment();
        if ($doc && preg_match('/@var\\s+\\S+/', $doc)) {
            continue;
        }
        if (method_exists($property, 'isPromoted') && $property->isPromoted()) {
            $constructor = $reflection->getConstructor();
            if (preg_match('/@param\\s+.+?\\s+\\$' . $property->getName() . '\\b/', $constructor->getDocComment())) {
                continue;
            }
        }
        $failures[] = $class . '::$' . $property->getName() . ': missing @var';
    }
}
foreach ($failures as $failure) {
    fwrite(STDERR, $failure . PHP_EOL);
}
if (count($failures)) {
    fwrite(STDERR, 'PHPDoc audit failed: ' . count($failures) . ' issue(s).' . PHP_EOL);
    exit(1);
}
echo 'PHPDoc audit passed: ' . $methods . ' methods, ' . $properties . ' properties.' . PHP_EOL;
