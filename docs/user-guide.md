# User guide

This guide shows how to practise for the Symfony 8 certification exam with cert-trainer. It is for learners. To
create or manage accounts, see [Accounts](accounts.md).

The app is unofficial. Some answers in the community question banks are wrong or out of date. Examine each doubtful
answer in the Symfony documentation.

## The pages

The header has these links:

- **Dashboard**: your open quiz, if there is one, and the buttons to start a new one.
- **New quiz**: the quiz wizard.
- **Attempts**: all your quizzes, newest first, also the open and abandoned ones. A closed quiz opens its review. An
  open quiz has **Continue**, or **Save result** when its time ended.
- **Questions**: every question, with filters by bank, topic, relevance and fix, and a text search.
- **Stats**: your statistics.
- **Weak**: your weak questions and the drill.

On a narrow screen the links are in the **Menu** list. The account menu holds **Change password**, **Log out** and the
theme buttons.

## Start a quiz

The **New quiz** page is a wizard of four steps. A summary shows before you start.

![The new-quiz wizard summary with the mode, banks, scope and length](images/quiz-setup.png)

1. Select the mode: **Training** or **Exam**.
2. Select the banks. **All banks** is the default. You can also select **Simulator**, **Certificationy** or **Both
   banks**.
3. Select the scope: **Symfony**, **PHP** or **Mixed**. Mixed adds a PHP share, as in the real exam.
4. Select the length: 5, 10, 20, 40 or 75 questions.
5. Examine the summary. Select **Change** next to a line to return to its step. Then **Next** returns to the
   summary.
6. Select **Start**.

Some rules:

- The certificationy bank uses categories instead of the scope. Tick at least one category for **Certificationy** or
  **Both banks**. With **All banks**, you can tick none. The categories that you tick still add their questions.
- With **Certificationy** alone, the wizard skips the scope step.
- The default length is 75 for an exam or a mixed run with the simulator, else 10. Pick another preset to change it.
- The wizard opens at the summary with the setup of your last training or exam quiz: its mode, banks, scope and
  categories. The length is the default length again, because a small question pool can make a run shorter.
- The wizard is one form and one POST. The server checks every value.
- When a step has an error, the wizard opens that step and shows the message. A refused length keeps its error.
- Without JavaScript, the page shows all steps as one form.

Only one quiz is open at a time. A new quiz abandons the open one. The dashboard shows the open quiz with
**Continue** or **Resume**.

## Training, exam and timed exam

- **Training**: the app shows the verdict and the explanation after each answer.
- **Exam**: the app shows the verdicts at the end. Questions that you did not see yet come first. An exam does not
  use legacy and outdated questions.
- **Timed exam**: 75 mixed questions from all banks in 90 minutes. Start it on the dashboard or with the button below
  the wizard.

![A timed exam question with the timer and the question grid](images/exam.png)

In an exam and in a timed exam, tick **Flag for review** to return to a question later. The **All questions** grid
shows each question, its state and its flag. A grid link does not save the page: select **Next**, **Previous** or
**Save** to keep the answer.

In a timed exam:

- The countdown also counts the time while the computer sleeps.
- The server deadline decides. Only the answers that you saved in time count.
- The marks, the explanations and the answer checks show only in the review at the end.

If the time ends while the page is closed, the dashboard shows **Time is up**. Select **Save expired result** to
store the result.

## Answer feedback

After an answer in training, a **Correct** or **Wrong** banner shows. Each answer gets a colour, a symbol and a text:

- your answer, correct;
- your answer, wrong;
- a correct answer that you missed.

![A wrong answer with its marks, the explanation and the AI-checked panel](images/feedback.png)

The same marks show in the review of an exam.

## Explanations

When a bank explains its answer, the explanation shows below the answers. You see it on the feedback page, in the
attempt review and on the question page. When a fix changes the correct answers, the explanation is marked as the
bank's original explanation.

## The "AI-checked" panel

Under the explanation, a panel shows an automatic check of the bank's marked answer. The check was made offline
against the Symfony documentation and the source code. It can be wrong too.

The panel shows:

- a trust value, for example "AI-checked: 92% sure the marked answer is right";
- a bar for the trust value and a band: **High confidence** (80% and up), **Medium confidence** (50% to 79%) or
  **Low confidence** (below 50%);
- a short reason;
- links to the Symfony docs, the PHP manual or the source code.

What the messages mean:

- **"The bank's marked answer looks wrong."**: the check thinks that the bank is wrong. When it finds the right
  answers, it shows their letters. Examine the docs links. An admin can save a fix for the question.
- **"The check could not decide"**: the check is unsure. Read the docs links before you trust the bank.
- **"This check is about the bank's original answer, not your fix."**: an admin's fix overrides the bank's correct
  answers.
- **"outdated"**: the bank changed the question after the check. The app hides the old result, because it could
  mislead.

A timed exam shows the panel only in its review. For the check files and rules, see
[Doc links and answer checks](answer-checks.md).

## Weak questions and drills

A question is weak from its last wrong answer until you answer it right 2 times in a row. Only answers of finished or
expired quizzes count.

1. Open **Weak**.
2. Optional: select a topic. Then select **Filter**.
3. Optional: type the number of questions, from 1 to 200. The default is 20.
4. Select the **Drill** button. It shows the topic and the number of weak questions.

A drill shows the feedback after each answer, as in training. Finish the drill to update the list.

## Statistics

The **Stats** page shows your progress:

- the accuracy per topic, for all time and for the last 30 days, with the trend against the 30 days before;
- each topic by ISO week;
- your timed-exam scores against a pass mark of 70% (not the official pass mark);
- the results per bank and per category;
- single-answer and multiple-answer questions;
- the coverage per topic: how much of each topic you saw.

![The statistics page with the accuracy per topic](images/stats.png)

Only scored answers of finished or expired quizzes count. An unanswered exam question counts as wrong. Each account has
its own statistics. The weeks use the time zone that the server sets.

## Fixes

Some bank answers are wrong. An admin can save a fix on the question page. The fix applies to every user:

- **Disputed**: the question is still asked, but it is not scored.
- **Overridden**: the admin's correct answers grade the question.
- **Excluded**: the question is never asked and is not scored.

A fix grades all past answers again, so your scores and weak questions can change. When the bank changes or drops a
question after a fix, the fix shows under **Needs review** on the **Questions** page. There are two cases:

- **stale**: the bank changed the question after the fix. Until an admin saves the fix again or removes it, the
  bank's answers grade the question, and its answers do not count in the statistics.
- **question retired**: the bank dropped the question. In a bank keyed by text, an edit of the text also retires the
  question and makes a new one (see [Stable keys](question-banks.md#stable-keys)).
  The app never asks a retired question. The fix does not move to the new question by itself. An admin finds the new
  question and saves the fix there again.

Only an admin saves a fix. Other users see the fix without the form. See [Roles](accounts.md#roles).

## Themes

The app has a light and a dark theme. By default it follows the setting of your operating system. To change it,
select **System**, **Light** or **Dark** in the account menu. Before you log in, the buttons are in the header. The
choice stays in this browser only. Without JavaScript, the app follows the system setting and hides the buttons.

## Phone layout

The app works on a phone:

- Below 1024 CSS pixels, the header links move into the **Menu** list. It works without JavaScript.
- Below 640 CSS pixels, wide tables show one card per row.
- During a quiz, a bar at the top shows the question number. In an exam it also has a link to the question grid, and
  in a timed exam the time left.
- The answer buttons stay at the bottom of the screen.

![The quiz on a phone in the dark theme](images/mobile-dark.png)
