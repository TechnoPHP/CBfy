<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Mailer\Transport\DebugTransport;
use Cake\Mailer\TransportFactory;
use Cake\TestSuite\ConnectionHelper;
use Migrations\TestSuite\Migrator;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
    Configure::write('App.fullBaseUrl', 'http://localhost');
}

// Tenancy test configuration (Phase 02). Deterministic hosts; per-run keys; in-memory registry cache.
// Relative test URLs resolve to host "localhost", which is the platform host here.
Configure::write('Tenancy.platformHosts', ['localhost']);
Configure::write('Tenancy.platformBaseDomain', 'test.local');
if (!Configure::read('Tenancy.credentialsKey')) {
    Configure::write('Tenancy.credentialsKey', base64_encode(random_bytes(32)));
}
Configure::write('Tenancy.registryPushKeys', 'test-key:' . bin2hex(random_bytes(32)));
Cache::drop('tenant_registry');
Cache::setConfig('tenant_registry', ['className' => ArrayEngine::class, 'duration' => '+10 minutes']);

// Authentication (Phase 03): in-memory rate limits; mail never leaves the process (tests that
// look at mail use Cake's EmailTrait, which swaps in TestEmailTransport); http links.
Cache::drop('rate_limit');
Cache::setConfig('rate_limit', ['className' => ArrayEngine::class, 'duration' => '+1 day']);
TransportFactory::drop('default');
TransportFactory::setConfig('default', ['className' => DebugTransport::class]);
Configure::write('Auth.urlScheme', 'http');

// Store settings (Phase 04): per-run secrets key; no platform bucket unless a test sets one.
Configure::write('StoreSettings.secretsKeyId', 'v1');
Configure::write('StoreSettings.secretsKey', base64_encode(random_bytes(32)));
Configure::write('Storage.s3', ['bucket' => null, 'region' => 'us-east-1', 'cdnUrl' => null, 'key' => null, 'secret' => null]);

// Fixate now to avoid one-second-leap-issues
Chronos::setTestNow(Chronos::now());

// Fixate sessionid early on, as php7.2+
// does not allow the sessionid to be set after stdout
// has been written to.
session_id('cli');

// Connection aliasing needs to happen before migrations are run.
// Otherwise, table objects inside migrations would use the default datasource
ConnectionHelper::addTestAliases();

// Use migrations to build test database schema.
//
// Will rebuild the database if the migration state differs
// from the migration history in files.
//
// If you are not using CakePHP's migrations you can
// hook into your migration tool of choice here or
// load schema from a SQL dump file with
// use Cake\TestSuite\Fixture\SchemaLoader;
// (new SchemaLoader())->loadSqlFiles('./tests/schema.sql', 'test');

(new Migrator())->run();
