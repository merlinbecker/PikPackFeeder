<?php
declare(strict_types=1);

namespace PicPakFeeder\Image;

use PicPakFeeder\Util\RandomId;

/**
 * Dateiablage außerhalb des Webroots (research.md R10):
 * originals/<id>, frames/<id>.bin, previews/<id>.png. Dateinamen sind immer zufällige public_ids.
 */
final class ImageStore
{
    public function __construct(private readonly string $baseDir)
    {
    }

    public function saveOriginal(string $id, string $bytes): void
    {
        $this->write($this->path('originals', $id, ''), $bytes);
    }

    public function saveFrame(string $id, string $frame): void
    {
        $this->write($this->path('frames', $id, '.bin'), $frame);
    }

    public function savePreview(string $id, string $png): void
    {
        $this->write($this->path('previews', $id, '.png'), $png);
    }

    public function readOriginal(string $id): string
    {
        return $this->read($this->path('originals', $id, ''));
    }

    public function readFrame(string $id): string
    {
        return $this->read($this->path('frames', $id, '.bin'));
    }

    public function readPreview(string $id): string
    {
        return $this->read($this->path('previews', $id, '.png'));
    }

    /** Original, Frame und Vorschau physisch kopieren (unabhängige Dateien; fehlende werden übersprungen). */
    public function copy(string $fromId, string $toId): void
    {
        foreach ([['originals', ''], ['frames', '.bin'], ['previews', '.png']] as [$dir, $ext]) {
            $from = $this->path($dir, $fromId, $ext);
            if (is_file($from)) {
                $this->write($this->path($dir, $toId, $ext), $this->read($from));
            }
        }
    }

    public function delete(string $id): void
    {
        foreach ([['originals', ''], ['frames', '.bin'], ['previews', '.png']] as [$dir, $ext]) {
            $file = $this->path($dir, $id, $ext);
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function path(string $dir, string $id, string $ext): string
    {
        if (!RandomId::isValid($id)) {
            throw new \InvalidArgumentException('Ungültige Bild-ID');
        }
        return $this->baseDir . '/' . $dir . '/' . $id . $ext;
    }

    private function write(string $file, string $bytes): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException("Verzeichnis nicht anlegbar: $dir");
        }
        $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $file)) {
            @unlink($tmp);
            throw new \RuntimeException('Datei konnte nicht gespeichert werden');
        }
        chmod($file, 0640);
    }

    private function read(string $file): string
    {
        $data = is_file($file) ? file_get_contents($file) : false;
        if ($data === false) {
            throw new \RuntimeException('Datei fehlt: ' . basename($file));
        }
        return $data;
    }
}
