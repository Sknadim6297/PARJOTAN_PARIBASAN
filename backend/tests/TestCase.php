<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $config = $app['config'];
        if (! $app->environment('testing') ||
            $config->get('database.default') !== 'mysql' ||
            $config->get('database.connections.mysql.database') !== 'parjotan_paribasan_test' ||
            $config->get('database.connections.mysql.url') ||
            $config->get('session.connection')) {
            throw new RuntimeException('Tests require the isolated MySQL test configuration.');
        }

        $schema = DB::connection()->getPdo()->query('SELECT DATABASE()')->fetchColumn();
        if ($schema !== 'parjotan_paribasan_test') {
            throw new RuntimeException('Refusing to run tests outside parjotan_paribasan_test.');
        }

        return $app;
    }
}
