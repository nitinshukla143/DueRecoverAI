<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $name = config('database.default');
        $db = config("database.connections.$name");
        $memory = $name === 'sqlite' && $db['database'] === ':memory:';
        $mysql = $name === 'mysql' && getenv('DUERECOVER_MYSQL_TEST') === '1'
            && $db['database'] === 'duerecover_test' && $db['host'] === '127.0.0.1' && $db['username'] === 'due_test';
        if (! $app->environment('testing') || filled($db['url'] ?? null) || ! ($memory || $mysql)) {
            throw new RuntimeException('Refusing to reset an unapproved test database.');
        }
        Http::preventStrayRequests();
        config(['accounting.workspace' => null, 'services.inbox.postmark' => false, 'services.inbox.workspace' => null, 'mail.default' => 'array', 'billing.admins' => []]);

        return $app;
    }
}
