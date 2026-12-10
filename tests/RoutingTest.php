<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\HttpException;
use App\Request;
use App\Routing;
use App\Service\Translator;
use App\Tests\Support\FakeController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoutingTest extends TestCase
{
    private Routing $routing;

    protected function setUp(): void
    {
        FakeController::$calls = [];
        $this->routing = new Routing([Translator::class => new Translator(dirname(__DIR__) . '/lang')]);
        $this->routing->get('/', FakeController::class, 'home');
        $this->routing->get('/auctions/new', FakeController::class, 'create');
        $this->routing->get('/auctions/{id}', FakeController::class, 'show');
        $this->routing->post('/auctions/{id}', FakeController::class, 'save');
        $this->routing->get('/brands/{slug}', FakeController::class, 'slug');
    }

    private function dispatch(string $method, string $uri): void
    {
        $this->routing->dispatch(new Request($method, $uri));
    }

    private function assertHttpStatus(int $status, string $method, string $uri): HttpException
    {
        try {
            $this->dispatch($method, $uri);
        } catch (HttpException $e) {
            $this->assertSame($status, $e->statusCode());
            return $e;
        }
        $this->fail("Expected HTTP $status for $method $uri");
    }

    public function testGetStaticRouteCallsAction(): void
    {
        $this->dispatch('GET', '/');
        $this->assertSame('home', FakeController::$calls[0][0]);
    }

    public function testQueryStringDoesNotChangeMatching(): void
    {
        $this->dispatch('GET', '/?brand=bmw');
        $this->assertSame('home', FakeController::$calls[0][0]);
    }

    public function testIdParameterIsPassedAsIntWithRequest(): void
    {
        $this->dispatch('GET', '/auctions/42');
        [$name, $args] = FakeController::$calls[0];
        $this->assertSame('show', $name);
        $this->assertSame(42, $args['id']);
        $this->assertInstanceOf(Request::class, $args['request']);
    }

    public function testPostRouteIsDispatched(): void
    {
        $this->dispatch('POST', '/auctions/7');
        $this->assertSame(['save', ['id' => 7]], FakeController::$calls[0]);
    }

    public function testStaticRouteWinsOverParameterRoute(): void
    {
        $this->dispatch('GET', '/auctions/new');
        $this->assertSame('create', FakeController::$calls[0][0]);
    }

    public function testNonIdParameterStaysString(): void
    {
        $this->dispatch('GET', '/brands/bmw');
        $this->assertSame(['slug', ['slug' => 'bmw']], FakeController::$calls[0]);
    }

    public function testHeadIsServedAsGet(): void
    {
        $this->dispatch('HEAD', '/');
        $this->assertSame('home', FakeController::$calls[0][0]);
    }

    /** @return array<string, array{string}> */
    public static function invalidIds(): array
    {
        return [
            'letters' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-5'],
            'leading zero' => ['007'],
            'decimal' => ['1.5'],
            'above int max' => ['2147483648'],
            'too long' => ['99999999999'],
            'trailing newline' => ["5\n"],
        ];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdGives400(string $id): void
    {
        $e = $this->assertHttpStatus(400, 'GET', '/auctions/' . $id);
        $this->assertSame('invalid_id', $e->errorCode());
        $this->assertSame([], FakeController::$calls);
    }

    public function testMaxIntIdIsAccepted(): void
    {
        $this->dispatch('GET', '/auctions/2147483647');
        $this->assertSame(2147483647, FakeController::$calls[0][1]['id']);
    }

    public function testUnknownRouteGives404(): void
    {
        $this->assertHttpStatus(404, 'GET', '/nope');
        $this->assertHttpStatus(404, 'GET', '/auctions/1/extra');
        $this->assertHttpStatus(404, 'GET', '/auctions/');
    }

    #[DataProvider('otherMethods')]
    public function testUnregisteredMethodGives404(string $method): void
    {
        $this->assertHttpStatus(404, $method, '/auctions/5');
        $this->assertSame([], FakeController::$calls);
    }

    /** @return array<string, array{string}> */
    public static function otherMethods(): array
    {
        return ['PATCH' => ['PATCH'], 'DELETE' => ['DELETE'], 'PUT' => ['PUT'], 'OPTIONS' => ['OPTIONS']];
    }

    public function testRegisteredPatchAndDeleteWork(): void
    {
        $this->routing->patch('/items/{id}', FakeController::class, 'save');
        $this->routing->delete('/items/{id}', FakeController::class, 'save');
        $this->dispatch('PATCH', '/items/3');
        $this->dispatch('DELETE', '/items/4');
        $this->assertSame([3, 4], array_map(static fn(array $c): int => $c[1]['id'], FakeController::$calls));
        $this->assertHttpStatus(404, 'GET', '/items/3');
    }

    public function testMissingActionIsRejectedAtRegistration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->routing->get('/x', FakeController::class, 'doesNotExist');
    }

    public function testNonControllerClassIsRejectedAtRegistration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->routing->get('/x', \stdClass::class, 'foo');
    }
}
