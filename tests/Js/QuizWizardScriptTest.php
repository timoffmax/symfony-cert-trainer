<?php

declare(strict_types=1);

namespace App\Tests\Js;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Runs assets/js/quiz-wizard.js under Node with a fake setup page; skipped when no node binary is on the PATH. */
final class QuizWizardScriptTest extends TestCase
{
    private const string SCRIPT = __DIR__ . '/../../assets/js/quiz-wizard.js';

    private const string HARNESS = __DIR__ . '/quiz-wizard-harness.js';

    private const string LENGTH_ERROR = 'Choose one of the offered lengths.';

    private const array FRESH_SUMMARY = ['mode' => 'training', 'source' => 'all, with 1 certificationy category', 'categories' => null, 'scope' => 'symfony', 'length' => '10 (the default)'];

    protected function setUp(): void
    {
        exec('command -v node', $output, $exitCode);

        if (0 !== $exitCode) {
            self::markTestSkipped('No node binary on the PATH.');
        }
    }

    public function testAFreshPageOpensTheFirstStepAsAWizard(): void
    {
        $state = $this->runScript('fresh', '');

        self::assertTrue($state['wizard']);
        self::assertTrue($state['noValidate']);
        self::assertSame(1, $state['step']);
        self::assertSame(1, $state['current']);
        self::assertSame(['next'], $state['buttons']);
        self::assertNull($state['focused']);
        self::assertSame(0, $state['links']);
        self::assertSame(self::FRESH_SUMMARY, $state['summary']);
        self::assertSame('10', $state['length']);
    }

    public function testAPageWithoutTheWizardFormStaysAsItIs(): void
    {
        $state = $this->runScript('none', '');

        self::assertFalse($state['wizard']);
        self::assertSame(0, $state['step']);
    }

    public function testTheLastSetupOpensAtTheSummaryWithEveryStepDone(): void
    {
        $state = $this->runScript('last', '');

        self::assertSame(4, $state['step']);
        self::assertSame(['back', 'start'], $state['buttons']);
        self::assertSame(['(done)', '(done)', '(done)', ''], $state['states']);
        self::assertSame(3, $state['links']);
        self::assertNull($state['focused']);
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('navigation')]
    public function testNavigationMovesTheStepTheIndicatorAndTheFocus(string $steps, array $expected): void
    {
        $state = $this->runScript('fresh', $steps);
        $actual = array_intersect_key($state, $expected);
        ksort($actual);
        ksort($expected);

        self::assertSame($expected, $actual);
        self::assertSame([], $state['errors']);
        self::assertSame(0, $state['submitted']);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function navigation(): iterable
    {
        yield 'next opens step 2 and focuses its title' => ['next', ['step' => 2, 'current' => 2, 'done' => 1, 'states' => ['(done)', '', '', ''], 'links' => 1, 'focused' => 'heading-2', 'buttons' => ['back', 'next']]];
        yield 'the last step shows Back and Start' => ['next,next,next', ['step' => 4, 'current' => 4, 'done' => 3, 'focused' => 'heading-4', 'buttons' => ['back', 'start']]];
        yield 'back returns and focuses the title' => ['next,next,back', ['step' => 2, 'current' => 2, 'done' => 1, 'focused' => 'heading-2', 'buttons' => ['back', 'next']]];
        yield 'back on the first step stays' => ['back', ['step' => 1, 'focused' => null]];
        yield 'a summary Change link opens its step in return mode' => ['next,next,next,goto-1', ['step' => 1, 'current' => 1, 'focused' => 'heading-1', 'buttons' => ['next'], 'nextLabel' => 'Back to summary']];
        yield 'Next in return mode goes back to the summary' => ['next,next,next,goto-1,check-mode-exam,next', ['step' => 4, 'focused' => 'heading-4', 'nextLabel' => 'Next']];
        yield 'Back ends the return mode' => ['next,next,next,goto-2,back', ['step' => 1, 'nextLabel' => 'Next']];
        yield 'a done indicator item opens its step' => ['next,next,indicator-1', ['step' => 1, 'focused' => 'heading-1', 'nextLabel' => 'Next']];
        yield 'an indicator item of a step not done yet does nothing' => ['indicator-3', ['step' => 1, 'focused' => null]];
        yield 'Enter in a field goes to the next step' => ['enter-mode', ['step' => 2, 'focused' => 'heading-2']];
        yield 'Enter in a field of step 3 goes to step 4' => ['next,next,enter-scope', ['step' => 4, 'focused' => 'heading-4']];
    }

    public function testCertificationySkipsTheScopeStepBothWays(): void
    {
        $forward = $this->runScript('fresh', 'next,check-source-certificationy,next');
        $backward = $this->runScript('fresh', 'next,check-source-certificationy,next,back');

        self::assertSame(4, $forward['step']);
        self::assertSame(['(done)', '(done)', '(not needed)', ''], $forward['states']);
        self::assertSame(2, $forward['links']);
        self::assertNull($this->summary($forward)['scope']);
        self::assertSame('1 ticked', $this->summary($forward)['categories']);
        self::assertSame(2, $backward['step']);
    }

    public function testReturnModeStopsAtAScopeStepTheNewSourceNeedsWhenItHasNoChoice(): void
    {
        $state = $this->runScript('empty', 'check-mode-training,next,check-source-certificationy,next,goto-2,check-source-both,next');

        self::assertSame(3, $state['step']);
        self::assertSame('Back to summary', $state['nextLabel']);
    }

    public function testChoicesStayOnBackAndShowInTheSummary(): void
    {
        $state = $this->runScript('fresh', 'check-mode-exam,next,check-source-both,check-categories[]-symfony:bundles,next,check-scope-mixed,back,back,next,next,next,check-length-20');

        self::assertSame(4, $state['step']);
        self::assertTrue($state['categories']);
        self::assertSame(['mode' => 'exam', 'source' => 'both', 'categories' => '2 ticked', 'scope' => 'mixed', 'length' => '20'], $state['summary']);
    }

    public function testTheDefaultLengthFollowsTheModeAndTheScope(): void
    {
        $exam = $this->runScript('fresh', 'check-mode-exam');
        $mixed = $this->runScript('fresh', 'check-scope-mixed');
        $mixedCertificationy = $this->runScript('fresh', 'check-scope-mixed,check-source-certificationy');

        self::assertSame('75', $exam['length']);
        self::assertSame('75 (the default)', $this->summary($exam)['length']);
        self::assertSame('75', $mixed['length']);
        self::assertSame('10', $mixedCertificationy['length']);
        self::assertSame('10 (the default)', $this->summary($mixedCertificationy)['length']);
        self::assertNull($this->summary($mixedCertificationy)['scope']);
    }

    public function testTheDefaultLengthGoesBackWhenTheSetupDoes(): void
    {
        $state = $this->runScript('fresh', 'check-mode-exam,check-mode-training');

        self::assertSame('10', $state['length']);
    }

    public function testAPickedLengthStaysWhateverTheSetup(): void
    {
        $state = $this->runScript('fresh', 'next,next,next,check-length-20,goto-1,check-mode-exam,next,goto-3,check-scope-mixed,next');

        self::assertSame(4, $state['step']);
        self::assertSame('20', $state['length']);
        self::assertSame('20', $this->summary($state)['length']);
    }

    public function testAPickedDefaultStaysPickedWhenTheSetupChanges(): void
    {
        $state = $this->runScript('fresh', 'check-length-10,check-mode-exam');

        self::assertSame('10', $state['length']);
        self::assertSame('10', $this->summary($state)['length']);
    }

    public function testTheLastSetupLengthFollowsTheDefault(): void
    {
        $state = $this->runScript('last', 'goto-1,check-mode-exam,next');

        self::assertSame('75', $state['length']);
        self::assertSame('75 (the default)', $this->summary($state)['length']);
    }

    public function testALengthRenderedAsPickedStaysWhenTheSetupChanges(): void
    {
        $state = $this->runScript('picked', 'goto-1,check-mode-exam,next');

        self::assertSame('20', $state['length']);
        self::assertSame('20', $this->summary($state)['length']);
    }

    public function testTheCategoriesOpenForASourceThatNeedsThemCloseForAllBanksAndHideForTheSimulator(): void
    {
        $certificationy = $this->runScript('fresh', 'check-source-certificationy');
        $both = $this->runScript('fresh', 'check-source-both');
        $all = $this->runScript('fresh', 'check-source-both,check-source-all');
        $simulator = $this->runScript('fresh', 'check-source-both,check-source-simulator');

        self::assertSame([true, true], [$certificationy['categories'], $certificationy['categoriesOpen']]);
        self::assertSame('1 ticked', $this->summary($certificationy)['categories']);
        self::assertSame([true, true], [$both['categories'], $both['categoriesOpen']]);
        self::assertSame([true, false], [$all['categories'], $all['categoriesOpen']]);
        self::assertSame('(1 ticked)', $all['categoryCount']);
        self::assertFalse($simulator['categories']);
        self::assertNull($this->summary($simulator)['categories']);
        self::assertSame('simulator', $this->summary($simulator)['source']);
    }

    public function testBulkButtonsTickOneTrack(): void
    {
        $all = $this->runScript('fresh', 'tick-symfony-all');
        $none = $this->runScript('fresh', 'tick-symfony-all,tick-symfony-none');
        $current = $this->runScript('fresh', 'tick-symfony-all,tick-symfony-current');

        self::assertSame(['symfony:forms', 'symfony:bundles'], $all['ticked']);
        self::assertSame('(2 ticked)', $all['categoryCount']);
        self::assertSame([], $none['ticked']);
        self::assertSame(['symfony:forms'], $current['ticked']);
    }

    public function testAnExamOfOutdatedCategoriesOnlyWarnsThatNoQuestionMatches(): void
    {
        $state = $this->runScript('fresh', 'check-mode-exam,check-source-certificationy,uncheck-categories[]-symfony:forms,check-categories[]-symfony:bundles');
        $training = $this->runScript('fresh', 'check-source-certificationy,uncheck-categories[]-symfony:forms,check-categories[]-symfony:bundles');

        self::assertIsString($state['poolWarning']);
        self::assertStringStartsWith('No question matches', $state['poolWarning']);
        self::assertSame('At most 2 questions match this setup, so the quiz will be shorter.', $training['poolWarning']);
    }

    public function testThePoolWarningStaysOffWhenTheSimulatorIsIn(): void
    {
        $state = $this->runScript('fresh', 'check-mode-exam,check-source-both,uncheck-categories[]-symfony:forms,check-categories[]-symfony:bundles');

        self::assertNull($state['poolWarning']);
    }

    public function testNextRefusesAStepWithNothingChosenAndFocusesItsFirstChoice(): void
    {
        $state = $this->runScript('empty', 'next');

        self::assertSame(1, $state['step']);
        self::assertSame(['Choose training or exam.'], $state['errors']);
        self::assertSame('mode-training', $state['focused']);
        self::assertSame(2, $state['invalid']);
    }

    public function testAChoiceClearsTheErrorAndNextGoesOn(): void
    {
        $state = $this->runScript('empty', 'next,check-mode-training,next');

        self::assertSame(2, $state['step']);
        self::assertSame([], $state['errors']);
        self::assertSame(0, $state['invalid']);
    }

    public function testNextRefusesNoTickedCategoryForCertificationyAndOpensTheList(): void
    {
        $state = $this->runScript('fresh', 'next,check-source-certificationy,uncheck-categories[]-symfony:forms,next');

        self::assertSame(2, $state['step']);
        self::assertSame(['Tick at least one certificationy category.'], $state['errors']);
        self::assertSame('categories[]-symfony:forms', $state['focused']);
        self::assertTrue($state['categoriesOpen']);
    }

    public function testAllBanksNeedNoTickedCategory(): void
    {
        $state = $this->runScript('fresh', 'next,check-source-certificationy,uncheck-categories[]-symfony:forms,check-source-all,next');

        self::assertSame(3, $state['step']);
        self::assertSame('all', $this->summary($state)['source']);
    }

    public function testEnterBeforeTheLastStepNeverSubmits(): void
    {
        $state = $this->runScript('empty', 'enter-mode');

        self::assertSame(0, $state['submitted']);
        self::assertSame(1, $state['step']);
        self::assertSame(['Choose training or exam.'], $state['errors']);
    }

    public function testEnterOnTheLastStepSubmits(): void
    {
        $state = $this->runScript('fresh', 'next,next,next,enter-length');

        self::assertSame(1, $state['submitted']);
    }

    public function testStartSubmitsACompleteSetup(): void
    {
        $state = $this->runScript('fresh', 'next,next,next,submit');

        self::assertSame(1, $state['submitted']);
        self::assertSame([], $state['errors']);
    }

    public function testAServerErrorOpensItsStepAndFocusesTheError(): void
    {
        $state = $this->runScript('server-error', '');

        self::assertSame(2, $state['step']);
        self::assertSame(2, $state['current']);
        self::assertSame('categories-error', $state['focused']);
        self::assertTrue($state['categories']);
        self::assertTrue($state['categoriesOpen']);
    }

    public function testAServerErrorOfTheCategoriesGoesWhenTheGroupIsValid(): void
    {
        $state = $this->runScript('server-error', 'check-source-certificationy,check-categories[]-symfony:bundles');

        self::assertSame(['setup-error'], $state['serverErrors']);
    }

    public function testTheScriptErrorReplacesTheServerErrorOfTheSameGroup(): void
    {
        $state = $this->runScript('server-error', 'check-mode-training,check-source-certificationy,uncheck-categories[]-symfony:forms,next');

        self::assertSame(['Tick at least one certificationy category.'], $state['errors']);
        self::assertSame(['setup-error'], $state['serverErrors']);
    }

    public function testStartOpensTheFirstStepWithNothingChosenInsteadOfPosting(): void
    {
        $state = $this->runScript('server-error', 'check-source-all,next,check-scope-symfony,next,submit');

        self::assertSame(0, $state['submitted']);
        self::assertSame(1, $state['step']);
        self::assertSame('mode-training', $state['focused']);
        self::assertContains('Choose training or exam.', $this->errors($state));
    }

    public function testAPageWithoutAFirstStepOpensStepOne(): void
    {
        $state = $this->runScript('no-first-step', '');

        self::assertNull($state['firstStepAttribute']);
        self::assertSame(1, $state['step']);
        self::assertNull($state['focused']);
    }

    public function testATimedExamErrorTakesTheFocusAfterTheWizardOpens(): void
    {
        $state = $this->runScript('timed-error', '');

        self::assertTrue($state['wizard']);
        self::assertSame(1, $state['step']);
        self::assertSame('timed-error', $state['focused']);
        self::assertSame(['id' => 'timed-error', 'block' => 'center'], $state['scrolled']);
    }

    public function testAPageWithoutATimedExamErrorScrollsNowhere(): void
    {
        $state = $this->runScript('fresh', '');

        self::assertNull($state['scrolled']);
    }

    public function testAServerLengthErrorOpensTheLastStepWithNoPresetChosenAndGoesOnceOneIs(): void
    {
        $opened = $this->runScript('length-error', '');
        $setupChanged = $this->runScript('length-error', 'goto-1,check-mode-exam,next');
        $picked = $this->runScript('length-error', 'check-length-40');

        self::assertSame(4, $opened['step']);
        self::assertSame('length-error', $opened['focused']);
        self::assertSame(5, $opened['invalid']);
        self::assertNull($opened['length']);
        self::assertSame('Not chosen', $this->summary($opened)['length']);
        self::assertNull($setupChanged['length']);
        self::assertSame(['length-error'], $setupChanged['serverErrors']);
        self::assertSame([], $picked['serverErrors']);
        self::assertSame(0, $picked['invalid']);
        self::assertSame('40', $this->summary($picked)['length']);
    }

    public function testStartRefusesNoChosenLengthAndFocusesTheFirstPreset(): void
    {
        $state = $this->runScript('length-error', 'submit');

        self::assertSame(0, $state['submitted']);
        self::assertSame(4, $state['step']);
        self::assertSame([self::LENGTH_ERROR], $state['errors']);
        self::assertSame([], $state['serverErrors']);
        self::assertSame('length-5', $state['focused']);
    }

    public function testStartPostsAPickedPreset(): void
    {
        $state = $this->runScript('fresh', 'next,next,next,check-length-5,submit');

        self::assertSame(1, $state['submitted']);
        self::assertSame('5', $state['length']);
    }

    /**
     * @return array<string, mixed>
     */
    private function runScript(string $page, string $steps): array
    {
        $arguments = array_map('escapeshellarg', [self::HARNESS, self::SCRIPT, $page, $steps]);
        $joined = implode(' ', $arguments);
        $command = "node {$joined}";
        exec($command, $output, $exitCode);
        self::assertSame(0, $exitCode, implode("\n", $output));

        $decoded = json_decode(implode('', $output), associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $result = [];

        foreach ($decoded as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $state
     *
     * @return array<string, ?string>
     */
    private function summary(array $state): array
    {
        $summary = $state['summary'];
        self::assertIsArray($summary);
        $result = [];

        foreach ($summary as $key => $value) {
            $result[(string)$key] = is_string($value) ? $value : null;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $state
     *
     * @return list<mixed>
     */
    private function errors(array $state): array
    {
        $errors = $state['errors'];
        self::assertIsList($errors);

        return $errors;
    }
}
