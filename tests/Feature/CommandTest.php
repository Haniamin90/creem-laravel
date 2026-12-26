<?php

namespace Creem\Laravel\Tests\Feature;

use Creem\Laravel\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CommandTest extends TestCase
{
    public function test_webhook_secret_show_with_configured_secret(): void
    {
        $this->artisan('creem:webhook-secret', ['--show' => true])
            ->expectsOutput('Current CREEM webhook secret:')
            ->expectsOutput('test_w..._123')
            ->expectsOutput('(Use --show --plain to display the full secret)')
            ->assertExitCode(0);
    }

    public function test_webhook_secret_show_plain_with_configured_secret(): void
    {
        $this->artisan('creem:webhook-secret', ['--show' => true, '--plain' => true])
            ->expectsOutput('Current CREEM webhook secret:')
            ->expectsOutput('test_webhook_secret_123')
            ->assertExitCode(0);
    }

    public function test_webhook_secret_show_without_configured_secret(): void
    {
        config(['creem.webhook_secret' => '']);

        $this->artisan('creem:webhook-secret', ['--show' => true])
            ->expectsOutput('No CREEM webhook secret is configured.')
            ->assertExitCode(1);
    }

    public function test_webhook_secret_generate_fails_when_existing(): void
    {
        $this->artisan('creem:webhook-secret')
            ->expectsOutput('A CREEM webhook secret already exists.')
            ->assertExitCode(1);
    }

    #[DataProvider('envFiles')]
    public function test_webhook_secret_is_saved_in_env_file(string $before, string $after): void
    {
        config(['creem.webhook_secret' => '']);

        $folder = sys_get_temp_dir().'/creem-'.bin2hex(random_bytes(8));
        mkdir($folder);
        file_put_contents($folder.'/.env', $before);

        $basePath = $this->app->basePath();
        $this->app->setBasePath($folder);

        try {
            $this->artisan('creem:webhook-secret')->assertExitCode(0)->run();
            $saved = file_get_contents($folder.'/.env');
        } finally {
            $this->app->setBasePath($basePath);
            unlink($folder.'/.env');
            rmdir($folder);
        }

        $this->assertSame($after, preg_replace('/whsec_[A-Za-z0-9]{32}/', 'NEW', $saved));
    }

    public static function envFiles(): array
    {
        return [
            'line with an empty value' => [
                "APP_NAME=Shop\nCREEM_WEBHOOK_SECRET=\nAPP_ENV=local\n",
                "APP_NAME=Shop\nCREEM_WEBHOOK_SECRET=NEW\nAPP_ENV=local\n",
            ],
            'no line' => [
                "APP_NAME=Shop\n",
                "APP_NAME=Shop\n\nCREEM_WEBHOOK_SECRET=NEW\n",
            ],
            'only a commented-out line' => [
                "# CREEM_WEBHOOK_SECRET=\n",
                "# CREEM_WEBHOOK_SECRET=\n\nCREEM_WEBHOOK_SECRET=NEW\n",
            ],
            'only a longer name with the same ending' => [
                "MY_CREEM_WEBHOOK_SECRET=keep\n",
                "MY_CREEM_WEBHOOK_SECRET=keep\n\nCREEM_WEBHOOK_SECRET=NEW\n",
            ],
        ];
    }

    public function test_webhook_secret_without_env_file(): void
    {
        config(['creem.webhook_secret' => '']);

        $basePath = $this->app->basePath();
        $this->app->setBasePath(sys_get_temp_dir().'/creem-'.bin2hex(random_bytes(8)));

        try {
            $this->artisan('creem:webhook-secret')
                ->expectsOutput('Failed to write to .env file.')
                ->expectsOutputToContain("CREEM doesn't know this secret")
                ->assertExitCode(1)
                ->run();
        } finally {
            $this->app->setBasePath($basePath);
        }
    }

    public function test_list_products_command_is_registered(): void
    {
        $this->assertTrue(
            $this->app['Illuminate\Contracts\Console\Kernel']
                ->all()['creem:list-products'] !== null
        );
    }

    public function test_webhook_secret_command_is_registered(): void
    {
        $this->assertTrue(
            $this->app['Illuminate\Contracts\Console\Kernel']
                ->all()['creem:webhook-secret'] !== null
        );
    }
}
