# Workflow

How a change goes from idea to commit: scope, plan, slices, review and hand-back. For people and coding agents. Every rule here is process, so each is review only: no gate can see how work was done. The gates that do exist are in [BUILD_AND_RELEASE.md](BUILD_AND_RELEASE.md).

## Scope

| Rule | Why |
|---|---|
| Do what was asked, no narrower and no wider. Every changed line traces to the request. | A partial job handed back as complete, or an unasked extra, costs the reviewer more than it saves |
| Something unrelated catches your eye (a bug, dead code, a broken rule)? Name it in one line and leave it. | Scope is the maintainer's call |
| Told to fix violations? Fix all of them, however old. "Pre-existing" is not an excuse. | A partial fix leaves the rule broken |
| Remove code your change made unused. Leave other dead code alone unless asked. | Keeps the diff reviewable |
| Plan approved? Carry it out as approved. If you find it wrong or incomplete, stop and say so. | A silent re-plan builds something nobody approved |
| Blocked (a generated file, a decision only the maintainer can make)? Say exactly what blocks you and what is left undone. | The maintainer can unblock you; a workaround hides the problem |
| Reverse a decision fully in the same change: code, tests, docs. Do not re-argue the old choice while you undo it. | A half-revert leaves tests and docs asserting the old behavior |

## Before you code

| Rule | Why |
|---|---|
| State your assumptions. When a request has more than one valid reading, list them. Do not pick one silently. | What you guessed gets built |
| Search the repository and `git log` before you ask a question. Ask only what they cannot answer. | A question the workspace answers is premature |
| Test a claim before you cite a document as the reason something cannot work. Run it if it is cheap. Fix the stale document in the same change. | Documents go stale |
| Walk the minimalism ladder before you add code: does it need to exist, is it already here, does PHP or SuiteCRM already do it, can it be one line? Only then write the minimum that works. | No speculative features, no single-use abstractions, no unrequested settings |
| Naming a concept the code already handles (a delivery's answer, a failure reason) is not speculation. | See [CODE_STYLE.md](CODE_STYLE.md#design) |

## Plan a feature

A change of one use case needs no plan. A feature of several does.

1. Write the plan for a reader who has not seen your conversation. Never write "as discussed".
2. List the use cases. A **use case** is one thing an administrator can do, from start to finish. Count them.
3. Make each use case a **slice** that can ship alone: green gate, nothing half-built behind it.
4. For each slice, write down the exact texts and behavior it needs, and the tests that prove them.
5. A gap the plan cannot close is written as: `Open question: <question>. Options: <a> / <b>. Decided by: <who>.` Never write "TBD" and never invent a default.

## Build a slice

1. Write the test list for the slice: the tracer-bullet case first, then one behavior per line.
2. For each line: test first, watch it fail for the expected reason, least code to pass, then remove what the test does not need. See [TESTING.md](TESTING.md#the-development-loop).
3. Verify with targeted runs of the tests you touched (`bash run-integration-tests.sh --filter <TestName>`).
4. Run `bash check.sh` and the full `bash run-integration-tests.sh`.
5. Commit with a Conventional Commits message. See [BUILD_AND_RELEASE.md](BUILD_AND_RELEASE.md#commits-and-releases).

Commit or push only when the maintainer asks, and ask each time. An earlier "commit and continue" covers that one commit only.

## Review

| Rule | Why |
|---|---|
| Present review findings as an interview: one decision per finding, applying each approved fix as you go. Never one bundled "fix all or report" question. | The maintainer decides each trade-off |
| Order the questions by importance, then by how unclear they are. Wording and cosmetic items come last. | Big decisions get fresh attention, and a late "skip" costs least |
| Recommend the fix that removes the cause in this change. Offer a deferral second. "It is small" is a cost to state, not a reason to leave it. | Deferred problems stay |
| Brief a helper (a person or an agent) with links to the files it needs, not a paraphrase. State only what you checked yourself. Check its claims yourself: the changed files, the test runs. | A paraphrase passes on mistakes |
| Report outcomes as they are: a failing gate with its output, a skipped step by name. | A hidden failure is found later at a higher cost |

## Hand back what is open

Anything a reply leaves with the maintainer goes into that reply, one entry per topic: what it is, why it is open, where it lives. That covers undone work, something they should know, and a decision that is theirs. Keep the list current for the whole session.
