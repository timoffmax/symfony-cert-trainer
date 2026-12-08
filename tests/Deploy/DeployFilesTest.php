<?php

declare(strict_types=1);

namespace App\Tests\Deploy;

use App\EventListener\SecurityHeadersListener;
use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeployFilesTest extends TestCase
{
    use TempDirectoryTrait;

    private const string PROJECT = __DIR__ . '/../..';

    private const string DEPLOY = self::PROJECT . '/deploy';

    private const string TEMPLATES = self::DEPLOY . '/templates';

    private const string RENDER = self::DEPLOY . '/render-site';

    private const string SITE_FIXTURE = __DIR__ . '/../Fixtures/deploy/site.env';

    private const string APP_ROOT = '/srv/a@b/cert-trainer';

    private const array UNITS = ['cert-trainer.service', 'cert-trainer-backup.service'];

    private const array RENDERED_FILES = [
        'Caddyfile',
        'cert-trainer.service',
        'cert-trainer-backup.service',
        'cert-trainer-backup.timer',
        'cert-trainer.cron',
    ];

    /** The plan's sandbox, in both service units, with the values of the site fixture. */
    private const array HARDENING = [
        'User=certtrainer',
        'Group=certtrainer',
        'UMask=0077',
        'PrivateTmp=yes',
        'ProtectSystem=strict',
        'ProtectHome=yes',
        'TemporaryFileSystem=/run:ro',
        'ReadWritePaths=' . self::APP_ROOT . '/data',
        'InaccessiblePaths=' . self::APP_ROOT . '/credentials -/srv/other-app /srv/secret',
        'NoNewPrivileges=yes',
        'CapabilityBoundingSet=',
        'PrivateDevices=yes',
        'ProtectKernelModules=yes',
        'ProtectKernelLogs=yes',
        'ProtectClock=yes',
        'ProtectHostname=yes',
        'RestrictAddressFamilies=AF_INET AF_UNIX',
        'RestrictNamespaces=yes',
        'RestrictRealtime=yes',
        'RestrictSUIDSGID=yes',
        'LockPersonality=yes',
        'MemoryDenyWriteExecute=yes',
        'SystemCallArchitectures=native',
        'SystemCallFilter=@system-service',
        'SystemCallFilter=~@privileged @resources connect',
        'SystemCallErrorNumber=EPERM',
        'IPAddressDeny=any',
        'LimitNOFILE=4096',
    ];

    /** Each of them undoes TemporaryFileSystem=/run:ro on systemd 249, or is ignored there. */
    private const array FORBIDDEN = ['ProtectProc', 'ProtectKernelTunables', 'ProtectControlGroups', 'LoadCredentialEncrypted'];

    private const string PINNED_LINUX_X86_64 = '8b542302d404a4d5209bff4e66fd18001c03973f03c28f06dd1f4f0cb5b7233f';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('deploy');
        $render = $this->runRender(['render', self::SITE_FIXTURE, $this->directory]);
        self::assertSame(0, $render['exit'], $render['stderr']);
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function units(): iterable
    {
        foreach (self::UNITS as $unit) {
            yield $unit => [$unit];
        }
    }

    #[DataProvider('units')]
    public function testUnitHasThePlanSandbox(string $unit): void
    {
        $lines = $this->directives($this->rendered($unit));

        foreach (self::HARDENING as $directive) {
            self::assertContains($directive, $lines, "{$unit} lacks {$directive}");
        }
    }

    #[DataProvider('units')]
    public function testUnitAvoidsTheSystemd249Traps(string $unit): void
    {
        $lines = $this->directives(self::TEMPLATES . "/{$unit}");

        foreach ($lines as $line) {
            foreach (self::FORBIDDEN as $key) {
                self::assertStringStartsNotWith("{$key}=", $line, "{$unit} sets {$key}");
            }

            self::assertStringNotContainsString('%d', $line, "{$unit} uses the %d specifier");
        }
    }

    public function testBothUnitsShareTheEnvironmentAndCredentials(): void
    {
        $main = $this->directives($this->rendered('cert-trainer.service'));
        $backup = $this->directives($this->rendered('cert-trainer-backup.service'));

        self::assertSame($this->matching($main, 'Environment='), $this->matching($backup, 'Environment='));
        self::assertSame($this->matching($main, 'LoadCredential='), $this->matching($backup, 'LoadCredential='));
        self::assertCount(1, $this->matching($main, 'LoadCredential='));
        self::assertContains('Environment=DATABASE_URL=sqlite:///' . self::APP_ROOT . '/data/db/cert.sqlite', $main);
    }

    public function testMainUnitRunsTheStartCommandsInOrder(): void
    {
        $lines = $this->directives($this->rendered('cert-trainer.service'));
        $starts = $this->matching($lines, 'ExecStartPre=');
        $root = self::APP_ROOT;
        $console = "{$root}/bin/frankenphp php-cli {$root}/app/bin/console";

        self::assertSame(
            [
                "ExecStartPre=/bin/rm -rf {$root}/data/var/cache/prod",
                "ExecStartPre={$console} cache:warmup",
                "ExecStartPre={$console} app:db:backup --pre-start",
                "ExecStartPre={$console} doctrine:migrations:migrate --no-interaction --allow-no-migration",
                "ExecStartPre=-{$console} app:bank:import --if-changed",
            ],
            $starts,
        );
        self::assertContains('IPAddressAllow=192.0.2.0/24 198.51.100.0/24', $lines);
        self::assertContains('Type=exec', $lines);
        self::assertContains('Description=cert-trainer: Symfony certification trainer (test server, port 8791)', $lines);
    }

    public function testCredentialNamesMatchTheProdEnvFile(): void
    {
        $credentials = $this->matching($this->directives($this->rendered('cert-trainer.service')), 'LoadCredential=');
        $names = array_map(static fn (string $line): string => explode(':', substr($line, strlen('LoadCredential=')))[0], $credentials);
        $envProd = (string)file_get_contents(self::PROJECT . '/.env.prod');

        foreach ($names as $name) {
            self::assertStringContainsString("\${CREDENTIALS_DIRECTORY}/{$name}\n", $envProd);
        }
    }

    public function testCaddyfileServesTheLanAddressOnly(): void
    {
        $caddyfile = (string)file_get_contents($this->rendered('Caddyfile'));

        self::assertStringContainsString("http://:8791 {\n", $caddyfile);
        self::assertStringContainsString("\tbind 192.0.2.10\n", $caddyfile);
        self::assertStringContainsString("\t@outside not remote_ip 192.0.2.0/24 198.51.100.0/24\n\trespond @outside 403\n", $caddyfile);
        self::assertStringContainsString("\tadmin off\n", $caddyfile);
        self::assertStringContainsString("\tauto_https off\n", $caddyfile);
        self::assertStringContainsString('root * ' . self::APP_ROOT . '/app/public', $caddyfile);
    }

    public function testCaddyfileSetsTheSecurityHeadersOfTheAppOnlyWhenMissing(): void
    {
        $caddyfile = (string)file_get_contents($this->rendered('Caddyfile'));

        foreach (SecurityHeadersListener::HEADERS as $name => $value) {
            $line = (str_contains($value, ' ')) ? "\t\t?{$name} \"{$value}\"\n" : "\t\t?{$name} {$value}\n";
            self::assertStringContainsString($line, $caddyfile);
        }
    }

    public function testRenderWritesTheProdTrustedHosts(): void
    {
        $envProdLocal = (string)file_get_contents("{$this->directory}/.env.prod.local");

        self::assertStringEndsWith("\nTRUSTED_HOSTS='^(192\\.0\\.2\\.10|trainer\\.test)$'\n", $envProdLocal);
        self::assertStringNotContainsString("\nTRUSTED_HOSTS=", (string)file_get_contents(self::PROJECT . '/.env.prod'));
    }

    public function testRenderWritesTheSiteTimezone(): void
    {
        $envProdLocal = (string)file_get_contents("{$this->directory}/.env.prod.local");

        self::assertStringContainsString("\nAPP_TIMEZONE=Europe/Berlin\n", $envProdLocal);
    }

    public function testEmptyTimezoneKeepsTheDefault(): void
    {
        $fixture = (string)file_get_contents(self::SITE_FIXTURE);
        $siteFile = "{$this->directory}/utc-site.env";
        file_put_contents($siteFile, str_replace('APP_TIMEZONE=Europe/Berlin', 'APP_TIMEZONE=', $fixture));
        $output = "{$this->directory}/utc-build";
        $render = $this->runRender(['render', $siteFile, $output]);

        self::assertSame(0, $render['exit'], $render['stderr']);
        self::assertStringNotContainsString('APP_TIMEZONE', (string)file_get_contents("{$output}/.env.prod.local"));
    }

    public function testCronKeepsTheUserForTheServer(): void
    {
        $cron = $this->directives($this->rendered('cert-trainer.cron'));
        $script = self::APP_ROOT . '/app/deploy/ensure-running';

        self::assertCount(2, $cron);
        self::assertStringStartsWith('@reboot @CRON_USER@ for i in ', $cron[0]);
        self::assertSame("*/15 * * * * @CRON_USER@ [ -x {$script} ] && {$script}", $cron[1]);
    }

    public function testRenderedFilesKeepNoOtherPlaceholder(): void
    {
        foreach (self::RENDERED_FILES as $name) {
            $text = (string)file_get_contents($this->rendered($name));
            $rest = str_replace('@CRON_USER@', '', $text);

            self::assertDoesNotMatchRegularExpression('/@[A-Z_]+@/', $rest, $name);
        }
    }

    public function testTemplatesHoldNoSiteValue(): void
    {
        foreach (self::RENDERED_FILES as $name) {
            $text = (string)file_get_contents(self::TEMPLATES . "/{$name}");

            self::assertDoesNotMatchRegularExpression('/\b\d{1,3}(\.\d{1,3}){3}\b/', $text, "{$name} holds an IPv4 address");
            self::assertStringContainsString('@APP_ROOT@', $text, $name);
        }
    }

    public function testExampleSiteFileRenders(): void
    {
        $output = $this->createTempDirectory('deploy-example');
        $render = $this->runRender(['render', self::DEPLOY . '/site.env.example', $output]);
        $isRendered = is_file("{$output}/deploy/cert-trainer.service");
        $this->removeTempDirectory($output);

        self::assertSame(0, $render['exit'], $render['stderr']);
        self::assertTrue($isRendered);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badSiteLines(): iterable
    {
        yield 'port too high' => ['PORT=8791', 'PORT=70000'];
        yield 'space in app root' => ['APP_ROOT=/srv/a@b/cert-trainer', 'APP_ROOT=/srv/cert trainer'];
        yield 'dots in app root' => ['APP_ROOT=/srv/a@b/cert-trainer', 'APP_ROOT=/srv/../etc'];
        yield 'relative app root' => ['APP_ROOT=/srv/a@b/cert-trainer', 'APP_ROOT=srv/cert-trainer'];
        yield 'host name as bind address' => ['BIND_ADDRESS=192.0.2.10', 'BIND_ADDRESS=trainer.test'];
        yield 'no prefix length' => ['LAN_CIDR=192.0.2.0/24 198.51.100.0/24', 'LAN_CIDR=192.0.2.0'];
        yield 'quote in trusted hosts' => ["TRUSTED_HOSTS='^(192\\.0\\.2\\.10|trainer\\.test)$'", "TRUSTED_HOSTS=a'b"];
        yield 'relative extra path' => ['EXTRA_INACCESSIBLE_PATHS=-/srv/other-app /srv/secret', 'EXTRA_INACCESSIBLE_PATHS=other'];
        yield 'quote in time zone' => ['APP_TIMEZONE=Europe/Berlin', "APP_TIMEZONE=Europe/Ber'lin"];
        yield 'unknown arch' => ['SERVER_ARCH=aarch64', 'SERVER_ARCH=i386'];
        yield 'unknown key' => ['SERVER_ARCH=aarch64', "SERVER_ARCH=aarch64\nEXTRA_KEY=1"];
        yield 'repeated key' => ['PORT=8791', "PORT=8791\nPORT=8792"];
        yield 'missing key' => ["PORT=8791\n", ''];
    }

    #[DataProvider('badSiteLines')]
    public function testRenderRefusesABadSiteFile(string $line, string $replacement): void
    {
        $fixture = (string)file_get_contents(self::SITE_FIXTURE);
        $site = str_replace($line, $replacement, $fixture);
        $siteFile = "{$this->directory}/bad-site.env";
        file_put_contents($siteFile, $site);
        $output = "{$this->directory}/bad-build";
        $render = $this->runRender(['render', $siteFile, $output]);

        self::assertNotSame($fixture, $site);
        self::assertNotSame(0, $render['exit']);
        self::assertFileDoesNotExist("{$output}/deploy/cert-trainer.service");
    }

    public function testValuePrintsOneCheckedValue(): void
    {
        $value = $this->runRender(['value', self::SITE_FIXTURE, 'DEPLOY_HOST']);

        self::assertSame(0, $value['exit'], $value['stderr']);
        self::assertSame("test-server\n", $value['stdout']);
    }

    public function testPhpIniTurnsBothJitsOff(): void
    {
        $settings = parse_ini_file(self::DEPLOY . '/php.d/app.ini', scanner_mode: INI_SCANNER_RAW);
        self::assertIsArray($settings);

        self::assertSame('disable', $settings['opcache.jit']);
        self::assertSame('0', $settings['opcache.jit_buffer_size']);
        self::assertSame('0', $settings['pcre.jit']);
        self::assertSame('0', $settings['opcache.validate_timestamps']);
        self::assertSame('0', $settings['expose_php']);
        self::assertSame('0', $settings['allow_url_fopen']);
        self::assertSame('UTC', $settings['date.timezone']);
    }

    public function testBinaryChecksumsArePinned(): void
    {
        $lines = file(self::DEPLOY . '/frankenphp.sha256sums', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        $assets = [];

        foreach ($lines as $line) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}  frankenphp-[a-z0-9_-]+$/', $line);
            [$sum, $asset] = explode('  ', $line);
            $assets[$asset] = $sum;
        }

        self::assertSame(['frankenphp-linux-aarch64', 'frankenphp-linux-x86_64', 'frankenphp-mac-arm64'], array_keys($assets));
        self::assertSame(self::PINNED_LINUX_X86_64, $assets['frankenphp-linux-x86_64']);
    }

    public function testComposerChecksumIsPinned(): void
    {
        $sum = (string)file_get_contents(self::PROJECT . '/tools/composer.sha256sums');

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}  composer-\d+\.\d+\.\d+\.phar\n$/', $sum);
    }

    private function rendered(string $name): string
    {
        return "{$this->directory}/deploy/{$name}";
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function runRender(array $arguments): array
    {
        $command = ['/usr/bin/env', 'bash', self::RENDER, ...$arguments];
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes);
        self::assertIsResource($process);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * @return list<string>
     */
    private function directives(string $file): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return array_values(array_filter($lines, static fn (string $line): bool => ('' !== $line) && ('#' !== $line[0])));
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private function matching(array $lines, string $prefix): array
    {
        return array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, $prefix)));
    }
}
