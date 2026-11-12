<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

/**
 * Minimaler Router: Pfade mit Platzhaltern wie /frames/{id}. Platzhalter matchen [A-Za-z0-9_-]+.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, names: list<string>, handler: callable}> */
    private array $routes = [];

    /** @param callable(Request, array<string, string>): Response $handler */
    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /** @param callable(Request, array<string, string>): Response $handler */
    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /** @param callable(Request, array<string, string>): Response $handler */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $names = [];
        $regex = '';
        // Pfad in Literal-Teile und {platzhalter} zerlegen; Literale werden maskiert
        foreach (preg_split('/(\{[a-z_]+\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $part) {
            if (preg_match('/^\{([a-z_]+)\}$/', $part, $m)) {
                $names[] = $m[1];
                $regex .= '([A-Za-z0-9_-]+)';
            } else {
                $regex .= preg_quote($part, '#');
            }
        }
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '$#',
            'names' => $names,
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $m)) {
                continue;
            }
            if ($route['method'] !== $request->method) {
                $methodMismatch = true;
                continue;
            }
            $params = [];
            foreach ($route['names'] as $i => $name) {
                $params[$name] = $m[$i + 1];
            }
            return ($route['handler'])($request, $params);
        }

        if ($methodMismatch) {
            return Response::text("Methode nicht erlaubt\n", 405);
        }
        return $request->isApi()
            ? Response::json(['error' => 'not_found'], 404)
            : Response::text("Nicht gefunden\n", 404);
    }
}
