<?php
declare(strict_types=1);

namespace PicPakFeeder\Admin;

use PicPakFeeder\Auth\DeviceKey;
use PicPakFeeder\Auth\UploadKey;
use PicPakFeeder\Db\Database;
use PicPakFeeder\Device\BatteryTrend;
use PicPakFeeder\Db\FrameRepository;
use PicPakFeeder\Db\ImageRepository;
use PicPakFeeder\Db\PlaylistRepository;
use PicPakFeeder\Db\PullSourceRepository;
use PicPakFeeder\Db\ScheduleRepository;
use PicPakFeeder\Db\UploadKeyRepository;
use PicPakFeeder\Http\Request;
use PicPakFeeder\Http\Response;
use PicPakFeeder\Image\ImageStore;
use PicPakFeeder\Image\LiveSlot;
use PicPakFeeder\Log;
use PicPakFeeder\Pull\PullClient;
use PicPakFeeder\Pull\PullSettings;
use PicPakFeeder\Schedule\OverdueCalculator;
use PicPakFeeder\Schedule\ScheduleWindow;

final class FrameController
{
    public const WEEKDAYS = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
    public const SWITCH_INTERVALS = [900 => 'alle 15 Minuten', 3600 => 'stündlich', 21600 => 'alle 6 Stunden', 86400 => 'täglich'];
    public const POLL_INTERVALS = [300 => '5 Minuten', 900 => '15 Minuten', 1800 => '30 Minuten', 3600 => '1 Stunde', 10800 => '3 Stunden'];
    public const SOURCE_KEY_MIN = 8;
    public const SOURCE_KEY_MAX = 512;

    public function __construct(
        private readonly AdminContext $ctx,
        private readonly FrameRepository $frames,
        private readonly ScheduleRepository $schedules,
        private readonly PlaylistRepository $playlists,
        private readonly ImageRepository $images,
        private readonly UploadKeyRepository $uploadKeys,
        private readonly ImageStore $store,
        private readonly PullSourceRepository $pullSources,
        private readonly PullSettings $pull,
    ) {
    }

    public function index(): Response
    {
        $rows = [];
        foreach ($this->frames->listByOwner($this->ctx->userId) as $frame) {
            $current = null;
            $entries = $this->playlists->entriesFor((int) $frame['id']);
            foreach ($entries as $entry) {
                if ((int) $entry['id'] === (int) ($frame['current_entry_id'] ?? 0)) {
                    $current = $entry;
                }
            }
            $live = $frame['mode'] === 'push' ? $this->images->findLiveForFrame((int) $frame['id']) : null;
            $rows[] = [
                'frame' => $frame,
                'live' => $live,
                'status' => OverdueCalculator::status(
                    Database::parseTs($frame['last_seen_at']),
                    Database::parseTs($frame['expected_next_at']),
                    (int) $frame['poll_interval_s'],
                    $this->ctx->now
                ),
                'current' => $current ?? ($entries[0] ?? null),
                'count' => count($entries),
            ];
        }
        return $this->ctx->page('frames/index', ['rows' => $rows]);
    }

    public function create(Request $request): Response
    {
        $name = $this->validName($request->input('name'));
        if ($name === null) {
            $this->ctx->flash('error', 'Name muss 1–64 Zeichen lang sein.');
            return Response::redirect('/');
        }
        if ($this->frames->nameExists($this->ctx->userId, $name)) {
            $this->ctx->flash('error', 'Ein Rahmen mit diesem Namen existiert bereits.');
            return Response::redirect('/');
        }
        $key = DeviceKey::generate();
        $frame = $this->frames->create($this->ctx->userId, $name, $key['hash'], $key['hint'], $this->ctx->now);
        Log::info('frame created', ['frame' => $frame['public_id']]);
        return $this->keyOnce($frame, $key['key']);
    }

    /** @param array<string, string> $p */
    public function show(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $entries = $this->playlists->entriesFor((int) $frame['id']);
        $inPlaylist = array_column($entries, 'image_id');
        $available = array_values(array_filter(
            $this->images->listByOwner($this->ctx->userId),
            static fn (array $img): bool => !in_array($img['id'], $inPlaylist, false)
        ));
        // Spec 007: Verlauf
        $range = $request->query['range'] ?? '7';
        $range = $range === '30' ? 30 : 7;
        $contacts = $this->frames->contactsSince((int) $frame['id'], $this->ctx->now->modify("-$range days"));
        $dayAgo = $this->ctx->now->getTimestamp() - 86400;
        $last24 = array_values(array_filter($contacts, static fn (array $c): bool => $c['at']->getTimestamp() >= $dayAgo));
        $windows = [];
        foreach ($this->schedules->windowsFor((int) $frame['id']) as $w) {
            $windows[$w->weekday] = $w;
        }
        return $this->ctx->page('frames/show', [
            'frame' => $frame,
            'uploadKey' => $this->uploadKeys->activeForFrame((int) $frame['id']),
            'live' => $this->images->findLiveForFrame((int) $frame['id']),
            'pullSource' => $this->pullSources->findForFrame((int) $frame['id']),
            'pullUnavailable' => $this->pull->unavailableReason,
            'entries' => $entries,
            'available' => $available,
            'windows' => $windows,
            'range' => $range,
            'chart' => BatteryChart::svg($contacts, $this->ctx->now, $range, (string) $frame['timezone']),
            'trend' => BatteryTrend::fromContacts($contacts, $this->ctx->now),
            'contacts24' => count($last24),
            'images24' => count(array_filter($last24, static fn (array $c): bool => $c['status'] === 200)),
            'recent' => array_reverse(array_slice($contacts, -10)),
            'status' => OverdueCalculator::status(
                Database::parseTs($frame['last_seen_at']),
                Database::parseTs($frame['expected_next_at']),
                (int) $frame['poll_interval_s'],
                $this->ctx->now
            ),
        ]);
    }

    /** @param array<string, string> $p */
    public function rename(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $name = $this->validName($request->input('name'));
        if ($name === null || $this->frames->nameExists($this->ctx->userId, $name, (int) $frame['id'])) {
            $this->ctx->flash('error', 'Ungültiger oder bereits vergebener Name.');
        } else {
            $this->frames->rename((int) $frame['id'], $name);
            $this->ctx->flash('ok', 'Rahmen umbenannt.');
        }
        return Response::redirect('/frames/' . $frame['public_id']);
    }

    /** @param array<string, string> $p */
    public function delete(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        // Spec 008: Live-Bildplatz (Zeile per CASCADE) samt Dateien entfernen
        $live = $this->images->findLiveForFrame((int) $frame['id']);
        $this->frames->delete((int) $frame['id']);
        if ($live !== null) {
            $this->store->delete((string) $live['public_id']);
        }
        Log::info('frame deleted', ['frame' => $frame['public_id']]);
        $this->ctx->flash('ok', 'Rahmen „' . $frame['name'] . '“ gelöscht.');
        return Response::redirect('/');
    }

    /** @param array<string, string> $p */
    public function regenerateKey(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $key = DeviceKey::generate();
        $this->frames->setKey((int) $frame['id'], $key['hash'], $key['hint'], $this->ctx->now);
        Log::info('frame key regenerated', ['frame' => $frame['public_id']]);
        return $this->keyOnce($frame, $key['key']);
    }

    /** @param array<string, string> $p */
    public function revokeKey(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $this->frames->revokeKey((int) $frame['id']);
        Log::info('frame key revoked', ['frame' => $frame['public_id']]);
        $this->ctx->flash('ok', 'Key widerrufen. Der Rahmen kann sich nicht mehr anmelden.');
        return Response::redirect('/frames/' . $frame['public_id']);
    }

    /** Spec 008: Upload-Schlüssel für die Push-API erzeugen bzw. neu erzeugen (alter wird ungültig). @param array<string, string> $p */
    public function createUploadKey(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $key = UploadKey::generate();
        $this->uploadKeys->create((int) $frame['id'], $key['hash'], $key['hint'], $this->ctx->now);
        Log::info('upload key created', ['frame' => $frame['public_id']]);
        // Host für das curl-Beispiel aus dem Request (keine fest eingetragene Domain)
        $host = (string) $request->header('Host');
        if (preg_match('/^[A-Za-z0-9.-]+(:[0-9]{1,5})?$/', $host) !== 1) {
            $host = '<host>';
        }
        return $this->ctx->page('frames/upload-key-once', ['frame' => $frame, 'key' => $key['key'], 'host' => $host])
            ->withHeader('Cache-Control', 'no-store');
    }

    /** @param array<string, string> $p */
    public function revokeUploadKey(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $this->uploadKeys->revokeAll((int) $frame['id']);
        Log::info('upload key revoked', ['frame' => $frame['public_id']]);
        $this->ctx->flash('ok', 'Upload-Schlüssel widerrufen. Uploads damit werden sofort abgewiesen.');
        return Response::redirect('/frames/' . $frame['public_id'] . '#concierge');
    }

    /** Spec 014: externe Quelle anlegen oder ändern (leerer Schlüssel = alten behalten). @param array<string, string> $p */
    public function saveSource(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $back = Response::redirect('/frames/' . $frame['public_id'] . '#quelle');
        if ($this->pull->box === null) {
            $this->ctx->flash('error', 'Externe Quelle nicht verfügbar: ' . $this->pull->unavailableReason);
            return $back;
        }
        $url = trim($request->input('url'));
        if (!PullClient::isAllowedUrl($url)) {
            $this->ctx->flash('error', 'Bitte eine https-URL ohne Zugangsdaten angeben (höchstens ' . PullClient::MAX_URL_LENGTH . ' Zeichen).');
            return $back;
        }
        $key = trim($request->input('key'));
        $frameId = (int) $frame['id'];
        if ($key === '') {
            if ($this->pullSources->findForFrame($frameId) === null) {
                $this->ctx->flash('error', 'Bitte den Schlüssel der Quelle angeben.');
                return $back;
            }
            $this->pullSources->save($frameId, $url, null, null, $this->ctx->now);
        } else {
            if (preg_match('/^[\x21-\x7E]{' . self::SOURCE_KEY_MIN . ',' . self::SOURCE_KEY_MAX . '}$/', $key) !== 1) {
                $this->ctx->flash('error', 'Der Schlüssel muss ' . self::SOURCE_KEY_MIN . '–' . self::SOURCE_KEY_MAX
                    . ' sichtbare ASCII-Zeichen ohne Leerzeichen haben.');
                return $back;
            }
            $this->pullSources->save($frameId, $url, $this->pull->box->encrypt($key), substr($key, -4), $this->ctx->now);
        }
        Log::info('pull source saved', ['frame' => $frame['public_id'], 'key_changed' => $key !== '']);
        $this->ctx->flash('ok', 'Externe Quelle gespeichert. Der Feeder fragt sie bei jeder Meldung des Rahmens im Modus „Concierge“ ab.');
        return $back;
    }

    /** @param array<string, string> $p */
    public function deleteSource(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $this->pullSources->delete((int) $frame['id']);
        Log::info('pull source deleted', ['frame' => $frame['public_id']]);
        $this->ctx->flash('ok', 'Externe Quelle entfernt. Der Rahmen zeigt weiter das letzte Live-Bild bzw. Uploads der Push-API.');
        return Response::redirect('/frames/' . $frame['public_id'] . '#quelle');
    }

    /**
     * Spec 014: „Quelle testen“ – fragt die Quelle ohne If-None-Match und prüft ein Bild wie beim Abruf. Live-Bildplatz
     * und gespeicherter Abrufstatus bleiben unverändert (Annahme A-007). @param array<string, string> $p
     */
    public function testSource(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $back = Response::redirect('/frames/' . $frame['public_id'] . '#quelle');
        $source = $this->pullSources->findForFrame((int) $frame['id']);
        if ($source === null) {
            $this->ctx->flash('error', 'Keine externe Quelle eingetragen.');
            return $back;
        }
        if ($this->pull->box === null || $this->pull->client === null) {
            $this->ctx->flash('error', 'Externe Quelle nicht verfügbar: ' . $this->pull->unavailableReason);
            return $back;
        }
        $key = $this->pull->box->decrypt((string) $source['key_cipher']);
        if ($key === null) {
            $this->ctx->flash('error', 'Der gespeicherte Schlüssel ist nicht lesbar (pull_secret geändert?). Bitte neu eintragen.');
            return $back;
        }
        $result = $this->pull->client->fetch((string) $source['url'], $key, null, null);
        $etag = $result->etag === null ? '' : ', ETag ' . substr($result->etag, 0, 12) . '…';
        [$ok, $message] = match ($result->status) {
            '200' => LiveSlot::convert((string) $result->body) !== null
                ? [true, 'Quelle antwortet: 200, Bild gültig' . $etag . '.']
                : [false, 'Quelle antwortet: 200, aber das Bild ist ungültig (erwartet PNG in genau 400 × 300 Pixeln, höchstens 2 MB).'],
            '204' => [true, 'Quelle erreichbar (204): Sie hat noch kein Bild.'],
            '304' => [true, 'Quelle antwortet: 304 (unverändert)' . $etag . '.'],
            '401' => [false, 'Die Quelle lehnt den Schlüssel ab (401).'],
            '404' => [false, 'Die Quelle kennt diese URL nicht oder ist abgeschaltet (404).'],
            '429' => [false, 'Die Quelle drosselt (429). Bitte später erneut testen.'],
            'timeout' => [false, 'Keine Antwort innerhalb von 4 Sekunden (Zeitüberschreitung).'],
            'network' => [false, 'Verbindung fehlgeschlagen (Netz, DNS oder TLS-Zertifikat).'],
            'redirect' => [false, 'Die Quelle antwortet mit einer Weiterleitung; Weiterleitungen werden nicht verfolgt.'],
            'too_large' => [false, 'Die Antwort ist größer als 2 MB.'],
            default => [false, 'Die Quelle antwortet mit Status „' . $result->status . '“.'],
        };
        Log::info('pull source tested', ['frame' => $frame['public_id'], 'status' => $result->status]);
        $this->ctx->flash($ok ? 'ok' : 'error', $message);
        return $back;
    }

    /** Spec 008: Modus „Bilder“ (images) oder „Concierge“ (push). @param array<string, string> $p */
    public function setMode(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $back = Response::redirect('/frames/' . $frame['public_id'] . '#concierge');
        $mode = $request->input('mode');
        if (!in_array($mode, ['images', 'push'], true)) {
            $this->ctx->flash('error', 'Ungültiger Modus.');
            return $back;
        }
        $this->frames->setMode((int) $frame['id'], $mode);
        Log::info('frame mode set', ['frame' => $frame['public_id'], 'mode' => $mode]);
        $this->ctx->flash('ok', ($mode === 'push' ? 'Modus „Concierge“' : 'Modus „Bilder“')
            . ' gespeichert. Er gilt ab der nächsten Meldung des Rahmens ('
            . fmt_time(Database::parseTs($frame['expected_next_at']), (string) $frame['timezone']) . ').');
        return $back;
    }

    /** Meldeintervall, Bildwechsel, Zeitzone und Zeitfenster (FR-018, FR-022–FR-026). @param array<string, string> $p */
    public function saveSettings(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $back = Response::redirect('/frames/' . $frame['public_id']);

        $poll = filter_var($request->input('poll_interval_s'), FILTER_VALIDATE_INT);
        $switchMode = $request->input('switch_mode');
        $switchInterval = filter_var($request->input('switch_interval_s'), FILTER_VALIDATE_INT);
        $timezone = $request->input('timezone', 'Europe/Berlin');

        $errors = [];
        if ($poll === false || $poll < 60 || $poll > 86400) {
            $errors[] = 'Meldeintervall muss zwischen 60 Sekunden und 24 Stunden liegen.';
        }
        if (!in_array($switchMode, ['interval', 'manual'], true)) {
            $errors[] = 'Ungültiger Wechselmodus.';
        }
        if ($switchInterval === false || $switchInterval < 60) {
            $errors[] = 'Wechselintervall muss mindestens 60 Sekunden betragen.';
        }
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $errors[] = 'Unbekannte Zeitzone.';
        }

        $windows = [];
        if ($request->input('preset') === 'workdays') {
            foreach ([1, 2, 3, 4, 5] as $day) {
                $windows[] = new ScheduleWindow($day, 7 * 60, 19 * 60);
            }
        } elseif ($request->input('preset') === 'always') {
            $windows = [];
        } else {
            $days = is_array($request->post['days'] ?? null) ? $request->post['days'] : [];
            foreach (self::WEEKDAYS as $day => $label) {
                $d = $days[$day] ?? null;
                if (!is_array($d) || ($d['active'] ?? '') !== '1') {
                    continue;
                }
                $start = self::parseTime((string) ($d['from'] ?? ''), false);
                $end = self::parseTime((string) ($d['to'] ?? ''), true);
                if ($start === null || $end === null || $start === $end) {
                    $errors[] = "Ungültige Uhrzeit für $label.";
                    continue;
                }
                $windows[] = new ScheduleWindow($day, $start, $end);
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->ctx->flash('error', $error);
            }
            return $back;
        }

        $this->frames->updateSettings((int) $frame['id'], (int) $poll, $switchMode, (int) $switchInterval, $timezone);
        $this->schedules->replaceWindows((int) $frame['id'], $windows);
        $this->ctx->flash('ok', 'Einstellungen gespeichert. Sie gelten ab der nächsten Meldung des Rahmens.');
        return $back;
    }

    public const int MAX_PAUSE_DAYS = 60;

    /** Spec 006: Pause bis Datum/Uhrzeit (Feld `until`, datetime-local in Rahmen-Zeitzone). @param array<string, string> $p */
    public function pause(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $back = Response::redirect('/frames/' . $frame['public_id']);
        $tz = new \DateTimeZone((string) $frame['timezone']);
        $until = self::parseLocalDateTime($request->input('until'), $tz);
        $now = $this->ctx->now;
        if ($until === null) {
            $this->ctx->flash('error', 'Bitte Datum und Uhrzeit für das Pausenende angeben.');
            return $back;
        }
        if ($until <= $now) {
            $this->ctx->flash('error', 'Das Pausenende muss in der Zukunft liegen.');
            return $back;
        }
        if ($until > $now->modify('+' . self::MAX_PAUSE_DAYS . ' days')) {
            $this->ctx->flash('error', 'Eine Pause darf höchstens ' . self::MAX_PAUSE_DAYS . ' Tage dauern.');
            return $back;
        }
        $this->frames->setPausedUntil((int) $frame['id'], $until);
        Log::info('frame paused', ['frame' => $frame['public_id'], 'until' => Database::ts($until)]);
        $this->ctx->flash('ok', 'Pausiert bis ' . fmt_time($until, $tz->getName()) . '. Der Rahmen übernimmt das bei seiner nächsten Meldung ('
            . fmt_time(Database::parseTs($frame['expected_next_at']), $tz->getName()) . ').');
        return $back;
    }

    /** @param array<string, string> $p */
    public function clearPause(Request $request, array $p): Response
    {
        $frame = $this->find($p['id']);
        if ($frame === null) {
            return $this->notFound();
        }
        $this->frames->setPausedUntil((int) $frame['id'], null);
        Log::info('frame pause cleared', ['frame' => $frame['public_id']]);
        $this->ctx->flash('ok', 'Pause beendet. Der Rahmen schläft bis zu seiner nächsten vereinbarten Meldung ('
            . fmt_time(Database::parseTs($frame['expected_next_at']), (string) $frame['timezone']) . ') und läuft dann normal weiter.');
        return Response::redirect('/frames/' . $frame['public_id']);
    }

    /** "YYYY-MM-DDTHH:MM" (datetime-local) als Ortszeit der Zone; null bei ungültiger Eingabe. */
    public static function parseLocalDateTime(string $value, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        $value = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return null;
        }
        $format = strlen($value) === 16 ? '!Y-m-d\\TH:i' : '!Y-m-d\\TH:i:s';
        $t = \DateTimeImmutable::createFromFormat($format, $value, $tz);
        $errors = \DateTimeImmutable::getLastErrors();
        if ($t === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }
        return $t;
    }

    /** "HH:MM" -> Minuten; 24:00 nur als Ende erlaubt (1440). */
    public static function parseTime(string $value, bool $isEnd): ?int
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($value), $m)) {
            return null;
        }
        if ((int) $m[2] > 59) {
            return null;
        }
        $minutes = (int) $m[1] * 60 + (int) $m[2];
        if ($isEnd) {
            // 00:00 als Ende bedeutet "bis Mitternacht"
            return $minutes === 0 ? 1440 : ($minutes <= 1440 ? $minutes : null);
        }
        return $minutes < 1440 ? $minutes : null;
    }

    /** @return array<string, mixed>|null */
    private function find(string $publicId): ?array
    {
        return $this->frames->findByPublicId($this->ctx->userId, $publicId);
    }

    /** @param array<string, mixed> $frame */
    private function keyOnce(array $frame, string $key): Response
    {
        return $this->ctx->page('frames/key-once', ['frame' => $frame, 'key' => $key])
            ->withHeader('Cache-Control', 'no-store');
    }

    private function validName(string $raw): ?string
    {
        $name = trim($raw);
        $len = mb_strlen($name);
        return ($len >= 1 && $len <= 64) ? $name : null;
    }

    private function notFound(): Response
    {
        return $this->ctx->page('not-found', [], 404);
    }
}
