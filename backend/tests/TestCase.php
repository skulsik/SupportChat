<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        if (
            getenv('DB_CONNECTION') !== 'sqlite'
            || getenv('DB_DATABASE') !== ':memory:'
        ) {
            throw new RuntimeException(
                'Tests aborted: PHPUnit must use in-memory SQLite.'
            );
        }

        $app = parent::createApplication();

        $config = $app['config'];

        if (
            $config->get('database.default') !== 'sqlite'
            || $config->get('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new RuntimeException(
                'Tests aborted: Laravel database configuration is not isolated SQLite.'
            );
        }

        $connection = $app['db']->connection();

        if (
            $connection->getDriverName() !== 'sqlite'
            || $connection->getDatabaseName() !== ':memory:'
            || $connection->getPdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite'
        ) {
            throw new RuntimeException(
                'Tests aborted: active database connection is not in-memory SQLite.'
            );
        }

        return $app;
    }
}
