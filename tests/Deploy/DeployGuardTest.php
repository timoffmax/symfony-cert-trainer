<?php

declare(strict_types=1);

namespace App\Tests\Deploy;

use App\Tests\TempDirectoryTrait;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real bin/deploy in a temporary repository with a local bare origin. Stubs on PATH record every ssh, rsync,
 * scp and docker call; a stub deploy/render-site (the first step after the guard) records that the guard passed and
 * then stops the script, so nothing is built and nothing leaves this machine.
 */
final class DeployGuardTest extends TestCase
{
    use TempDirectoryTrait;

    private const string DEPLOY = __DIR__ . '/../../bin/deploy';

    private const array REMOTE_TOOLS = ['ssh', 'rsync', 'scp', 'docker'];

    private const string RECORDING_STUB = <<<'SH'
        #!/bin/sh
        echo "$(basename "$0") $*" >> "$CALLS"
        exit 1
        SH;

    private const string PASSED_GUARD = 'render-site value';

    private const string GIT_IDENTITY = 'Deploy Guard Test';

    private const string GIT_EMAIL = 'deploy-guard-test@example.invalid';

    private string $directory;

    private string $project;

    private string $callsFile;

    protected function setUp(): void
    {
        $this->directory = $this->createTempDirectory('deploy-guard');
        $this->project = "{$this->directory}/project";
        $this->callsFile = "{$this->directory}/calls";
        mkdir("{$this->directory}/stubs");
        mkdir("{$this->directory}/home");
        mkdir("{$this->project}/bin", recursive: true);
        mkdir("{$this->project}/deploy");
        touch($this->callsFile);

        foreach (self::REMOTE_TOOLS as $tool) {
            $this->writeExecutable("{$this->directory}/stubs/{$tool}", self::RECORDING_STUB);
        }

        copy(self::DEPLOY, "{$this->project}/bin/deploy");
        chmod("{$this->project}/bin/deploy", 0o755);
        $this->writeExecutable("{$this->project}/deploy/render-site", self::RECORDING_STUB);
        file_put_contents("{$this->project}/README.md", "first\n");

        $this->git($this->directory, 'init', '--quiet', '--bare', '--initial-branch=master', 'origin.git');
        $this->git($this->project, 'init', '--quiet', '--initial-branch=master');
        $this->git($this->project, 'remote', 'add', 'origin', "{$this->directory}/origin.git");
        $this->commitAll($this->project, 'first');
        $this->git($this->project, 'push', '--quiet', 'origin', 'master');
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory($this->directory);
    }

    public function testPassesOnACleanMasterThatEqualsOrigin(): void
    {
        $run = $this->runDeploy('--apply');

        self::assertSame([], $this->remoteCalls(), $run['output']);
        self::assertTrue($this->guardPassed(), $run['output']);
        self::assertStringNotContainsString('WARNING', $run['output']);
    }

    public function testRefusesAFeatureBranch(): void
    {
        $this->git($this->project, 'checkout', '--quiet', '-b', 'feature');

        $this->assertRefused('Deploy runs only from master (current: feature)');
    }

    public function testRefusesADirtyTrackedFile(): void
    {
        file_put_contents("{$this->project}/README.md", "changed\n");

        $this->assertRefused('The working tree has uncommitted or untracked files');
    }

    public function testRefusesAnUntrackedFile(): void
    {
        mkdir("{$this->project}/new");
        file_put_contents("{$this->project}/new/file.txt", "new\n");

        $this->assertRefused('The working tree has uncommitted or untracked files');
    }

    public function testRefusesASkipWorktreeFile(): void
    {
        $this->git($this->project, 'update-index', '--skip-worktree', 'README.md');
        file_put_contents("{$this->project}/README.md", "hidden change\n");

        $this->assertRefused('Tracked files are marked assume-unchanged or skip-worktree');
    }

    public function testRefusesAnAssumeUnchangedFile(): void
    {
        $this->git($this->project, 'update-index', '--assume-unchanged', 'README.md');
        file_put_contents("{$this->project}/README.md", "hidden change\n");

        $this->assertRefused('Tracked files are marked assume-unchanged or skip-worktree');
    }

    public function testRefusesAnUnpushedCommit(): void
    {
        file_put_contents("{$this->project}/README.md", "second\n");
        $this->commitAll($this->project, 'second');

        $this->assertRefused('Local master differs from origin/master');
    }

    public function testALocalTagNamedLikeTheRemoteBranchDoesNotHideAnUnpushedCommit(): void
    {
        file_put_contents("{$this->project}/README.md", "second\n");
        $this->commitAll($this->project, 'second');
        $this->git($this->project, 'tag', 'origin/master');

        $this->assertRefused('Local master differs from origin/master');
    }

    public function testAnExportedGitDirDoesNotRedirectTheChecks(): void
    {
        $other = "{$this->directory}/other";
        $this->git($this->directory, 'clone', '--quiet', "{$this->directory}/origin.git", $other);
        $this->git($this->project, 'checkout', '--quiet', '-b', 'feature');

        $this->assertRefused(
            'Deploy runs only from master (current: feature)',
            ['GIT_DIR' => "{$other}/.git", 'GIT_WORK_TREE' => $other],
        );
    }

    public function testTheDryRunWarnsOnAFeatureBranchAndGoesOn(): void
    {
        $this->git($this->project, 'checkout', '--quiet', '-b', 'feature');

        $run = $this->runDeploy();

        self::assertSame([], $this->remoteCalls(), $run['output']);
        self::assertTrue($this->guardPassed(), $run['output']);
        self::assertStringContainsString('WARNING: Deploy runs only from master', $run['output']);
    }

    /**
     * @param array<string, string> $environment
     */
    private function assertRefused(string $message, array $environment = []): void
    {
        $run = $this->runDeploy('--apply', $environment);

        self::assertSame(1, $run['exit'], $run['output']);
        self::assertStringContainsString("ERROR: {$message}", $run['output']);
        self::assertSame([], $this->remoteCalls(), $run['output']);
        self::assertFalse($this->guardPassed(), $run['output']);
    }

    /**
     * @param array<string, string> $environment
     *
     * @return array{exit: int, output: string}
     */
    private function runDeploy(string $argument = '', array $environment = []): array
    {
        $command = ["{$this->project}/bin/deploy"];

        if ('' !== $argument) {
            $command[] = $argument;
        }

        $path = getenv('PATH');
        $environment = [...$this->baseEnvironment(), 'PATH' => "{$this->directory}/stubs:{$path}", ...$environment];

        return $this->runCommand($command, $this->project, $environment);
    }

    private function commitAll(string $directory, string $message): void
    {
        $this->git($directory, 'add', '--all');
        $this->git($directory, 'commit', '--quiet', '--message', $message);
    }

    private function git(string $directory, string ...$arguments): void
    {
        $command = ['git', ...array_values($arguments)];
        $run = $this->runCommand($command, $directory, $this->baseEnvironment());

        self::assertSame(0, $run['exit'], $run['output']);
    }

    /**
     * A fixed environment: no inherited GIT_* variable, no user or system git config, a commit identity.
     *
     * @return array<string, string>
     */
    private function baseEnvironment(): array
    {
        return [
            'PATH' => (string)getenv('PATH'),
            'HOME' => "{$this->directory}/home",
            'CALLS' => $this->callsFile,
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_AUTHOR_NAME' => self::GIT_IDENTITY,
            'GIT_AUTHOR_EMAIL' => self::GIT_EMAIL,
            'GIT_COMMITTER_NAME' => self::GIT_IDENTITY,
            'GIT_COMMITTER_EMAIL' => self::GIT_EMAIL,
        ];
    }

    /**
     * @param list<string> $command
     * @param array<string, string> $environment
     *
     * @return array{exit: int, output: string} output: stdout, then stderr
     */
    private function runCommand(array $command, string $directory, array $environment): array
    {
        $descriptors = [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($command, $descriptors, $pipes, $directory, $environment);
        self::assertIsResource($process);
        $stdout = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return ['exit' => $exit, 'output' => "{$stdout}{$stderr}"];
    }

    /**
     * @return list<string>
     */
    private function remoteCalls(): array
    {
        $calls = $this->calls();

        return array_values(array_filter($calls, $this->isRemoteCall(...)));
    }

    private function isRemoteCall(string $call): bool
    {
        $tool = strtok($call, ' ');

        return in_array($tool, self::REMOTE_TOOLS, strict: true);
    }

    private function guardPassed(): bool
    {
        $calls = $this->calls();
        $passed = array_filter($calls, static fn (string $call): bool => str_starts_with($call, self::PASSED_GUARD));

        return [] !== $passed;
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        $result = file($this->callsFile, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($result);

        return $result;
    }

    private function writeExecutable(string $path, string $content): void
    {
        file_put_contents($path, "{$content}\n");
        chmod($path, 0o755);
    }
}
