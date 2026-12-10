<?php

declare(strict_types=1);

namespace App\Tests;

use App\Exception\HttpException;
use App\Request;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    /** @param array<string, mixed> $query */
    private function withQuery(array $query): Request
    {
        return new Request('GET', '/auctions', $query);
    }

    private function assertBadRequest(callable $call): void
    {
        try {
            $call();
            self::fail('Oczekiwano HttpException 400.');
        } catch (HttpException $e) {
            self::assertSame(400, $e->statusCode());
        }
    }

    public function testPathStripsQueryAndPathWithQueryStripsFragment(): void
    {
        $r = new Request('GET', '/my-bids?status=won#top');
        self::assertSame('/my-bids', $r->path());
        self::assertSame('/my-bids?status=won', $r->pathWithQuery());
        self::assertSame('/', (new Request('GET', ''))->path());
        self::assertSame('//auctions', (new Request('GET', '//auctions'))->path());
    }

    public function testMethodIsUppercasedAndIsPost(): void
    {
        self::assertSame('POST', (new Request('post', '/'))->method());
        self::assertTrue((new Request('post', '/'))->isPost());
        self::assertFalse((new Request('GET', '/'))->isPost());
    }

    public function testQueryIntAcceptsValidAndDefaultsForMissingOrEmpty(): void
    {
        self::assertSame(3, $this->withQuery(['page' => '3'])->queryInt('page', 1, 100));
        self::assertSame(1, $this->withQuery([])->queryInt('page', 1, 100, 1));
        self::assertSame(1, $this->withQuery(['page' => ''])->queryInt('page', 1, 100, 1));
        self::assertNull($this->withQuery([])->queryInt('page', 1, 100));
    }

    public function testQueryIntRejectsBadFormatAndRange(): void
    {
        foreach (['abc', '01', '-1', '1.5', ' 1', '1e3', '0', '101', '99999999999999999999'] as $bad) {
            $this->assertBadRequest(fn () => $this->withQuery(['page' => $bad])->queryInt('page', 1, 100));
        }
        $this->assertBadRequest(fn () => $this->withQuery(['page' => ['1']])->queryInt('page', 1, 100));
    }

    public function testQueryOneOfAndQueryString(): void
    {
        $allowed = ['ending', 'newest'];
        self::assertSame('ending', $this->withQuery(['sort' => 'ending'])->queryOneOf('sort', $allowed));
        self::assertSame('newest', $this->withQuery([])->queryOneOf('sort', $allowed, 'newest'));
        $this->assertBadRequest(fn () => $this->withQuery(['sort' => 'ENDING'])->queryOneOf('sort', $allowed));

        self::assertSame('bmw', $this->withQuery(['brand' => 'bmw'])->queryString('brand', '/\A[a-z]+\z/'));
        $this->assertBadRequest(fn () => $this->withQuery(['brand' => 'b-m'])->queryString('brand', '/\A[a-z]+\z/'));
        $this->assertBadRequest(fn () => $this->withQuery(['brand' => ['a']])->queryString('brand', '/\A[a-z]+\z/'));
    }

    public function testInvalidUtf8InQueryAndPostIsBadRequest(): void
    {
        $bad = "caf\xE9";
        $this->assertBadRequest(fn () => $this->withQuery(['q' => $bad])->query('q'));
        $this->assertBadRequest(fn () => $this->withQuery(['q' => ['ok', ['x' => $bad]]])->query('q'));
        $this->assertBadRequest(fn () => $this->withQuery(['q' => [$bad => 'x']])->query('q'));
        $this->assertBadRequest(fn () => (new Request('POST', '/', [], ['title' => $bad]))->post('title'));
        self::assertSame('Zażółć gęślą jaźń', $this->withQuery(['q' => 'Zażółć gęślą jaźń'])->query('q'));
        // Nieużyty parametr nie blokuje żądania.
        self::assertSame('x', $this->withQuery(['q' => 'x', 'junk' => $bad])->query('q'));
    }

    public function testPostReturnsNullWhenMissing(): void
    {
        $r = new Request('POST', '/', [], ['a' => '1']);
        self::assertSame('1', $r->post('a'));
        self::assertNull($r->post('b'));
    }

    public function testHeaderIsCaseInsensitiveAndCookieMustBeString(): void
    {
        $r = new Request('GET', '/', [], [], ['sid' => 'abc', 'arr' => ['x']], false, ['x-csrf-token' => 'tok']);
        self::assertSame('tok', $r->header('X-CSRF-Token'));
        self::assertNull($r->header('X-Other'));
        self::assertSame('abc', $r->cookie('sid'));
        self::assertNull($r->cookie('arr'));
        self::assertNull($r->cookie('none'));
    }

    public function testJsonBodyParsesObject(): void
    {
        $r = new Request('POST', '/', [], [], [], false, [], '{"amount":1500,"note":"zł"}');
        self::assertSame(['amount' => 1500, 'note' => 'zł'], $r->jsonBody());
        self::assertSame([], (new Request('POST', '/', [], [], [], false, [], '{}'))->jsonBody());
    }

    public function testJsonBodyRejectsEmptyBrokenNonObjectTooBigAndBadUtf8(): void
    {
        $bodies = ['', '{broken', '123', '"text"', '[1,2]', 'null', '{"a":"' . str_repeat('x', 5000) . '"}', "{\"a\":\"\xE9\"}"];
        foreach ($bodies as $body) {
            try {
                (new Request('POST', '/', [], [], [], false, [], $body))->jsonBody();
                self::fail('Oczekiwano 400 dla ciała: ' . substr($body, 0, 20));
            } catch (HttpException $e) {
                self::assertSame(400, $e->statusCode());
                self::assertSame('invalid_json', $e->errorCode());
            }
        }
    }

    public function testClientIpUsesOnlyRemoteAddr(): void
    {
        $r = new Request('GET', '/', [], [], [], false, ['x-forwarded-for' => '6.6.6.6'], '', [], false, '203.0.113.7');
        self::assertSame('203.0.113.7', $r->clientIp());
        self::assertSame('::1', (new Request('GET', '/', remoteAddr: '::1'))->clientIp());
        self::assertSame('0.0.0.0', (new Request('GET', '/', remoteAddr: 'nie-ip'))->clientIp());
        self::assertSame('0.0.0.0', (new Request('GET', '/'))->clientIp());
    }

    public function testMayStartSessionOnlyForGetAndHeadOutsideApi(): void
    {
        self::assertTrue((new Request('GET', '/auctions'))->mayStartSession());
        self::assertTrue((new Request('head', '/'))->mayStartSession());
        self::assertFalse((new Request('POST', '/logout'))->mayStartSession());
        self::assertFalse((new Request('GET', '/api/auctions/1/state'))->mayStartSession());
    }

    public function testFilesAndBodyDiscardedFlags(): void
    {
        $files = ['photos' => ['name' => ['a.jpg']], 'bad' => 'x'];
        $r = new Request('POST', '/', [], [], [], false, [], '', $files, true);
        self::assertSame(['name' => ['a.jpg']], $r->files('photos'));
        self::assertSame([], $r->files('bad'));
        self::assertSame([], $r->files('none'));
        self::assertTrue($r->isBodyDiscarded());
        self::assertFalse((new Request('POST', '/'))->isBodyDiscarded());
        self::assertTrue((new Request('GET', '/', secure: true))->isSecure());
    }
}
