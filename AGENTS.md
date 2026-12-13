# How to work here

Rules for people and coding agents working on the konnek webhooks add-on for SuiteCRM 8 and 7.15 (PHP 8.2 or newer). Humans read the user guide in [README.md](README.md). This file and `docs/dev/` are the engineering rules. Every rule says which tool enforces it, or "review only" and why.

**Do what was asked, no narrower and no wider.**
- Do not shrink the request and hand back a partial job as complete.
- Do not expand it either. Every changed line traces to the request.
- Spot something unrelated (a bug, dead code, a broken rule)? Note it in one line and leave it. Scope is the maintainer's call.
- Told to fix violations? Fix all of them, however old.
- Plan approved? Carry it out as approved. If it is wrong or incomplete, stop and say so.
- Blocked? Say exactly what blocks you and what is left undone.

**Write down what you hand back open.** Undone work, something the maintainer should know, a decision that is theirs: put each in your reply, with what it is, why it is open and where it lives.

**Think before coding.**
- State your assumptions. With more than one valid reading, list them.
- Search the repository and `git log` before you ask.
- A simpler approach exists? Say so.
- Multi-step work: state a short plan, with a check for each step.

**Keep it simple.** Ask in this order: does it need to exist, is it already here, does PHP or SuiteCRM already do it, can it be one line? Then write the minimum. No speculative features.

**Test first, one use case per cycle.** Write the test, watch it fail for the expected reason, write the least code to pass, then remove what the test does not need. Every change comes with tests. Today the integration suite is the safety net.

**Verify before you say it is done.**
- Run `bash check.sh` (about 20 s), `bash run-integration-tests.sh` (about 1.5 min) and `bash run-integration-tests.sh --suitecrm-7` (the same tests in SuiteCRM 7.15) before you push. Only Docker is needed.
- A failing check is fixed in the code. Never add an ignore comment, a baseline or an ignore list: `check.sh` rejects them.
- Report outcomes as they are: a failing gate with its output, a skipped step by name.

**Commits.** Use [Conventional Commits](https://www.conventionalcommits.org): `feat:` is a minor release, `fix:` a patch, `!` or a `BREAKING CHANGE:` footer a major. The pipeline releases from them. Commit or push only when the maintainer asks. Switch the secret hook on once per clone: [how](docs/dev/BUILD_AND_RELEASE.md#secret-scan-and-the-pre-commit-hook).

**Boundaries.** The add-on has no namespaces, because SuiteCRM loads its files by path. `deptrac.yaml` keeps the layers apart. Read [docs/dev/MODULES.md](docs/dev/MODULES.md) before you add or move a class.

## Instruction files

Read a file when its **Read when** applies. The tool configs in the repository root are the rules in executable form; a tool's message says what is wrong.

| File | Purpose | Read when |
|---|---|---|
| [docs/dev/MODULES.md](docs/dev/MODULES.md) | Which layer may name which (deptrac), names SuiteCRM fixes, and the planned namespace layout with its open questions | You add, move or rename a class; you touch `deptrac.yaml` |
| [docs/dev/CODE_STYLE.md](docs/dev/CODE_STYLE.md) | Layout, types, size limits, no suppressions, naming, design, refactoring | You write or change any PHP; a PHP-CS-Fixer, PHPStan or PHPMD message |
| [docs/dev/TESTING.md](docs/dev/TESTING.md) | The development loop, integration tests, test condensing, why there is no unit or mutation testing yet, screenshots | You write or change a test, or a behavior |
| [docs/dev/SECURITY.md](docs/dev/SECURITY.md) | Signing, keys and secrets, SQL and HTML safety, dependencies | You touch signing, keys, SQL, a screen, `exec` or the secret scan |
| [docs/dev/BUILD_AND_RELEASE.md](docs/dev/BUILD_AND_RELEASE.md) | `check.sh` steps, CI jobs, PHP versions, Conventional Commits and releases, the pre-commit hook | You run the gate, edit a script or `.github/workflows/build.yml`, or commit |
| [docs/dev/WORKFLOW.md](docs/dev/WORKFLOW.md) | Scope, planning a feature, building a slice, review interviews, hand-back | You start a feature, review code, or hand work back |
| [README.md](README.md) | The administrator's guide, with screenshots | You change what an administrator sees; then run `bash make-screenshots.sh` |
| [docs/INSTALL_SUITECRM_7.md](docs/INSTALL_SUITECRM_7.md) | The installation in SuiteCRM 7.15, with its own screenshots | You change the installation or the Admin entries; then run `bash make-screenshots.sh --suitecrm-7` |
