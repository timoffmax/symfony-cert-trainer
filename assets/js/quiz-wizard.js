// Quiz setup wizard (form[data-wizard]): shows one step of the setup form at a time, with Back and Next, a step
// indicator and a summary. Without this script the whole form shows and posts as one page. It is still one form and
// one POST: the server checks every value and names the step to open (data-wizard-first-step: the first step with an
// error, else the summary of the user's last setup, else step 1). is-wizard comes last, so a script that fails before
// it leaves the whole form usable. A timed exam that cannot start comes back with its own error below the wizard
// (data-timed-error): after the wizard opens, the focus goes there.
(() => {
    const FORM_SELECTOR = 'form[data-wizard]';
    const STEP_SELECTOR = '[data-wizard-step]';
    const HEADING_SELECTOR = '[data-wizard-heading]';
    const INDICATOR_SELECTOR = '[data-wizard-indicator-item]';
    const INDICATOR_LINK_SELECTOR = '[data-wizard-indicator-link]';
    const INDICATOR_STATE_SELECTOR = '[data-wizard-indicator-state]';
    const BACK_SELECTOR = '[data-wizard-back]';
    const NEXT_SELECTOR = '[data-wizard-next]';
    const START_SELECTOR = '[data-wizard-start]';
    const REQUIRED_SELECTOR = '[data-wizard-required]';
    const GROUP_ERROR_SELECTOR = '[data-wizard-group-error]';
    const SERVER_ERROR_SELECTOR = '[data-wizard-server-error]';
    const CATEGORIES_SELECTOR = '[data-wizard-categories]';
    const CATEGORY_COUNT_SELECTOR = '[data-wizard-category-count]';
    const TICK_SELECTOR = '[data-wizard-tick]';
    const GOTO_SELECTOR = '[data-wizard-goto]';
    const LENGTH_SELECTOR = '[data-wizard-length]';
    const SUMMARY_ROW_SELECTOR = '[data-wizard-summary-row]';
    const SUMMARY_VALUE_SELECTOR = '[data-wizard-summary-value]';
    const POOL_WARNING_SELECTOR = '[data-wizard-pool-warning]';
    const TIMED_ERROR_SELECTOR = '[data-timed-error]';
    const HIDDEN_SELECTOR = '[hidden]';
    const DETAILS_SELECTOR = 'details';
    const INPUT_SELECTOR = 'input';
    const CHECKED_SELECTOR = 'input:checked';
    const MODE_CHECKED_SELECTOR = 'input[name="mode"]:checked';
    const SCOPE_CHECKED_SELECTOR = 'input[name="scope"]:checked';
    const SOURCE_CHECKED_SELECTOR = 'input[name="source"]:checked';
    const CATEGORY_CHECKED_SELECTOR = 'input[name="categories[]"]:checked';
    const SOURCE_NAME = 'source';
    const WIZARD_CLASS = 'is-wizard';
    const CURRENT_CLASS = 'is-current-step';
    const DONE_CLASS = 'is-done';
    const SKIPPED_CLASS = 'is-skipped';
    const ARIA_CURRENT = 'aria-current';
    const ARIA_CURRENT_STEP = 'step';
    const ARIA_INVALID = 'aria-invalid';
    const HREF = 'href';
    const RETURN_ATTRIBUTE = 'data-wizard-return';
    const KEY_FIRST_STEP = 'wizardFirstStep';
    const KEY_INCLUDES_SIMULATOR = 'includesSimulator';
    const KEY_INCLUDES_CERTIFICATIONY = 'includesCertificationy';
    const KEY_REQUIRES_CATEGORIES = 'requiresCategories';
    const KEY_LONG_LENGTH = 'longLength';
    const KEY_CURRENT_ONLY = 'currentOnly';
    // QuizSetupParser::DIGITS_PATTERN: one to three digits, so 0010 is refused as on the server.
    const DIGITS_PATTERN = /^\d{1,3}$/;
    const SCROLL_OPTIONS = { block: 'center' };
    const ENTER = 'Enter';
    const INPUT_TAG = 'INPUT';
    const TRUE = 'true';
    const RELEVANCE_CURRENT = 'current';
    const FORWARD = 1;
    const BACKWARD = -1;
    const ROW_MODE = 'mode';
    const ROW_SCOPE = 'scope';
    const ROW_SOURCE = 'source';
    const ROW_CATEGORIES = 'categories';
    const ROW_LENGTH = 'length';
    const NOT_CHOSEN = 'Not chosen';
    const DONE_TEXT = '(done)';
    const SKIPPED_TEXT = '(not needed)';
    const NO_MATCH_TEXT = 'No question matches: an exam leaves out legacy and outdated categories. Tick a current one, or choose training.';
    const CATEGORY_WORDS = { one: 'category', other: 'categories' };

    // Bulk ticks of one track's categories (data-wizard-tick): every box, none, or only the current ones.
    const TICK_RULES = {
        all: () => true,
        none: () => false,
        current: (box) => (RELEVANCE_CURRENT === box.dataset.relevance),
    };

    const trackBoxesSelector = (track) => `input[name="categories[]"][data-track="${track}"]`;
    const categoriesText = (count) => ((0 === count) ? 'None ticked' : `${count} ticked`);
    const categoryCountText = (count) => `(${count} ticked)`;
    const allBanksText = (label, count) => {
        const word = ((1 === count) ? CATEGORY_WORDS.one : CATEGORY_WORDS.other);

        return ((0 === count) ? label : `${label}, with ${count} certificationy ${word}`);
    };
    const defaultLengthText = (length) => `${length} (the default)`;
    const placeholderText = (length) => `Default: ${length}`;
    const fewerText = (count) => `At most ${count} questions match this setup, so the quiz will be shorter.`;
    const indicatorStateText = (isDone, isSkipped) => {
        const doneText = (isDone ? DONE_TEXT : '');

        return (isSkipped ? SKIPPED_TEXT : doneText);
    };

    const wire = (form) => {
        const steps = [...form.querySelectorAll(STEP_SELECTOR)];
        const indicators = [...form.querySelectorAll(INDICATOR_SELECTOR)];
        const back = form.querySelector(BACK_SELECTOR);
        const next = form.querySelector(NEXT_SELECTOR);
        const start = form.querySelector(START_SELECTOR);
        const categories = form.querySelector(CATEGORIES_SELECTOR);
        const categoryGroup = categories.querySelector(REQUIRED_SELECTOR);
        const categoryCount = form.querySelector(CATEGORY_COUNT_SELECTOR);
        const length = form.querySelector(LENGTH_SELECTOR);
        const lengthGroup = length.closest(REQUIRED_SELECTOR);
        const poolWarning = form.querySelector(POOL_WARNING_SELECTOR);
        const nextLabel = next.textContent;
        const lastIndex = steps.length - 1;
        let current = 0;
        // After a summary "Change" link: Next reads "Back to summary" and returns there.
        let isReturning = false;

        const checked = (selector) => form.querySelector(selector);
        const isTrue = (input, key) => ((null !== input) && (TRUE === input.dataset[key]));
        const isSourceTrue = (key) => {
            const source = checked(SOURCE_CHECKED_SELECTOR);

            return isTrue(source, key);
        };
        const labelOf = (input) => ((null === input) ? NOT_CHOSEN : input.dataset.label);
        const tickedBoxes = () => [...form.querySelectorAll(CATEGORY_CHECKED_SELECTOR)];
        const shownServerErrors = (element) => {
            const errors = [...element.querySelectorAll(SERVER_ERROR_SELECTOR)];

            return errors.filter((error) => (false === error.hidden));
        };
        const hasServerError = (element) => {
            const errors = shownServerErrors(element);

            return (0 < errors.length);
        };

        // The scope step does not apply to a chosen source without the simulator (certificationy).
        const isSkipped = (index) => {
            const source = checked(SOURCE_CHECKED_SELECTOR);
            const needsSimulator = (undefined !== steps[index].dataset.wizardNeedsSimulator);

            return needsSimulator && (null !== source) && (false === isTrue(source, KEY_INCLUDES_SIMULATOR));
        };

        // The nearest step in the direction that applies; the first and the last step always apply.
        const neighbour = (index, direction) => {
            let result = index + direction;

            while ((0 < result) && (lastIndex > result) && isSkipped(result)) {
                result += direction;
            }

            return result;
        };

        // Certificationy and both banks open the categories, all banks closes them (they stay one tap away), the
        // simulator hides them. A shown server error keeps them open whatever the source.
        const syncCategories = ({ settlesOpen }) => {
            const hasCertificationy = isSourceTrue(KEY_INCLUDES_CERTIFICATIONY);
            const requiresCategories = isSourceTrue(KEY_REQUIRES_CATEGORIES);
            const hasError = hasServerError(categories);
            const ticked = tickedBoxes();
            categories.hidden = (false === hasCertificationy) && (false === hasError);
            categoryCount.textContent = categoryCountText(ticked.length);

            if (settlesOpen) {
                categories.open = requiresCategories || hasError;
            }
        };

        const defaultLength = () => {
            const mode = checked(MODE_CHECKED_SELECTOR);
            const scope = checked(SCOPE_CHECKED_SELECTOR);
            const hasLongScope = isTrue(scope, KEY_LONG_LENGTH) && isSourceTrue(KEY_INCLUDES_SIMULATOR);
            const isLong = isTrue(mode, KEY_LONG_LENGTH) || hasLongScope;

            return (isLong ? length.dataset.longDefaultLength : length.dataset.defaultLength);
        };

        const wantedLength = () => {
            const typed = length.value.trim();
            const value = (('' === typed) ? defaultLength() : typed);

            return Number(value);
        };

        // The certificationy-only pool is known from the boxes: the questions of the ticked categories, current ones
        // only in an exam. Null when the setup takes the simulator too (its count is not on the page).
        const certificationyPool = () => {
            const mode = checked(MODE_CHECKED_SELECTOR);
            const isCertificationyOnly = isSourceTrue(KEY_INCLUDES_CERTIFICATIONY) && (false === isSourceTrue(KEY_INCLUDES_SIMULATOR));
            const isCurrentOnly = isTrue(mode, KEY_CURRENT_ONLY);
            const ticked = tickedBoxes();
            const counted = ticked.filter((box) => ((false === isCurrentOnly) || (RELEVANCE_CURRENT === box.dataset.relevance)));
            const size = counted.reduce((sum, box) => (sum + Number(box.dataset.count)), 0);

            return (isCertificationyOnly ? { size, ticked: ticked.length } : null);
        };

        // An empty exam pool, or a pool smaller than the length, shows before Start; the server still decides.
        const poolWarningText = () => {
            const pool = certificationyPool();
            const wanted = wantedLength();
            let result = '';

            if ((null !== pool) && (0 < pool.ticked) && (0 === pool.size)) {
                result = NO_MATCH_TEXT;
            }

            if ((null !== pool) && (0 < pool.size) && Number.isInteger(wanted) && (pool.size < wanted)) {
                result = fewerText(pool.size);
            }

            return result;
        };

        const summaryValues = () => {
            const source = checked(SOURCE_CHECKED_SELECTOR);
            const scope = checked(SCOPE_CHECKED_SELECTOR);
            const mode = checked(MODE_CHECKED_SELECTOR);
            const ticked = tickedBoxes();
            const count = ticked.length;
            const usesScope = (null === source) || isTrue(source, KEY_INCLUDES_SIMULATOR);
            const addsCategories = isTrue(source, KEY_REQUIRES_CATEGORIES);
            const sourceLabel = labelOf(source);
            const isAllBanks = isTrue(source, KEY_INCLUDES_CERTIFICATIONY) && (false === addsCategories);
            const typedLength = length.value.trim();
            const lengthDefault = defaultLength();
            const defaultText = defaultLengthText(lengthDefault);

            return {
                [ROW_MODE]: labelOf(mode),
                [ROW_SCOPE]: (usesScope ? labelOf(scope) : null),
                [ROW_SOURCE]: (isAllBanks ? allBanksText(sourceLabel, count) : sourceLabel),
                [ROW_CATEGORIES]: (addsCategories ? categoriesText(count) : null),
                [ROW_LENGTH]: (('' === typedLength) ? defaultText : typedLength),
            };
        };

        // A row with no value (the categories of a source without them, the scope of certificationy) hides.
        const syncSummary = () => {
            const values = summaryValues();
            const rows = [...form.querySelectorAll(SUMMARY_ROW_SELECTOR)];
            const warning = poolWarningText();
            const placeholder = defaultLength();
            length.placeholder = placeholderText(placeholder);
            rows.forEach((row) => {
                const value = values[row.dataset.wizardSummaryRow];
                const cell = row.querySelector(SUMMARY_VALUE_SELECTOR);
                row.hidden = (null === value);
                cell.textContent = value ?? '';
            });
            poolWarning.textContent = warning;
            poolWarning.hidden = ('' === warning);
        };

        // A done step links back to itself; a skipped one says it is not needed.
        const syncIndicators = () => {
            indicators.forEach((item, position) => {
                const isCurrent = (position === current);
                const isStepSkipped = isSkipped(position);
                const isDone = (position < current) && (false === isStepSkipped);
                const link = item.querySelector(INDICATOR_LINK_SELECTOR);
                const state = item.querySelector(INDICATOR_STATE_SELECTOR);
                item.classList.toggle(DONE_CLASS, isDone);
                item.classList.toggle(SKIPPED_CLASS, isStepSkipped);
                state.textContent = indicatorStateText(isDone, isStepSkipped);

                if (isCurrent) {
                    item.setAttribute(ARIA_CURRENT, ARIA_CURRENT_STEP);
                }

                if (false === isCurrent) {
                    item.removeAttribute(ARIA_CURRENT);
                }

                if (isDone) {
                    link.setAttribute(HREF, `#${steps[position].id}`);
                }

                if (false === isDone) {
                    link.removeAttribute(HREF);
                }
            });
        };

        const hideServerErrors = (group) => {
            const errors = shownServerErrors(group);
            errors.forEach((error) => {
                error.hidden = true;
            });
        };

        // The script's error of a group; it replaces the server's error of the same group, so no message shows twice.
        const showGroupError = (group, { isShown }) => {
            const error = group.querySelector(GROUP_ERROR_SELECTOR);
            const inputs = [...group.querySelectorAll(INPUT_SELECTOR)];
            error.textContent = (isShown ? group.dataset.wizardRequired : '');
            error.hidden = (false === isShown);
            inputs.forEach((input) => {
                if (isShown) {
                    input.setAttribute(ARIA_INVALID, TRUE);
                }

                if (false === isShown) {
                    input.removeAttribute(ARIA_INVALID);
                }
            });

            if (isShown) {
                hideServerErrors(group);
            }
        };

        // The server's length rule: empty (the default) or one to three digits within the field's min and max. A value
        // the browser cannot read as a number (badInput) reads as empty there, so it counts as wrong.
        const isLengthValid = () => {
            const typed = length.value.trim();
            const number = Number(typed);
            const min = Number(length.min);
            const max = Number(length.max);
            const isUnreadable = (true === length.validity?.badInput);
            const isInRange = DIGITS_PATTERN.test(typed) && (min <= number) && (max >= number);

            return (('' === typed) && (false === isUnreadable)) || isInRange;
        };

        // Only certificationy and both banks need a ticked category; the other groups always need a choice.
        const isRequired = (group) => ((group !== categoryGroup) || isSourceTrue(KEY_REQUIRES_CATEGORIES));

        // A shown group that must have a choice and has none, or a length the server would refuse; a hidden group passes.
        const isInvalid = (group) => {
            const choices = group.querySelectorAll(CHECKED_SELECTOR);
            const hiddenAncestor = group.closest(HIDDEN_SELECTOR);
            const isLength = (group === lengthGroup);
            const hasNoChoice = (false === isLength) && (0 === choices.length);
            const hasWrongLength = isLength && (false === isLengthValid());

            return (null === hiddenAncestor) && isRequired(group) && (hasNoChoice || hasWrongLength);
        };

        const requiredGroups = (step) => [...step.querySelectorAll(REQUIRED_SELECTOR)];

        // Shows an error in every invalid group of the step and returns the first of them, or null.
        const firstInvalid = (step) => {
            const groups = requiredGroups(step);
            const invalid = groups.filter(isInvalid);
            groups.forEach((group) => {
                const isShown = invalid.includes(group);
                showGroupError(group, { isShown });
            });

            return invalid[0] ?? null;
        };

        const hasInvalid = (step) => {
            const groups = requiredGroups(step);

            return groups.some(isInvalid);
        };

        const focusGroup = (group) => {
            const details = group.closest(DETAILS_SELECTOR);
            const input = group.querySelector(INPUT_SELECTOR);

            if (null !== details) {
                details.open = true;
            }

            input.focus();
        };

        const show = (index, { moveFocus }) => {
            const step = steps[index];
            const heading = step.querySelector(HEADING_SELECTOR);
            current = index;
            isReturning = isReturning && (lastIndex !== index);
            steps.forEach((each, position) => each.classList.toggle(CURRENT_CLASS, (position === index)));
            syncIndicators();
            back.hidden = (0 === index);
            next.hidden = (lastIndex === index);
            next.textContent = (isReturning ? next.dataset.returnLabel : nextLabel);
            start.hidden = (lastIndex !== index);
            syncSummary();

            if (moveFocus) {
                heading.focus();
            }
        };

        // Back to the summary, unless a later step that applies now lacks a choice (a source that newly needs a scope).
        const returnTarget = () => {
            const index = steps.findIndex((step, position) => ((position > current) && (false === isSkipped(position)) && hasInvalid(step)));

            return ((-1 === index) ? lastIndex : index);
        };

        // Next checks only the current step; the server checks the whole setup at Start.
        const goNext = () => {
            const step = steps[current];
            const invalid = firstInvalid(step);

            if (null !== invalid) {
                focusGroup(invalid);
            }

            if ((null === invalid) && (lastIndex > current)) {
                const target = (isReturning ? returnTarget() : neighbour(current, FORWARD));
                show(target, { moveFocus: true });
            }
        };

        const goBack = () => {
            isReturning = false;

            if (0 < current) {
                const target = neighbour(current, BACKWARD);
                show(target, { moveFocus: true });
            }
        };

        // Start checks every step that applies: the first one with an invalid group opens with its error, with no POST.
        const startOrShowInvalid = (event) => {
            const invalid = steps.map((step, position) => (isSkipped(position) ? null : firstInvalid(step)));
            const index = invalid.findIndex((group) => (null !== group));

            if (-1 !== index) {
                event.preventDefault();
                show(index, { moveFocus: false });
                focusGroup(invalid[index]);
            }
        };

        // A submit before the last step (Enter in a field the keydown did not see) goes to the next step instead.
        const onSubmit = (event) => {
            const isLast = (lastIndex === current);

            if (false === isLast) {
                event.preventDefault();
                goNext();
            }

            if (isLast) {
                startOrShowInvalid(event);
            }
        };

        // Enter in a field goes to the next step; only on the last step does it start the quiz.
        const onKeyDown = (event) => {
            const isField = (INPUT_TAG === event.target.tagName);

            if ((ENTER === event.key) && isField && (lastIndex !== current)) {
                event.preventDefault();
                goNext();
            }
        };

        // A group that is valid now loses its errors, the script's and the server's.
        const clearIfValid = (group) => {
            if ((null !== group) && (false === isInvalid(group))) {
                showGroupError(group, { isShown: false });
                hideServerErrors(group);
            }
        };

        const refresh = ({ settlesOpen }) => {
            syncCategories({ settlesOpen });
            syncIndicators();
            syncSummary();
        };

        const tick = (button) => {
            const rule = TICK_RULES[button.dataset.wizardTick];
            const selector = trackBoxesSelector(button.dataset.track);
            const boxes = [...categoryGroup.querySelectorAll(selector)];
            boxes.forEach((box) => {
                box.checked = rule(box);
            });
            clearIfValid(categoryGroup);
            refresh({ settlesOpen: false });
        };

        // A summary or hint link (data-wizard-return) opens its step in "Back to summary" mode; an indicator link of a
        // done step (it has an href only then) opens it as Back does.
        const goTo = (link) => {
            const number = Number(link.dataset.wizardGoto);

            if (link.hasAttribute(HREF)) {
                isReturning = link.hasAttribute(RETURN_ATTRIBUTE);
                show((number - 1), { moveFocus: true });
            }
        };

        const onClick = (event) => {
            const tickButton = event.target.closest(TICK_SELECTOR);
            const link = event.target.closest(GOTO_SELECTOR);

            if (null !== tickButton) {
                tick(tickButton);
            }

            if (null !== link) {
                event.preventDefault();
                goTo(link);
            }
        };

        // A new choice clears the errors of its group (and of the categories, when a new source needs none) and
        // updates the categories, the indicator and the summary.
        const onChange = (event) => {
            const isSourceChange = (SOURCE_NAME === event.target.name);
            const group = event.target.closest(REQUIRED_SELECTOR);
            clearIfValid(group);

            if (isSourceChange) {
                clearIfValid(categoryGroup);
            }

            refresh({ settlesOpen: isSourceChange });
        };

        // Typing a length the server accepts clears its errors; every input updates the summary.
        const onInput = (event) => {
            if (length === event.target) {
                clearIfValid(lengthGroup);
            }

            syncSummary();
        };

        // The step the server named (step 1 when it names none); after a 422 answer the focus goes to its first error,
        // so a screen reader reads why the page came back.
        const openAtStart = () => {
            const number = Number(form.dataset[KEY_FIRST_STEP]);
            const isKnown = Number.isInteger(number) && (0 < number) && (steps.length >= number);
            const index = (isKnown ? (number - 1) : 0);
            const errors = shownServerErrors(steps[index]);
            show(index, { moveFocus: false });

            if (0 < errors.length) {
                errors[0].focus();
            }
        };

        // The wizard checks each step itself and shows the server's messages, so the browser's own bubbles stay off.
        form.noValidate = true;
        syncCategories({ settlesOpen: true });
        openAtStart();
        back.addEventListener('click', goBack);
        next.addEventListener('click', goNext);
        form.addEventListener('click', onClick);
        form.addEventListener('change', onChange);
        form.addEventListener('input', onInput);
        form.addEventListener('keydown', onKeyDown);
        form.addEventListener('submit', onSubmit);
        form.classList.add(WIZARD_CLASS);
    };

    // The timed exam's error, so a screen reader reads why the page came back; without this script it still shows.
    const focusTimedError = () => {
        const error = document.querySelector(TIMED_ERROR_SELECTOR);

        if (null !== error) {
            error.focus();
            error.scrollIntoView(SCROLL_OPTIONS);
        }
    };

    const forms = document.querySelectorAll(FORM_SELECTOR);
    forms.forEach(wire);
    focusTimedError();
})();
