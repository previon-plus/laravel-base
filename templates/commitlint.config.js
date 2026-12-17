/**
 * The Previon commit standard, as defined by the `previon-standards:commit`
 * skill.
 */

const TICKET_SCOPE = /^#?[A-Z][A-Z0-9]*-\d+$/;
const ISSUE_SCOPE = /^#\d+$/;
const MODULE_SCOPE = /^[a-z0-9][a-z0-9._/-]*$/;

/**
 * A capitalized word only counts as sentence casing when the second letter is
 * lowercase, so acronyms such as "PDF export fails" stay legal.
 */
const SENTENCE_CASED = /^[A-Z][a-z]/;

const DASH_PUNCTUATION = /[—–]|\s-\s/;

/** `Token: value`, `Token #123`, and the two spellings of BREAKING CHANGE. */
const FOOTER_TOKEN = /^(BREAKING[ -]CHANGE|[A-Za-z][A-Za-z-]*)(:\s| #)/;

const SCISSORS = "# ------------------------ >8 ------------------------";

const ATTRIBUTION_TRAILERS = [
    /^co[-\s]?authored[-\s]?by:/i,
    /^co[-\s]?committed[-\s]?by:/i,
    /^signed[-\s]?off[-\s]?by:/i,
    /^assisted[-\s]?by:/i,
    /generated with .*claude/i,
    /🤖/u,
];

const IMPERATIVE_FORMS = {
    add: ["added", "adds", "adding"],
    allow: ["allowed", "allows", "allowing"],
    bump: ["bumped", "bumps", "bumping"],
    change: ["changed", "changes", "changing"],
    clean: ["cleaned", "cleans", "cleaning"],
    correct: ["corrected", "corrects", "correcting"],
    create: ["created", "creates", "creating"],
    delete: ["deleted", "deletes", "deleting"],
    disable: ["disabled", "disables", "disabling"],
    drop: ["dropped", "drops", "dropping"],
    enable: ["enabled", "enables", "enabling"],
    extract: ["extracted", "extracts", "extracting"],
    fix: ["fixed", "fixes", "fixing"],
    handle: ["handled", "handles", "handling"],
    implement: ["implemented", "implements", "implementing"],
    improve: ["improved", "improves", "improving"],
    introduce: ["introduced", "introduces", "introducing"],
    make: ["made", "makes", "making"],
    migrate: ["migrated", "migrates", "migrating"],
    move: ["moved", "moves", "moving"],
    reject: ["rejected", "rejects", "rejecting"],
    remove: ["removed", "removes", "removing"],
    rename: ["renamed", "renames", "renaming"],
    replace: ["replaced", "replaces", "replacing"],
    refactor: ["refactored", "refactors", "refactoring"],
    revert: ["reverted", "reverts", "reverting"],
    split: ["splits", "splitting"],
    support: ["supported", "supports", "supporting"],
    test: ["tested", "tests", "testing"],
    update: ["updated", "updates", "updating"],
    use: ["used", "uses", "using"],
    write: ["wrote", "writes", "writing"],
};

const IMPERATIVE_OF = new Map(
    Object.entries(IMPERATIVE_FORMS).flatMap(([imperative, forms]) =>
        forms.map((form) => [form, imperative]),
    ),
);

const GIT_STATE_WORDING = [
    /\b(add|adds|added|adding|commit|commits|committed|committing)\s+(the\s+|a\s+)?missing\b/i,
    /\buntracked\b/i,
    /\bpreviously\s+(missing|forgotten|uncommitted|untracked)\b/i,
    /\bforgot(ten)?\b/i,
    /\bwip\b/i,
    /^(track|commit)\b/i,
];

/**
 * The lines a human wrote, with git's own additions removed: the template
 * comments, and the diff `git commit --verbose` appends below the scissors.
 */
function authoredLines(raw) {
    const lines = (raw ?? "").split("\n");
    const scissors = lines.findIndex((line) => line.startsWith(SCISSORS));

    return (scissors === -1 ? lines : lines.slice(0, scissors)).filter(
        (line) => !line.startsWith("#"),
    );
}

const rules = {
    "previon/scope-format": ({ scope }) => {
        if (!scope) {
            return [true];
        }

        const valid =
            TICKET_SCOPE.test(scope) ||
            ISSUE_SCOPE.test(scope) ||
            MODULE_SCOPE.test(scope);

        return [
            valid,
            `scope must be one ticket reference (#FS-24, FS-24, #24) or one lowercase module name (auth, process-field), got "${scope}"`,
        ];
    },

    "previon/subject-lowercase-start": ({ subject }) => [
        !subject || !SENTENCE_CASED.test(subject),
        `description must start lowercase, got "${subject}"`,
    ],

    "previon/no-dash-punctuation": ({ subject }) => [
        !subject || !DASH_PUNCTUATION.test(subject),
        "description must not use a dash as punctuation, rewrite with a comma or split the commit",
    ],

    "previon/no-message-body": ({ raw }) => {
        const [, ...rest] = authoredLines(raw);
        let insideFooter = false;

        for (const line of rest) {
            if (line.trim() === "") {
                insideFooter = false;
                continue;
            }

            if (FOOTER_TOKEN.test(line)) {
                insideFooter = true;
                continue;
            }

            // A wrapped continuation of the footer above it, not prose of its own.
            if (insideFooter) {
                continue;
            }

            return [
                false,
                `the subject line is the whole message, drop the body starting "${line.trim()}" (only BREAKING CHANGE and issue footers may follow it)`,
            ];
        }

        return [true];
    },

    "previon/no-attribution-trailer": ({ raw }) => {
        const offender = authoredLines(raw).find((line) =>
            ATTRIBUTION_TRAILERS.some((trailer) => trailer.test(line.trim())),
        );

        return [
            offender === undefined,
            `attribution trailers are never allowed, remove "${offender?.trim()}"`,
        ];
    },

    "previon/imperative-subject": ({ subject }) => {
        const firstWord = (subject ?? "")
            .split(/\s+/, 1)[0]
            .toLowerCase()
            .replace(/[^a-z]/g, "");
        const imperative = IMPERATIVE_OF.get(firstWord);

        return [
            imperative === undefined,
            `description should be imperative, use "${imperative}" not "${firstWord}"`,
        ];
    },

    "previon/no-git-state-wording": ({ subject }) => {
        const wording = GIT_STATE_WORDING.find((pattern) =>
            pattern.test(subject ?? ""),
        );

        return [
            wording === undefined,
            "description should say what the change does, not the state of your working tree",
        ];
    },
};

export default {
    extends: ["@commitlint/config-conventional"],
    plugins: [{ rules }],
    rules: {
        "type-enum": [
            2,
            "always",
            [
                "feat",
                "fix",
                "perf",
                "refactor",
                "docs",
                "test",
                "build",
                "ci",
                "chore",
            ],
        ],
        "type-case": [2, "always", "lower-case"],
        "type-empty": [2, "never"],

        "subject-empty": [2, "never"],
        "subject-full-stop": [2, "never", "."],
        "header-max-length": [2, "always", 72],

        // Replaced by the previon rules below, which carry the standard's own wording.
        "scope-case": [0],
        "subject-case": [0],

        // A body is forbidden outright, so its line length is never the problem.
        "body-max-line-length": [0],
        "footer-max-line-length": [1, "always", 100],

        "previon/scope-format": [2, "always"],
        "previon/subject-lowercase-start": [2, "always"],
        "previon/no-dash-punctuation": [2, "always"],
        "previon/no-message-body": [2, "always"],
        "previon/no-attribution-trailer": [2, "always"],

        "previon/imperative-subject": [1, "always"],
        "previon/no-git-state-wording": [1, "always"],
    },
};
