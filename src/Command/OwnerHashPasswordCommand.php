<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Asks for the owner's password twice and prints only its hash on stdout, ready for the credentials file.
 */
#[AsCommand(
    name: 'app:owner:hash-password',
    description: 'Print the password hash for the OWNER_PASSWORD_HASH_FILE credentials file',
)]
final readonly class OwnerHashPasswordCommand
{
    public const int MIN_LENGTH = 12;

    private const string PROMPT_PASSWORD = 'Password: ';

    private const string PROMPT_CONFIRMATION = 'Password again: ';

    private const string LINE_END_CHARACTERS = "\r\n";

    /**
     * Takes the hasher factory that the firewall uses, so the hash matches the "auto" hasher config.
     *
     * @param PasswordHasherFactoryInterface $hasherFactory
     */
    public function __construct(
        private PasswordHasherFactoryInterface $hasherFactory,
    ) {
    }

    /**
     * Prints the hash on stdout; the prompts and any error go to stderr.
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     *
     * @return int
     */
    public function __invoke(InputInterface $input, OutputInterface $output): int
    {
        $result = Command::FAILURE;
        $errorOutput = $this->errorOutput($output);
        $password = $this->askHidden($input, $errorOutput, self::PROMPT_PASSWORD);
        $confirmation = $this->askHidden($input, $errorOutput, self::PROMPT_CONFIRMATION);
        $problem = $this->passwordProblem($password, $confirmation);

        if (null === $problem) {
            $hasher = $this->hasherFactory->getPasswordHasher(InMemoryUser::class);
            $hash = $hasher->hash($password);
            $output->writeln($hash, OutputInterface::OUTPUT_RAW);
            $result = Command::SUCCESS;
        }

        if (null !== $problem) {
            $errorOutput->writeln("<error>{$problem}</error>");
        }

        return $result;
    }

    /**
     * Returns stderr when the console has one, so that stdout holds only the hash.
     *
     * @param OutputInterface $output
     *
     * @return OutputInterface
     */
    private function errorOutput(OutputInterface $output): OutputInterface
    {
        $result = $output;

        if ($output instanceof ConsoleOutputInterface) {
            $result = $output->getErrorOutput();
        }

        return $result;
    }

    /**
     * Asks a hidden question and keeps the spaces, as the login form does; strips only the line end of piped input.
     * Returns an empty string when there is no answer (for example without a terminal).
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @param string $prompt
     *
     * @return string
     */
    private function askHidden(InputInterface $input, OutputInterface $output, string $prompt): string
    {
        $question = new Question($prompt);
        $question->setHidden(hidden: true);
        $question->setTrimmable(trimmable: false);
        $questionHelper = new QuestionHelper();
        $answer = $questionHelper->ask($input, $output, $question);
        $answerText = '';

        if (true === is_string($answer)) {
            $answerText = $answer;
        }

        return rtrim($answerText, self::LINE_END_CHARACTERS);
    }

    /**
     * Returns why the password cannot be used, or null when it can.
     *
     * @param string $password
     * @param string $confirmation
     *
     * @return string|null
     */
    private function passwordProblem(string $password, string $confirmation): ?string
    {
        $length = mb_strlen($password);
        $minLength = self::MIN_LENGTH;

        return match (true) {
            ($minLength > $length) => "The password needs at least {$minLength} characters.",
            ($password !== $confirmation) => 'The two passwords differ.',
            default => null,
        };
    }
}
