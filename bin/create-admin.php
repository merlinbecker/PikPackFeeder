<?php
declare(strict_types=1);

// Legt den (einzigen) Admin an. Nutzung: php85 bin/create-admin.php <benutzername>
// Das Passwort wird verdeckt abgefragt (mindestens 12 Zeichen).

require dirname(__DIR__) . '/src/bootstrap.php';

use PicPakFeeder\Auth\AdminAuth;
use PicPakFeeder\Config;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Db\UserRepository;

$username = trim($argv[1] ?? '');
if (preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username) !== 1) {
    fwrite(STDERR, "Nutzung: php85 bin/create-admin.php <benutzername>  (3–64 Zeichen: A-Z a-z 0-9 . _ -)\n");
    exit(1);
}

$users = new UserRepository(Database::connect(Config::load()));
if ($users->count() > 0) {
    fwrite(STDERR, "Es existiert bereits ein Admin (FR-002: genau ein Nutzer).\n");
    exit(1);
}

function prompt_hidden(string $label): string
{
    fwrite(STDOUT, $label);
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, "\n");
    return $value;
}

$password = prompt_hidden('Passwort: ');
if (mb_strlen($password) < AdminAuth::MIN_PASSWORD_LENGTH) {
    fwrite(STDERR, 'Passwort zu kurz (mindestens ' . AdminAuth::MIN_PASSWORD_LENGTH . " Zeichen).\n");
    exit(1);
}
if (prompt_hidden('Passwort wiederholen: ') !== $password) {
    fwrite(STDERR, "Passwörter stimmen nicht überein.\n");
    exit(1);
}

$users->create($username, AdminAuth::hashPassword($password), new DateTimeImmutable('now', new DateTimeZone('UTC')));
echo "Admin '$username' angelegt.\n";
