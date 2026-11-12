<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Http\Csrf;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Http\SessionStore;
use PicPakFeeder\View;

/** Gemeinsamer Zustand eines Admin-Requests: Session, View, eingeloggter Nutzer, Uhrzeit. */
final class AdminContext
{
    public function __construct(
        public readonly SessionStore $session,
        public readonly View $view,
        public readonly int $userId,
        public readonly \DateTimeImmutable $now,
    ) {
    }

    public function flash(string $type, string $message): void
    {
        $messages = $this->session->get('flash', []);
        $messages[] = ['type' => $type, 'message' => $message];
        $this->session->set('flash', $messages);
    }

    /** @param array<string, mixed> $vars */
    public function page(string $template, array $vars = [], int $status = 200): Response
    {
        $flash = $this->session->get('flash', []);
        $this->session->remove('flash');
        $html = $this->view->render($template, $vars + [
            'csrf' => Csrf::token($this->session),
            'flash' => is_array($flash) ? $flash : [],
            'loggedIn' => true,
            'now' => $this->now,
        ]);
        return Response::html($html, $status);
    }
}
