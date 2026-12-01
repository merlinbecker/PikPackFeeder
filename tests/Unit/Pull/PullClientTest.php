<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit\Pull;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Pull\PullClient;
use PicPakFeeder\Pull\PullHttpResponse;
use PicPakFeeder\Pull\PullResult;
use PicPakFeeder\Tests\Fakes\FakePullHttp;

/** Spec 014: Vertrag picpak-pull v1 – Anfrage und Auswertung der Antwort. */
final class PullClientTest extends TestCase
{
    private const URL = 'https://example.org/geraet/v1/picpak/bild';
    private const KEY = 'pkd_beispiel0123456789';

    public function testRequestHeaders(): void
    {
        $http = new FakePullHttp();
        $eta = new \DateTimeImmutable('2026-12-02 14:35:00', new \DateTimeZone('Europe/Berlin'));
        (new PullClient($http))->fetch(self::URL, self::KEY, 'abc123', $eta);
        $req = $http->last();
        self::assertSame(self::URL, $req['url']);
        self::assertSame('Bearer ' . self::KEY, $req['headers']['Authorization']);
        self::assertSame('"abc123"', $req['headers']['If-None-Match']);
        self::assertSame('2026-12-02T13:35:00Z', $req['headers']['X-Next-Poll-Eta']);
        self::assertSame('PicPakFeeder/1', $req['headers']['User-Agent']);
        self::assertStringNotContainsString(self::KEY, $req['url']);
    }

    public function testOptionalHeadersOmitted(): void
    {
        $http = new FakePullHttp();
        (new PullClient($http))->fetch(self::URL, self::KEY, null, null);
        self::assertArrayNotHasKey('If-None-Match', $http->last()['headers']);
        self::assertArrayNotHasKey('X-Next-Poll-Eta', $http->last()['headers']);
    }

    /** @return iterable<string, array{PullHttpResponse, string}> */
    public static function statusCases(): iterable
    {
        yield '200' => [new PullHttpResponse(200, ['etag' => '"e1"'], 'png'), '200'];
        yield '304' => [new PullHttpResponse(304, ['etag' => '"e1"']), '304'];
        yield '204' => [new PullHttpResponse(204), '204'];
        yield '401' => [new PullHttpResponse(401, ['www-authenticate' => 'Bearer'], '{"error":"unauthorized"}'), '401'];
        yield '404' => [new PullHttpResponse(404), '404'];
        yield '429' => [new PullHttpResponse(429, ['retry-after' => '120']), '429'];
        yield '500' => [new PullHttpResponse(500), '500'];
        yield '503' => [new PullHttpResponse(503), '503'];
        yield '302' => [new PullHttpResponse(302, ['location' => 'https://example.net/']), 'redirect'];
        yield '418' => [new PullHttpResponse(418), 'bad_status'];
        yield '201' => [new PullHttpResponse(201), 'bad_status'];
        yield 'timeout' => [PullHttpResponse::failed('timeout'), 'timeout'];
        yield 'network' => [PullHttpResponse::failed('network'), 'network'];
        yield 'too_large' => [PullHttpResponse::failed('too_large'), 'too_large'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statusCases')]
    public function testStatusMapping(PullHttpResponse $response, string $expected): void
    {
        $http = new FakePullHttp();
        $http->respond($response);
        $result = (new PullClient($http))->fetch(self::URL, self::KEY, null, null);
        self::assertSame($expected, $result->status);
        self::assertSame(!in_array($expected, ['200', '204', '304'], true), PullResult::isError($result->status));
    }

    public function testImageAndEtag(): void
    {
        $http = new FakePullHttp();
        $http->respond(new PullHttpResponse(200, ['etag' => 'W/"' . str_repeat('a', 64) . '"'], 'bytes'));
        $r = (new PullClient($http))->fetch(self::URL, self::KEY, null, null);
        self::assertSame('bytes', $r->body);
        self::assertSame(str_repeat('a', 64), $r->etag);
    }

    public function testRetryAfter(): void
    {
        self::assertSame(120, PullClient::parseRetryAfter('120'));
        self::assertSame(60, PullClient::parseRetryAfter('5'));
        self::assertSame(86400, PullClient::parseRetryAfter('999999'));
        self::assertNull(PullClient::parseRetryAfter('Wed, 21 Oct 2026 07:28:00 GMT'));
        self::assertNull(PullClient::parseRetryAfter(null));

        $http = new FakePullHttp();
        $http->respond(new PullHttpResponse(429, ['retry-after' => '300']));
        self::assertSame(300, (new PullClient($http))->fetch(self::URL, self::KEY, null, null)->retryAfterS);
    }

    public function testEtagParsing(): void
    {
        self::assertSame('abc', PullClient::parseEtag('"abc"'));
        self::assertSame('abc', PullClient::parseEtag('abc'));
        self::assertNull(PullClient::parseEtag('"a b"'));
        self::assertNull(PullClient::parseEtag('""'));
        self::assertNull(PullClient::parseEtag('"' . str_repeat('a', 129) . '"'));
        self::assertNull(PullClient::parseEtag(null));
    }

    public function testUrlRules(): void
    {
        self::assertTrue(PullClient::isAllowedUrl(self::URL));
        self::assertTrue(PullClient::isAllowedUrl('https://example.org:8443/bild?x=1'));
        foreach ([
            'http://example.org/bild',
            'ftp://example.org/bild',
            'https://user:pass@example.org/bild',
            'https://example.org/bild#frag',
            'https:///bild',
            'https://example.org/ bild',
            "https://example.org/\nbild",
            '//example.org/bild',
            '',
            'https://example.org/' . str_repeat('a', 2048),
        ] as $url) {
            self::assertFalse(PullClient::isAllowedUrl($url), $url);
        }
    }

    public function testInvalidUrlOrKeyIsNotRequested(): void
    {
        $http = new FakePullHttp();
        $client = new PullClient($http);
        self::assertSame('bad_url', $client->fetch('http://example.org/bild', self::KEY, null, null)->status);
        self::assertSame('key_error', $client->fetch(self::URL, "pkd_a\r\nX-Evil: 1", null, null)->status);
        self::assertSame([], $http->requests);
    }
}
