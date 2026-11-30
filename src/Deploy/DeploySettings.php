<?php
declare(strict_types=1);

namespace PicPakFeeder\Deploy;

/** Pfade für Deploy-Token, Code-Version und Migrationen (Spec 010); in Tests temporäre Pfade. */
final class DeploySettings
{
    public function __construct(
        public readonly string $tokenFile,
        public readonly string $versionFile,
        public readonly string $migrationsDir,
    ) {
    }

    public static function defaults(): self
    {
        return new self(PPF_ROOT . '/storage/deploy-token.json', PPF_ROOT . '/VERSION', PPF_ROOT . '/migrations');
    }

    /** Inhalt von VERSION (Commit-SHA, vom Deploy als letzte Datei hochgeladen) oder null. */
    public function appVersion(): ?string
    {
        if (!is_file($this->versionFile)) {
            return null;
        }
        $v = trim((string) @file_get_contents($this->versionFile, false, null, 0, 100));
        return preg_match('/^[0-9a-f]{7,40}$/', $v) === 1 ? $v : null;
    }
}
