<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Spec 010 – bin/deploy-ftps.sh (erzeugte lftp-Skripte und Upload-Liste, ohne Verbindung) und deploy.yml
 * (FTPS statt SSH, benötigte Secrets/Variables). Spec 011 – manueller prod-Start mit Bestätigung.
 * Spec 012 – prod automatisch nach dev, Freigabe per Required Reviewer im Environment production.
 */
final class DeployScriptTest extends TestCase
{
    /** @param array<string, string> $env @return array{int, string} */
    private static function runScript(array $env, string ...$args): array
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open nicht verfügbar');
        }
        $cmd = array_merge(['bash', PPF_ROOT . '/bin/deploy-ftps.sh'], $args);
        $base = ['PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, PPF_ROOT, $base + $env);
        self::assertIsResource($proc);
        $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), $out];
    }

    /** @return array<string, string> */
    private static function env(array $override = []): array
    {
        return $override + [
            'FTP_HOST' => 'server.example.com',
            'FTP_USER' => 'ftpuser',
            'FTP_REMOTE_DIR' => '.',
            'PPF_BASE_URL' => 'https://stage.example.org',
            'PPF_VERSION' => '0123456789abcdef0123456789abcdef01234567',
        ];
    }

    /** @return array{files: list<string>, preflight: string, upload: string} */
    private static function printed(): array
    {
        [$code, $out] = self::runScript(self::env(), 'dev', '--print-script');
        self::assertSame(0, $code, $out);
        $parts = preg_split('/^## (Dateien|Vorabprüfung|Upload)$/m', $out);
        self::assertIsArray($parts);
        self::assertCount(4, $parts, $out);
        return [
            'files' => array_values(array_filter(array_map('trim', explode("\n", $parts[1])))),
            'preflight' => $parts[2],
            'upload' => $parts[3],
        ];
    }

    public function testTlsIsForcedAndCertificateVerified(): void
    {
        $p = self::printed();
        foreach ([$p['preflight'], $p['upload']] as $script) {
            foreach ([
                'set ftp:ssl-force true',
                'set ftp:ssl-protect-data true',
                'set ssl:verify-certificate yes',
                'set ssl:check-hostname yes',
                'set cmd:fail-exit true',
                'open --env-password -u ftpuser -p 21 server.example.com',
            ] as $line) {
                self::assertStringContainsString($line, $script);
            }
            self::assertStringNotContainsString('verify-certificate no', $script);
        }
    }

    /** Spec 015: PULL_SECRET wird als config/pull_secret.php hochgeladen, der Wert erscheint nie in der Ausgabe. */
    public function testPullSecretUploadedButNeverPrinted(): void
    {
        $secret = str_repeat('a1B2_c3-', 6);
        [$code, $out] = self::runScript(self::env(['PULL_SECRET' => $secret]), 'dev', '--print-script');
        self::assertSame(0, $code, $out);
        self::assertMatchesRegularExpression('#^put \S+/pull_secret\.php -o config/pull_secret\.php$#m', $out);
        self::assertStringNotContainsString($secret, $out);
        [$code, $out] = self::runScript(self::env(), 'dev', '--print-script');
        self::assertSame(0, $code, $out);
        self::assertStringNotContainsString('pull_secret', $out);
    }

    public function testPullSecretWithUnsafeCharactersIsRejected(): void
    {
        $secret = str_repeat("x'", 20);
        [$code, $out] = self::runScript(self::env(['PULL_SECRET' => $secret]), 'dev', '--print-script');
        self::assertNotSame(0, $code);
        self::assertStringContainsString('PULL_SECRET muss', $out);
        self::assertStringNotContainsString($secret, $out);
    }

    public function testUploadListIsAllowlistOnly(): void
    {
        $files = self::printed()['files'];
        foreach (['VERSION', 'src/App.php', 'public/index.php', 'public/.htaccess', 'bin/migrate.php',
                  'config/config.example.php', 'migrations/001_init.sql', 'templates/layout.php'] as $want) {
            self::assertContains($want, $files);
        }
        foreach ($files as $f) {
            self::assertDoesNotMatchRegularExpression(
                '#^(config/config\.php|config/config\.ci\.php|storage/|tests/|docs/|specs/|\.git|\.github/|\.claude/|\.specify/|tools/|README|phpunit\.xml|bin/.*\.sh$)#',
                $f
            );
        }
    }

    public function testDeleteOnlyInsideCodeDirectories(): void
    {
        $upload = self::printed()['upload'];
        preg_match_all('/^mirror .*$/m', $upload, $m);
        self::assertCount(5, $m[0]);
        foreach ($m[0] as $line) {
            self::assertMatchesRegularExpression('# (public|src|templates|migrations|bin)$#', $line);
            self::assertStringNotContainsString('config', $line);
            self::assertStringNotContainsString('storage', $line);
        }
        self::assertStringContainsString('--exclude-glob .well-known/', $upload);
        // VERSION als letzte Datei (Versionsabgleich nach dem Upload)
        self::assertMatchesRegularExpression('#put \S+/VERSION -o VERSION\s+bye\s*$#', $upload);
        self::assertDoesNotMatchRegularExpression('#put \S*config\.php#', $upload);
    }

    public function testPreflightChecksStageBeforeUpload(): void
    {
        $pre = self::printed()['preflight'];
        self::assertStringContainsString('cls -1 config/', $pre);
        self::assertMatchesRegularExpression('#put -O public \S+/ppf-deploy-check-[0-9a-f]{16}\.txt#', $pre);
        self::assertStringNotContainsString('mirror', $pre);
    }

    public function testRejectsDangerousTargets(): void
    {
        foreach (['', '/', '/www/htdocs', '../other', 'a/../b', 'a b', './x'] as $dir) {
            [$code, $out] = self::runScript(self::env(['FTP_REMOTE_DIR' => $dir]), 'dev', '--print-script');
            self::assertNotSame(0, $code, "Zielordner '$dir' wurde akzeptiert");
            self::assertStringContainsString('Abbruch', $out);
        }
        [$code] = self::runScript(self::env(['PPF_BASE_URL' => 'http://stage.example.org']), 'dev', '--print-script');
        self::assertNotSame(0, $code);
        [$code] = self::runScript(self::env(['FTP_HOST' => 'ftp://server.example.com']), 'dev', '--print-script');
        self::assertNotSame(0, $code);
        [$code] = self::runScript(self::env(), 'staging', '--print-script');
        self::assertNotSame(0, $code);
    }

    public function testWorkflowUsesFtpsSecretsAndNoSsh(): void
    {
        $yml = self::workflow();
        self::assertStringNotContainsString('ALLINKL_', $yml);
        self::assertStringNotContainsString('ssh', strtolower(preg_replace('/^\s*#.*$/m', '', $yml) ?? ''));
        foreach (['secrets.FTP_HOST', 'secrets.FTP_USER', 'secrets.FTP_PASSWORD', 'secrets.DEPLOY_TOKEN',
                  'vars.FTP_REMOTE_DIR', 'vars.PPF_BASE_URL', 'vars.FTP_PORT',
                  'bin/deploy-ftps.sh dev', 'bin/deploy-ftps.sh prod', 'bin/deploy-migrate.sh',
                  'environment: production', 'environment: dev'] as $needle) {
            self::assertStringContainsString($needle, $yml);
        }
        // Passwort nie als Kommandozeilenargument
        self::assertDoesNotMatchRegularExpression('/lftp\s+-u/', $yml);
    }

    private static function workflow(): string
    {
        return (string) file_get_contents(PPF_ROOT . '/.github/workflows/deploy.yml');
    }

    /** Text eines Jobs (von "  <name>:" bis zum nächsten Job auf derselben Einrückung). */
    private static function job(string $name): string
    {
        $yml = self::workflow();
        self::assertMatchesRegularExpression('/^  ' . preg_quote($name, '/') . ':$/m', $yml, "Job $name fehlt");
        preg_match('/^  ' . preg_quote($name, '/') . ':\n(.*?)(?=^  [a-z][a-z0-9-]*:$|\z)/ms', $yml, $m);
        return $m[1] ?? '';
    }

    public function testProdAfterDevFromWorkflowRunAndByManualStart(): void
    {
        $resolve = self::job('resolve');
        // Aus workflow_run (CI auf main) dev und prod
        self::assertMatchesRegularExpression('/if \[ "\$EVENT" = "workflow_run" \]; then\s+#[^\n]*\n\s+sha="\$RUN_SHA"; dev=true; prod=true; auto=true/', $resolve);
        // Eingaben für den manuellen Start bleiben
        $yml = self::workflow();
        foreach (['      stage:', '      commit:', '      bestaetigung:', 'options: [dev, prod]'] as $needle) {
            self::assertStringContainsString($needle, $yml);
        }
        self::assertStringContainsString("github.ref == 'refs/heads/main'", $resolve);

        // prod erst nach erfolgreichem dev-Deploy (beim manuellen prod-Start entfällt dev)
        $prod = self::job('deploy-prod');
        self::assertStringContainsString('needs: [resolve, check-prod, deploy-dev]', $prod);
        self::assertStringContainsString("needs.deploy-dev.result == 'success'", $prod);
        self::assertStringContainsString("github.event_name == 'workflow_dispatch' && needs.deploy-dev.result == 'skipped'", $prod);
        self::assertStringContainsString('!cancelled()', $prod);
        self::assertStringNotContainsString('always()', $prod);
    }

    public function testProdChecksOwnerConfirmationAndCommit(): void
    {
        $check = self::job('check-prod');
        self::assertStringNotContainsString('environment:', $check, 'Prüf-Job darf keine Environment-Secrets bekommen');
        foreach (['github.actor', 'github.triggering_actor', 'github.repository_owner', 'inputs.bestaetigung',
                  'prod deployen', '/pulls', 'merge_commit_sha'] as $needle) {
            self::assertStringContainsString($needle, $check);
        }
        $resolve = self::job('resolve');
        self::assertStringContainsString('/compare/', $resolve);
        self::assertStringContainsString('actions/workflows/ci.yml/runs?head_sha=', $resolve);

        // Eigentümer und Bestätigung nur beim manuellen Start; automatischer Lauf nur für den aktuellen main-HEAD
        self::assertMatchesRegularExpression("/name: Gestartet vom Repo-Eigentümer\n\s+if: github.event_name == 'workflow_dispatch'/", $check);
        self::assertMatchesRegularExpression("/name: Bestätigung\n\s+if: github.event_name == 'workflow_dispatch'/", $check);
        self::assertMatchesRegularExpression('/if: github.event_name == \'workflow_run\'\n(?:.*\n){1,8}\s+if \[ "\$SHA" != "\$HEAD_SHA" \]/', $check);

        $prod = self::job('deploy-prod');
        self::assertStringContainsString("github.event_name != 'workflow_dispatch' || github.actor == github.repository_owner", $prod);
        self::assertStringContainsString('environment: production', $prod);
        // main unverändert, bevor ausgecheckt und hochgeladen wird
        $guard = strpos($prod, 'needs.resolve.outputs.head');
        $checkout = strpos($prod, 'actions/checkout');
        self::assertNotFalse($guard);
        self::assertNotFalse($checkout);
        self::assertLessThan($checkout, $guard);
    }

    public function testRequiredReviewerRuleIsChecked(): void
    {
        $check = self::job('check-prod');
        foreach (['repos/$GITHUB_REPOSITORY/environments/production', 'required_reviewers',
                  '.reviewers[0].type == "User"', '.reviewers[0].reviewer.login == $owner',
                  '(.[0].reviewers | length) == 1', 'length == 1 and'] as $needle) {
            self::assertStringContainsString($needle, $check);
        }
        // Erster Schritt, ohne Bedingung (gilt für automatischen und manuellen Lauf)
        self::assertMatchesRegularExpression('/^    steps:\n      - name: Freigaberegel prüfen \(Required Reviewer\)\n        env:/m', $check);
        // Token reicht für die Abfrage: keine Schreibrechte nötig
        $yml = self::workflow();
        self::assertStringContainsString("permissions:\n  contents: read\n  actions: read", $yml);
        self::assertStringNotContainsString(': write', $yml);
    }

    public function testInputsNeverInterpolatedIntoScripts(): void
    {
        // ${{ inputs.* }} und ${{ github.event.* }} nur als env-Werte, nie in run:-Blöcken
        preg_match_all('/^(\s+)run: \|\n((?:\1  .*\n|\s*\n)+)/m', self::workflow(), $m);
        self::assertNotEmpty($m[2]);
        foreach ($m[2] as $script) {
            self::assertStringNotContainsString('${{', $script);
        }
    }
}
