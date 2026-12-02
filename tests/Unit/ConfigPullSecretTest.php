<?php
declare(strict_types=1);

namespace PicPakFeeder\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PicPakFeeder\Config;

/** Spec 015: pull_secret aus config/pull_secret.php, wenn config.php keinen echten Wert hat. */
final class ConfigPullSecretTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ppf-secret-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private function secretFile(string $value): string
    {
        $f = $this->dir . '/pull_secret.php';
        file_put_contents($f, "<?php\nreturn " . var_export($value, true) . ";\n");
        return $f;
    }

    public function testFileUsedWhenConfigHasNoSecret(): void
    {
        $f = $this->secretFile(str_repeat('s', 40));
        self::assertSame(str_repeat('s', 40), Config::withPullSecret(['stage' => 'dev'], $f)['pull_secret']);
    }

    public function testPlaceholderCountsAsMissing(): void
    {
        $f = $this->secretFile(str_repeat('s', 40));
        self::assertSame(str_repeat('s', 40), Config::withPullSecret(['pull_secret' => 'PULL_SECRET'], $f)['pull_secret']);
    }

    public function testConfigValueHasPrecedence(): void
    {
        $f = $this->secretFile(str_repeat('s', 40));
        $own = str_repeat('o', 40);
        self::assertSame($own, Config::withPullSecret(['pull_secret' => $own], $f)['pull_secret']);
    }

    public function testWithoutFileNothingChanges(): void
    {
        $values = ['stage' => 'dev'];
        self::assertSame($values, Config::withPullSecret($values, $this->dir . '/fehlt.php'));
    }

    public function testLoadReadsSecretFileNextToConfig(): void
    {
        file_put_contents($this->dir . '/config.php', "<?php\nreturn ['stage' => 'dev'];\n");
        $this->secretFile(str_repeat('z', 32));
        self::assertSame(str_repeat('z', 32), Config::load($this->dir . '/config.php')->get('pull_secret'));
    }
}
