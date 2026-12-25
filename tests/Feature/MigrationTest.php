<?php

namespace Creem\Laravel\Tests\Feature;

use Creem\Laravel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class MigrationTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    public function test_migration_runs_and_rolls_back(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
        });

        $options = ['--path' => dirname(__DIR__, 2).'/database/migrations', '--realpath' => true];

        $this->artisan('migrate', $options)->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('users', 'creem_customer_id'));

        $this->artisan('migrate:rollback', $options)->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('users', 'creem_customer_id'));
    }
}
