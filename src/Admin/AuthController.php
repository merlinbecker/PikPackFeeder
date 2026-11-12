<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Auth\Throttle;
use PicPakFeeder\Http\Csrf;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Http\SessionStore;
use PicPakFeeder\Log;
use PicPakFeeder\View;

final class AuthController
{
    public function __construct(
        private readonly AdminAuth $auth,
        private readonly Throttle $throttle,
        private readonly SessionStore $session,
        private readonly View $view,
        private readonly \DateTimeImmutable $now,
    ) {
    }

    public function showLogin(?string $error = null, int $status = 200): Response
    {
        return Response::html($this->view->render('login', [
            'csrf' => Csrf::token($this->session),
            'error' => $error,
            'flash' => [],
            'loggedIn' => false,
        ]), $status);
    }

    public function login(Request $request): Response
    {
        if (!Csrf::isValid($this->session, $request->input(Csrf::FIELD))) {
            return $this->showLogin('Sitzung abgelaufen, bitte erneut versuchen.', 403);
        }
        if ($this->throttle->isBlocked($request->ip, $this->now)) {
            Log::info('admin login blocked', ['ip' => $request->ip]);
            return $this->showLogin('Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.', 429);
        }

        $userId = $this->auth->verify(trim($request->input('username')), $request->input('password'));
        if ($userId === null) {
            $this->throttle->recordFailure($request->ip, $this->now);
            Log::info('admin login failed', ['ip' => $request->ip]);
            return $this->showLogin('Benutzername oder Passwort falsch.', 401);
        }

        $this->throttle->clear($request->ip);
        AdminAuth::login($this->session, $userId, $this->now);
        Log::info('admin login', ['ip' => $request->ip, 'user' => $userId]);
        return Response::redirect('/');
    }

    public function logout(): Response
    {
        $this->session->destroy();
        return Response::redirect('/login');
    }
}
