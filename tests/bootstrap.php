<?php

/**
 * Prepares the test run: loads the Composer autoloader (production and Synth\Tests classes).
 */
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

// Refuse the live PostgreSQL server before any test runs; children get the same settings (see the file).
require_once __DIR__ . '/Fixtures/test_database_guard.php';
synthTestDatabaseGuard();
