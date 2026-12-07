<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\OwnerHashPasswordCommand;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class OwnerHashPasswordCommandTest extends KernelTestCase
{
    private const string COMMAND = 'app:owner:hash-password';

    private const string PASSWORD = 'a long enough password';

    public function testPrintsOnlyAHashThatVerifies(): void
    {
        $tester = $this->tester();

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $hash = trim($tester->getDisplay());
        self::assertStringNotContainsString(self::PASSWORD, $hash);
        self::assertStringNotContainsString("\n", $hash);
        $hasher = static::getContainer()->get(PasswordHasherFactoryInterface::class)->getPasswordHasher(InMemoryUser::class);
        self::assertTrue($hasher->verify($hash, self::PASSWORD));
        self::assertStringContainsString('Password', $tester->getErrorOutput());
    }

    public function testKeepsLeadingAndTrailingSpaces(): void
    {
        $password = ' padded-secret-1 ';
        $tester = $this->tester(password: $password);

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        $hash = trim($tester->getDisplay());
        $hasher = static::getContainer()->get(PasswordHasherFactoryInterface::class)->getPasswordHasher(InMemoryUser::class);
        self::assertTrue($hasher->verify($hash, $password));
        self::assertFalse($hasher->verify($hash, trim($password)));
    }

    public function testDifferentConfirmationFails(): void
    {
        $tester = $this->tester(confirmation: 'another long password');

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('The two passwords differ.', $tester->getErrorOutput());
    }

    public function testShortPasswordFails(): void
    {
        $tester = $this->tester(password: 'short', confirmation: 'short');

        $exitCode = $tester->execute([], ['capture_stderr_separately' => true]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame('', $tester->getDisplay());
        $minLength = OwnerHashPasswordCommand::MIN_LENGTH;
        self::assertStringContainsString("at least {$minLength} characters", $tester->getErrorOutput());
    }

    public function testNoInputFails(): void
    {
        $tester = $this->tester();

        $exitCode = $tester->execute([], ['interactive' => false, 'capture_stderr_separately' => true]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame('', $tester->getDisplay());
    }

    private function tester(string $password = self::PASSWORD, ?string $confirmation = null): CommandTester
    {
        $kernel = static::bootKernel();
        $application = new Application($kernel);
        $tester = new CommandTester($application->find(self::COMMAND));
        $tester->setInputs([$password, $confirmation ?? $password]);

        return $tester;
    }
}
