<?php
declare(strict_types=1);

namespace PicPakFeeder\Http;

/** PHP-Session mit gehärteten Cookie-Parametern (research.md R5). Startet erst bei Bedarf. */
final class NativeSessionStore implements SessionStore
{
    private bool $started = false;

    private function start(): void
    {
        if ($this->started) {
            return;
        }
        session_name('ppf_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', '7200');
        session_start();
        $this->started = true;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        // Ohne vorhandenes Cookie keine Session starten (Geräte-API bleibt sessionfrei)
        if (!$this->started && !isset($_COOKIE['ppf_session'])) {
            return $default;
        }
        $this->start();
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        $this->start();
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        $this->start();
        session_regenerate_id(true);
    }

    public function destroy(): void
    {
        $this->start();
        $_SESSION = [];
        session_destroy();
        setcookie('ppf_session', '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        $this->started = false;
    }
}
