<?php

namespace Potelo\MultiPayment\Tests\Unit\Gateways;

use Iugu_APIRequest;
use PHPUnit\Framework\TestCase;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use Potelo\MultiPayment\Builders\CustomerBuilder;
use Potelo\MultiPayment\Gateways\IuguGateway;

class IuguGatewayCustomerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Container();
        $app->instance('config', new Repository([
            'multi-payment.gateways.iugu.api_key' => 'test-api-key',
        ]));
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function testCustomerBuilderSendsIdempotencyKeyOnlyAsIuguHeader(): void
    {
        $request = new RecordingCustomerRequest();
        $customer = (new CustomerBuilder(new IuguGateway($request)))
            ->setName('Example Customer')
            ->setEmail('example@example.com')
            ->setIdempotencyKey('customer:123')
            ->create();

        $this->assertSame('POST', $request->method);
        $this->assertSame(\Iugu_Customer::url(), $request->url);
        $this->assertSame(['Idempotency-Key: customer:123'], $request->headers);
        $this->assertArrayNotHasKey('idempotencyKey', $request->data);
        $this->assertArrayNotHasKey('Idempotency-Key', $request->data);
        $this->assertSame('customer-id', $customer->id);
        $this->assertSame('iugu', $customer->gateway);
        $this->assertInstanceOf(\Iugu_Customer::class, $customer->original);
    }

    public function testCustomerBuilderRejectsInvalidHeaderValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CustomerBuilder(new IuguGateway(new RecordingCustomerRequest())))
            ->setIdempotencyKey("customer:123\r\nInjected: value");
    }
}

class RecordingCustomerRequest extends Iugu_APIRequest
{
    public ?string $method = null;
    public ?string $url = null;
    public array $data = [];
    public array $headers = [];

    public function request($method, $url, $data = [], $headers = [])
    {
        $this->method = $method;
        $this->url = $url;
        $this->data = $data;
        $this->headers = $headers;

        return (object) [
            'id' => 'customer-id',
            'created_at' => '2026-01-01T00:00:00Z',
        ];
    }
}
