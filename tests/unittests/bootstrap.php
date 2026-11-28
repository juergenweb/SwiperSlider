<?php

declare(strict_types=1);

/*
 * PHPUnit bootstrap for the fast unit tests (phpunit.xml).
 *
 * The module classes extend ProcessWire core classes (SwiperSlide extends Pageimage ...).
 * The unit tests run without a ProcessWire installation: minimal stand-ins for those core
 * classes are loaded from stubs.php (first declaration wins). Tests create objects with
 * ReflectionClass::newInstanceWithoutConstructor() or call static methods, so no
 * constructor of a core class ever runs.
 *
 * Anything that needs a real ProcessWire (database, pages, image variations) belongs into
 * tests/integrationtests (phpunit-integration.xml).
 */
require_once __DIR__ . '/stubs.php';

// Load module classes on demand, so a test only needs the stand-ins of the classes it really uses
spl_autoload_register(function(string $class): void {
    $prefix = 'ProcessWire\\';
    if(strncmp($class, $prefix, strlen($prefix)) !== 0) return;
    $file = dirname(__DIR__, 2) . '/classes/' . substr($class, strlen($prefix)) . '.php';
    if(is_file($file)) require_once $file;
});
require_once __DIR__ . '/SwiperSlideTestCase.php';
