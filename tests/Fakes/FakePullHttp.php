<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Fakes;

use PicPakFeeder\Pull\PullHttp;
use PicPakFeeder\Pull\PullHttpResponse;

/** Spec 014: Attrappe einer externen Quelle. Antworten der Reihe nach aus der Warteschlange, sonst 204. */
final class FakePullHttp implements PullHttp
{
    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $requests = [];

    /** @var list<PullHttpResponse|\Throwable> */
    private array $queue = [];

    public function respond(PullHttpResponse|\Throwable ...$responses): void
    {
        foreach ($responses as $r) {
            $this->queue[] = $r;
        }
    }

    public function get(string $url, array $headers): PullHttpResponse
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers];
        $next = array_shift($this->queue) ?? new PullHttpResponse(204);
        if ($next instanceof \Throwable) {
            throw $next;
        }
        return $next;
    }

    /** @return array{url: string, headers: array<string, string>} */
    public function last(): array
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('keine Anfrage an die Quelle');
        }
        return $last;
    }
}
