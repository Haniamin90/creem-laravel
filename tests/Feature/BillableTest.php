<?php

namespace Creem\Laravel\Tests\Feature;

use Creem\Laravel\CreemClient;
use Creem\Laravel\Tests\TestCase;
use Creem\Laravel\Traits\Billable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;

class BillableTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], '{"items": [{"id": "from_the_api"}]}'),
        ]));
        $stack->push(Middleware::history($this->sent));

        $this->app->make(CreemClient::class)->setHttpClient(new Client(['handler' => $stack]));
    }

    #[DataProvider('searches')]
    public function test_search_only_asks_for_this_customer(string $method, string $path): void
    {
        $result = $this->user('cus_123')->$method(['page_size' => 10, 'customer_id' => 'cus_other']);

        $this->assertSame('from_the_api', $result['items'][0]['id']);

        $uri = $this->sent[0]['request']->getUri();
        parse_str($uri->getQuery(), $query);
        $this->assertStringEndsWith($path, $uri->getPath());
        $this->assertEquals(['page_size' => '10', 'customer_id' => 'cus_123'], $query);
    }

    #[DataProvider('searches')]
    public function test_search_is_empty_without_a_customer_id(string $method): void
    {
        foreach ([null, ''] as $customerId) {
            foreach ([[], ['customer_id' => 'cus_other']] as $params) {
                $result = $this->user($customerId)->$method($params);

                $this->assertSame([], $result['items']);
                $this->assertSame(0, $result['pagination']['total_records']);
            }
        }

        $this->assertSame([], $this->sent, 'Without a customer ID, the API would return the records of every customer.');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function searches(): array
    {
        return [
            'subscriptions' => ['creemSubscriptions', 'v1/subscriptions/search'],
            'transactions' => ['creemTransactions', 'v1/transactions/search'],
        ];
    }

    private function user(?string $customerId): Model
    {
        $user = new class extends Model
        {
            use Billable;
        };

        return $user->forceFill(['email' => 'user@example.com', 'creem_customer_id' => $customerId]);
    }
}
