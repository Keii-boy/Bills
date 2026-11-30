// Runs every frontend test file with the Node.js 24 built-in test runner and fails closed unless structured
// node:test events prove that real test cases passed in every file, that every file and the whole run produced
// exactly one clean, consistent summary, and that no test failed, was skipped, was cancelled, timed out, or was todo.
import { appendFileSync, readdirSync } from 'node:fs';
import { join, relative, resolve, sep } from 'node:path';
import process from 'node:process';
import { run } from 'node:test';
import { fileURLToPath } from 'node:url';

// A floor, not an exact count. New test files and cases are picked up automatically.
export const MINIMUM_TESTS = 7;
export const TEST_ROOT = 'tests/Frontend';
export const REQUIRED_FILES = ['tests/Frontend/format-yen.test.mjs', 'tests/Frontend/navigation.test.mjs', 'tests/Frontend/theme-contrast.test.mjs'];
const TEST_FILE = /\.test\.[cm]?[jt]s$/;
const TEST_TIMEOUT_MS = 10_000;
const RESULT_EVENTS = new Set(['test:pass', 'test:fail', 'test:summary']);
const REQUIRED_COUNTS = ['tests', 'passed', 'failed', 'cancelled', 'skipped', 'todo'];
const MUST_BE_ZERO = ['failed', 'cancelled', 'skipped', 'todo'];

const isObject = (value) => typeof value === 'object' && value !== null;
const isMarked = (value) => value !== undefined && value !== false;

export function findTestFiles(root) {
    const walk = (directory) =>
        readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
            const path = join(directory, entry.name);

            if (entry.isDirectory()) {
                return walk(path);
            }

            return entry.isFile() && TEST_FILE.test(entry.name) ? [relative(root, path).split(sep).join('/')] : [];
        });

    return walk(join(root, TEST_ROOT)).sort();
}

function toAbsolute(root, value) {
    if (typeof value !== 'string' || value === '') {
        return undefined;
    }

    if (value.startsWith('file:')) {
        try {
            return fileURLToPath(value);
        } catch {
            return undefined;
        }
    }

    return resolve(root, value);
}

function checkSummary(label, data, expectedTests, problems) {
    const counts = isObject(data.counts) ? data.counts : {};
    const invalid = REQUIRED_COUNTS.filter((key) => !Number.isSafeInteger(counts[key]) || counts[key] < 0);

    if (invalid.length > 0) {
        problems.push(`${label} has invalid or missing counts: ${invalid.join(', ')}`);
    }

    if (data.success !== true) {
        problems.push(`${label} does not report success`);
    }

    if (invalid.length > 0) {
        return;
    }

    for (const key of MUST_BE_ZERO) {
        if (counts[key] !== 0) {
            problems.push(`${label} reports ${key}: ${counts[key]}`);
        }
    }

    if (counts.passed !== counts.tests || counts.tests !== expectedTests) {
        problems.push(`${label} reports ${counts.passed} passed of ${counts.tests} tests, but ${expectedTests} passing test cases were observed`);
    }
}

/**
 * Decides whether recorded node:test events prove a complete, clean run. Exported for disposable fixtures.
 *
 * @param {{ type: string, data: unknown }[]} events Runner events in emitted order.
 * @param {string[]} files Project-relative test files that were run.
 * @param {string} root Absolute project root.
 * @returns {{ problems: string[], testCases: number }}
 */
export function evaluateRun(events, files, root, { minimum = MINIMUM_TESTS, required = REQUIRED_FILES } = {}) {
    const problems = [];
    const fileByPath = new Map(files.map((file) => [resolve(root, file), file]));
    const known = (value) => fileByPath.get(toAbsolute(root, value));
    // Prefer the entry file the runner reports, which also covers tests registered by helper modules.
    // Use the test's own file only when no entry file is reported. An unknown entry file is never replaced.
    const attribute = (data) => known(data.entryFile !== undefined ? data.entryFile : data.file);
    const casesByFile = new Map(files.map((file) => [file, 0]));
    const summariesByFile = new Map(files.map((file) => [file, []]));
    const outcomes = { failed: [], cancelled: [], skipped: [], todo: [] };
    let overallSummary;
    let lateEvents = 0;
    let testCases = 0;

    for (const event of events) {
        if (!isObject(event) || !RESULT_EVENTS.has(event.type)) {
            continue;
        }

        // The overall summary closes the run. Any result evidence after it is untrustworthy.
        if (overallSummary !== undefined) {
            lateEvents += 1;
            continue;
        }

        const { type, data } = event;

        if (!isObject(data)) {
            problems.push(`malformed ${type} event`);
            continue;
        }

        if (type === 'test:summary') {
            if (data.file === undefined || data.file === null) {
                overallSummary = data;
            } else if (attribute(data)) {
                summariesByFile.get(attribute(data)).push(data);
            } else {
                problems.push('a test summary refers to an unknown file');
            }

            continue;
        }

        const label = typeof data.name === 'string' ? `"${data.name}"` : 'an unnamed test';
        // The runner reports a whole file as one top-level event named by its path when the file fails or reports no tests.
        const fileLevel = data.nesting === 0 ? known(data.name) : undefined;

        if (type === 'test:fail') {
            const failureType = isObject(data.details) && isObject(data.details.error) ? data.details.error.failureType : undefined;
            const outcome = isMarked(data.todo) ? 'todo' : failureType === 'cancelledByParent' ? 'cancelled' : 'failed';
            const name = fileLevel ? `test file ${fileLevel}` : label;
            outcomes[outcome].push(failureType === 'testTimeoutFailure' ? `${name} (timed out)` : name);
            continue;
        }

        if (isMarked(data.skip)) {
            outcomes.skipped.push(label);
            continue;
        }

        if (isMarked(data.todo)) {
            outcomes.todo.push(label);
            continue;
        }

        if (fileLevel) {
            continue;
        }

        if (!isObject(data.details) || (data.details.type !== 'test' && data.details.type !== 'suite')) {
            problems.push(`malformed result for ${label}`);
            continue;
        }

        if (data.details.type === 'suite') {
            continue;
        }

        const file = attribute(data);

        if (!file) {
            problems.push(`passing test ${label} is not attributed to a known test file`);
            continue;
        }

        testCases += 1;
        casesByFile.set(file, casesByFile.get(file) + 1);
    }

    for (const [outcome, names] of Object.entries(outcomes)) {
        if (names.length > 0) {
            problems.push(`${outcome}: ${names.length} (${names.join(', ')})`);
        }
    }

    if (lateEvents > 0) {
        problems.push(`${lateEvents} result events arrived after the overall summary`);
    }

    for (const file of required) {
        if (!casesByFile.has(file)) {
            problems.push(`required test file ${file} was not run`);
        }
    }

    for (const [file, count] of casesByFile) {
        const summaries = summariesByFile.get(file);

        if (count === 0) {
            problems.push(`no test cases executed in ${file}`);
        }

        if (summaries.length !== 1) {
            problems.push(`expected one summary for ${file}, found ${summaries.length}`);
        } else {
            checkSummary(`the summary for ${file}`, summaries[0], count, problems);
        }
    }

    if (testCases < minimum) {
        problems.push(`${testCases} test cases executed, but at least ${minimum} are required`);
    }

    if (overallSummary === undefined) {
        problems.push('the test runner reported no overall summary');
    } else {
        checkSummary('the overall summary', overallSummary, testCases, problems);
    }

    return { problems, testCases };
}

function report(message) {
    if (process.env.GITHUB_STEP_SUMMARY) {
        appendFileSync(process.env.GITHUB_STEP_SUMMARY, `${message}\n`);
    }
}

function fail(message) {
    console.error(`Frontend test check failed: ${message}`);
    report(`Frontend test check failed: ${message}`);
    process.exitCode = 1;
}

function printResult({ type, data }) {
    if ((type !== 'test:pass' && type !== 'test:fail') || !isObject(data)) {
        return;
    }

    const status = type === 'test:fail' ? 'not ok' : isMarked(data.skip) ? 'skipped' : isMarked(data.todo) ? 'todo' : 'ok';
    const error = isObject(data.details) && isObject(data.details.error) ? data.details.error : undefined;
    const reason = error ? `: ${isObject(error.cause) && error.cause.message ? error.cause.message : error.message}` : '';
    process.stderr.write(`${status} ${data.name}${reason}\n`);
}

async function main() {
    const root = fileURLToPath(new URL('..', import.meta.url));
    const nodeMajor = Number(process.versions.node.split('.')[0]);

    if (!(nodeMajor >= 24)) {
        return fail(`Node.js 24 or later is required, but ${process.version} is running.`);
    }

    let files;

    try {
        files = findTestFiles(root);
    } catch (error) {
        return fail(`could not read ${TEST_ROOT}: ${error.message}`);
    }

    if (files.length === 0) {
        return fail(`no test files were found in ${TEST_ROOT}.`);
    }

    const missingFiles = REQUIRED_FILES.filter((file) => !files.includes(file));

    if (missingFiles.length > 0) {
        return fail(`required test files are missing: ${missingFiles.join(', ')}.`);
    }

    const events = [];

    try {
        // Consume the runner's event stream once, directly. No reporter or listener sits in between.
        for await (const event of run({ files: files.map((file) => resolve(root, file)), isolation: 'process', timeout: TEST_TIMEOUT_MS })) {
            events.push(event);
            printResult(event);
        }
    } catch (error) {
        return fail(`the test runner did not complete: ${error.message}`);
    }

    const { problems, testCases } = evaluateRun(events, files, root);

    if (problems.length > 0) {
        return fail(`${problems.join('; ')}.`);
    }

    const message = `Frontend tests passed: ${testCases} tests in ${files.length} files with no failures, skips, cancellations, or todos.`;
    console.log(message);
    report(message);
}

// Always run, except when a disposable fixture imports this module with an explicit ?evaluate-only URL query.
// Running the file with node or npm cannot add that query, so a direct run can never skip the tests.
if (!new URL(import.meta.url).searchParams.has('evaluate-only')) {
    await main();
}
