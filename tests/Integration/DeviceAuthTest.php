<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Integration;

use PicPakFeeder\Http\Response;

/** T027 – Geräte-Authentisierung, Drosselung, Telemetrie (contracts/device-api.md, FR-007, FR-008). */
final class DeviceAuthTest extends IntegrationTestCase
{
    private const DEVICE_IP = '198.51.100.7';

    /** @return array{public_id: string, key: string} */
    private function setUpFrame(): array
    {
        $this->loginAsAdmin();
        return $this->createFrame('Büro');
    }

    private function deviceRaw(?string $authorization, string $ip = self::DEVICE_IP): Response
    {
        $headers = $authorization === null ? [] : ['Authorization' => $authorization];
        return $this->request('GET', '/api/device/v1/frame', [], $headers, [], $ip);
    }

    /** @return array<string, mixed> */
    private static function fingerprint(Response $r): array
    {
        $headers = $r->headers;
        ksort($headers);
        return ['status' => $r->status, 'headers' => $headers, 'body' => $r->body];
    }

    public function testAllInvalidCausesGiveIdentical401(): void
    {
        $f = $this->setUpFrame();
        $revoked = $this->createFrame('Revoked');
        $this->post('/frames/' . $revoked['public_id'] . '/key/revoke');
        $deleted = $this->createFrame('Deleted');
        $this->post('/frames/' . $deleted['public_id'] . '/delete');

        $cases = [
            'missing' => null,
            'malformed' => 'Bearer not-a-key',
            'wrong scheme' => 'Basic ' . $f['key'],
            'unknown' => 'Bearer ppk_' . str_repeat('A', 43),
            'revoked' => 'Bearer ' . $revoked['key'],
            'deleted frame' => 'Bearer ' . $deleted['key'],
        ];
        $responses = [];
        $i = 0;
        foreach ($cases as $label => $auth) {
            // jede Ursache von eigener IP, damit die Drosselung nicht greift
            $responses[$label] = self::fingerprint($this->deviceRaw($auth, '192.0.2.' . (++$i)));
        }

        $expected = $responses['missing'];
        self::assertSame(401, $expected['status']);
        self::assertSame('{"error":"unauthorized"}', $expected['body']);
        self::assertSame('Bearer', $expected['headers']['WWW-Authenticate']);
        self::assertSame('3600', $expected['headers']['X-Next-Wake-Seconds']);
        self::assertSame('no-store', $expected['headers']['Cache-Control']);
        self::assertSame('application/json', $expected['headers']['Content-Type']);
        foreach ($responses as $label => $fp) {
            self::assertSame($expected, $fp, "401 für '$label' weicht ab");
        }
    }

    public function testRateLimitedAfterFiveFailures(): void
    {
        $f = $this->setUpFrame();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->deviceRaw('Bearer ppk_' . str_repeat('B', 43))->status, "Versuch $i");
        }
        $r = $this->deviceRaw('Bearer ppk_' . str_repeat('B', 43));
        self::assertSame(429, $r->status);
        self::assertSame('{"error":"rate_limited"}', $r->body);
        self::assertSame('3600', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('900', $r->header('Retry-After'));
        self::assertSame('no-store', $r->header('Cache-Control'));

        // Auch ein gültiger Key von dieser IP ist gesperrt; andere IPs nicht
        self::assertSame(429, $this->device($f['key'], [], self::DEVICE_IP)->status);
        self::assertSame(204, $this->device($f['key'], [], '198.51.100.99')->status);

        // Nach 15 Minuten wieder frei
        $this->clock->advance('+16 minutes');
        self::assertSame(204, $this->device($f['key'], [], self::DEVICE_IP)->status);
    }

    public function testFailuresOutsideWindowDoNotCount(): void
    {
        $this->setUpFrame();
        for ($i = 0; $i < 4; $i++) {
            $this->deviceRaw(null);
        }
        $this->clock->advance('+16 minutes');
        for ($i = 0; $i < 4; $i++) {
            self::assertSame(401, $this->deviceRaw(null)->status);
        }
    }

    public function testValidKeyEmptyPlaylistGives204(): void
    {
        $f = $this->setUpFrame();
        $r = $this->device($f['key'], ['X-Battery-mV' => '3712', 'X-Firmware-Version' => '1.2.3-ppf+git.abc']);
        self::assertSame(204, $r->status);
        self::assertSame('', $r->body);
        self::assertSame('900', $r->header('X-Next-Wake-Seconds'));
        self::assertSame('no-store', $r->header('Cache-Control'));
        self::assertNull($r->header('ETag'));

        $row = $this->frameRow('Büro');
        self::assertSame('2026-11-10 09:00:00.000', $row['last_seen_at']);
        self::assertSame(self::DEVICE_IP, $row['last_ip']);
        self::assertSame(3712, (int) $row['battery_mv']);
        self::assertSame('1.2.3-ppf+git.abc', $row['firmware_version']);
        self::assertSame('2026-11-10 09:15:00.000', $row['expected_next_at']);
    }

    public function testInvalidOptionalHeadersAreIgnored(): void
    {
        $f = $this->setUpFrame();
        $this->device($f['key'], ['X-Battery-mV' => '4000', 'X-Firmware-Version' => 'v1']);

        foreach ([
            ['X-Battery-mV' => '10001', 'X-Firmware-Version' => str_repeat('a', 33)],
            ['X-Battery-mV' => '-5', 'X-Firmware-Version' => 'v1 beta'],
            ['X-Battery-mV' => 'abc', 'X-Firmware-Version' => '<script>'],
            ['X-Battery-mV' => '3.7', 'X-Firmware-Version' => ''],
        ] as $headers) {
            $this->clock->advance('+1 minute');
            self::assertSame(204, $this->device($f['key'], $headers)->status);
            $row = $this->frameRow('Büro');
            self::assertSame(4000, (int) $row['battery_mv']);
            self::assertSame('v1', $row['firmware_version']);
            self::assertSame(\PicPakFeeder\Db\Database::ts($this->clock->now()), $row['last_seen_at']);
        }

        // Grenzwerte gültig
        $this->device($f['key'], ['X-Battery-mV' => '10000', 'X-Firmware-Version' => str_repeat('a', 32)]);
        self::assertSame(10000, (int) $this->frameRow('Büro')['battery_mv']);
        self::assertSame(str_repeat('a', 32), $this->frameRow('Büro')['firmware_version']);
        $this->device($f['key'], ['X-Battery-mV' => '0']);
        self::assertSame(0, (int) $this->frameRow('Büro')['battery_mv']);
    }

    public function testOverviewShowsTelemetry(): void
    {
        $f = $this->setUpFrame();
        self::assertStringContainsString('noch nie gemeldet', $this->get('/')->body);
        $this->device($f['key'], ['X-Battery-mV' => '3712', 'X-Firmware-Version' => 'fw-9']);
        $body = $this->get('/')->body;
        self::assertStringContainsString('3,71 V', $body);
        self::assertStringContainsString('10.11.2026 10:00', $body);
        self::assertStringContainsString('in Ordnung', $body);
        self::assertStringContainsString('fw-9', $this->get('/frames/' . $f['public_id'])->body);
    }

    public function testEveryApiResponseHasNoStoreAndWakeHeader(): void
    {
        foreach ([['POST', '/api/device/v1/frame'], ['GET', '/api/device/v1/unknown'], ['GET', '/api/device/v2/frame']] as [$m, $path]) {
            $r = $this->request($m, $path, [], [], [], '192.0.2.77');
            self::assertContains($r->status, [404, 405], $path);
            self::assertSame('no-store', $r->header('Cache-Control'), "$m $path");
            $wake = (int) $r->header('X-Next-Wake-Seconds');
            self::assertGreaterThanOrEqual(60, $wake, "$m $path");
            self::assertLessThanOrEqual(86400, $wake, "$m $path");
        }
    }

    public function testRateLimitLasts15MinutesAfterFifthFailure(): void
    {
        $f = $this->setUpFrame();
        foreach (['09:00', '09:01', '09:02', '09:03', '09:14'] as $t) {
            $this->clock->set("2026-11-10 $t:00");
            self::assertSame(401, $this->deviceRaw(null)->status);
        }
        $this->clock->set('2026-11-10 09:20:00');
        self::assertSame(429, $this->device($f['key'], [], self::DEVICE_IP)->status);
        $this->clock->set('2026-11-10 09:29:01');
        self::assertSame(204, $this->device($f['key'], [], self::DEVICE_IP)->status);
    }

    public function testKeyIsNeverAcceptedFromUrl(): void
    {
        $f = $this->setUpFrame();
        $r = $this->app->handle(
            new \PicPakFeeder\Http\Request('GET', '/api/device/v1/frame', ['key' => $f['key']], [], [], [], '192.0.2.50'),
            $this->session
        );
        self::assertSame(401, $r->status);
    }
}
