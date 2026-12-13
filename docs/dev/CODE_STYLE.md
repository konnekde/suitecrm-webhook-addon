# Code style

Layout, types, naming, size limits, design and refactoring rules for the PHP in `suitecrm-webhooks/` and `tests/`. For people and coding agents who write or change PHP here. Each rule names what enforces it, or says "review only" and why.

One tool owns each concern, and no two tools judge the same thing. **A failing check is fixed in the code, never in the tool's config.** There are no suppressions and no baselines (see [No suppressions](#no-suppressions)).

## Who owns what

| Concern | Tool | Config |
|---|---|---|
| Layout | PHP-CS-Fixer | `.php-cs-fixer.dist.php` |
| `declare(strict_types=1)` | PHP-CS-Fixer | `.php-cs-fixer.strict-types.php` |
| Types, bugs, deprecations, cognitive complexity | PHPStan | `phpstan.neon` |
| Cyclomatic and NPath complexity, length, unused code | PHPMD | `phpmd.xml` |
| Who may name whom | deptrac | `deptrac.yaml`, see [MODULES.md](MODULES.md) |
| No suppressions | `check.sh` | step "no suppressions" |

`bash check.sh` runs all of them. See [BUILD_AND_RELEASE.md](BUILD_AND_RELEASE.md).

## Layout

| Rule | Enforced by |
|---|---|
| PER Coding Style 3.0 and the PHP 8.2 migration set. Short array syntax, braces and spacing follow from them. | `.php-cs-fixer.dist.php`: `'@PER-CS3x0' => true`, `'@PHP8x2Migration' => true` |
| Single quotes. | `.php-cs-fixer.dist.php`: `'single_quote' => true` |
| Imports sorted alphabetically; no unused import. | `.php-cs-fixer.dist.php`: `'ordered_imports' => ['sort_algorithm' => 'alpha']`, `'no_unused_imports' => true` |
| `declare(strict_types=1)` in every file that is loaded as a whole: classes, controllers, views, scripts, tests. Not in `vardefs.php`, `metadata/`, `language/`, `manifest.php` or `administration/`: SuiteCRM glues those into other files, and a `declare` in the middle is a fatal error. | `.php-cs-fixer.strict-types.php`: `'declare_strict_types' => true`, with `notPath` for those files |
| Exit early. No `else` after a `return`, no superfluous `elseif`, and no `else` at all. | `.php-cs-fixer.dist.php`: `no_useless_else`, `no_superfluous_elseif`; `phpmd.xml`: `cleancode.xml/ElseExpression` |
| Code is ASCII. German text lives in `language/*.php`; a test may use umlauts as data (the `'umlauts'` row in `RecordEventsTest`). | review only: no check exists |

## Types

| Rule | Enforced by |
|---|---|
| Every parameter, return value and property has a type. A plain `array` says what it holds in a docblock: `@return array{status: int, reason_code: ?string, renewal_due: bool}` on `KonnekWebhooksSender::post`. | `phpstan.neon`: `level: max` |
| Compare with `===` and `in_array(..., true)`. No loose comparison (`==`), no `empty()`, no short ternary (`?:`). | `phpstan.neon` includes `phpstan-strict-rules/rules.neon` |
| No call to a deprecated function or method. | `phpstan.neon` includes `phpstan-deprecation-rules/rules.neon` |
| Test code follows PHPUnit's own rules. | `phpstan.neon` includes `phpstan-phpunit/extension.neon` and `rules.neon` |
| SuiteCRM signatures stay as SuiteCRM declares them. `save($check_notify = false)`, `mark_deleted($id)`, `bean_implements($interface)` and `ACLAccess($view, $is_owner, $in_group)` in `KonnekWebhookSubscription` take untyped parameters plus an `@param` docblock. A narrower parameter type than the parent's is a fatal error. | PHPStan `level: max` demands the docblock type; the fatal itself would fail `bash run-integration-tests.sh` |
| Declare what SuiteCRM's own docblocks leave loose in `phpstan/suitecrm.stub`, and change a line there only when a SuiteCRM upgrade changes what the call answers. | `phpstan.neon`: `stubFiles: [phpstan/suitecrm.stub]`, `scanDirectories: [target/suitecrm-legacy]` |
| `#[\AllowDynamicProperties]` only on a bean, which SuiteCRM fills by field name. List its vardef fields as `@property`. Declare properties everywhere else. | PHPStan `level: max` reports an undeclared property |
| Fixed sets of values (`created`, `updated`, ...; `waiting`, `sent`, `failed`; the failure reasons) are backed `enum`s in new code, mapped to the stored string at the edge. Today they are strings. | review only: no tool knows which strings form a set |

## The PHP floor

`suitecrm-webhooks/` runs on PHP 8.2 to 8.4. Write nothing newer than 8.2: no typed class constants, no `#[\Override]`, no `json_validate()` (all 8.3). Enums, `readonly` classes and constructor promotion are fine. How the floor is checked: [BUILD_AND_RELEASE.md](BUILD_AND_RELEASE.md#php-versions).

## Size and complexity

| Rule | Enforced by |
|---|---|
| Cyclomatic complexity of a method: 10 at most. NPath: 200 at most. | `phpmd.xml`: `CyclomaticComplexity` `maximum` 10, `NPathComplexity` `maximum` 200 |
| Cognitive complexity: 8 at most for a function, 40 for a class. | `phpstan.neon`: `cognitive_complexity: {class: 40, function: 8}` |
| A method has 60 lines at most, a class 300, a signature 5 parameters. | `phpmd.xml`: `ExcessiveMethodLength` 60, `ExcessiveClassLength` 300, `ExcessiveParameterList` 5 |
| A class names 13 other classes at most; it has no excess of public methods or complexity. | `phpmd.xml`: `CouplingBetweenObjects` 13, `TooManyPublicMethods`, `ExcessiveClassComplexity` |
| A limit that fires is a reason to ask which collaborator can go, not which half to move. Splitting a class only to get under a number leaves one behavior in two files. | review only: a number cannot tell a real split from a cosmetic one |
| No `eval`, no `goto`, no empty `catch`, no `@` error suppression, no undefined variable, no assignment inside an `if` condition, no duplicated array key. | `phpmd.xml`: `EvalExpression`, `GotoStatement`, `EmptyCatchBlock`, `ErrorControlOperator`, `UndefinedVariable`, `IfStatementAssignment`, `DuplicatedArrayKey` |
| No dead code: unused private field, method or local variable, and unused parameter. Two parameters are fixed by contract: `$event` (SuiteCRM's logic hook) and `$curl` (libcurl's header callback). | `phpmd.xml`: `rulesets/unusedcode.xml`, `UnusedFormalParameter` with `exceptions` `event,curl` |
| A public method nobody calls is deleted, with its last caller's removal in the same change. | review only: SuiteCRM calls methods by name, so no tool can tell "unused" from "called by SuiteCRM" |

`phpmd.xml` is run over `suitecrm-webhooks/` only. `tests/` is checked by PHPStan and PHP-CS-Fixer, not PHPMD.

## No suppressions

A rule that is broken is fixed in the code. There is no ignore comment, no baseline and no ignore list.

| Rule | Enforced by |
|---|---|
| No `phpstan-ignore`, `SuppressWarnings`, `phpcs:`, `@codeCoverageIgnore`, `@psalm-`, `php-cs-fixer:`, `@formatter:off`, `@infection` in `suitecrm-webhooks/` or `tests/`. | `check.sh` step "no suppressions" (`grep -rnE` over both folders) |
| No `ignoreErrors`, `baseline` or `skip_violations` in `phpstan.neon`, `deptrac.yaml`, `phpmd.xml` or `.php-cs-fixer*.php`; no file named `*baseline*` or `.phpmd*`. | `check.sh` step "no suppressions" |
| No `shellcheck disable` in a script. | `check.sh` step "no suppressions" |
| A new check lands together with the code fixes it needs. There is no "warning first" stage, because a baseline is forbidden. | `check.sh` step "no suppressions" (it refuses the baseline) |

## Naming and comments

| Rule | Enforced by |
|---|---|
| A name says what the thing is or does. No `tmp`, `data2`, `r`. A local variable is as short as its role allows. | review only: no tool judges meaning |
| One class per file, the file named like the class. A logic class in `include/` is named `KonnekWebhooks<Name>`. | review only today; `composer dump-autoload --strict-psr` once the code is namespaced |
| A method is named for what it answers or does, not for where it is used. `handle`, `process` and `doIt` tell the reader nothing. | review only: a name needs a reader |
| A comment says why, never what. Treat the urge to write one as a sign that a method needs a better name. Default is no comment. | review only: no PHP tool judges a comment |
| A comment has four sentences at most, in a docblock or a `//` block. A paragraph of history belongs in the commit message. | review only: no PHP tool counts sentences, and the add-on is small enough for a reviewer to see |

## Design

| Rule | Enforced by |
|---|---|
| **Single responsibility.** A class changes for one reason. `KonnekWebhooksSigner` signs and nothing else. | the size limits above as a proxy; the rest is review only |
| **A named concept gets a type.** When an array, string or boolean travels through more than one method as a concept (a delivery's answer, a failure reason), it becomes a small `final` class or an enum. | PHPStan `level: max` forces the array shape; the rest is review only |
| **Throw, do not return a sentinel.** A failure that the caller cannot continue after is an exception (`KonnekWebhooksSender::post` throws `RuntimeException` when curl cannot start). Existing sentinels such as status `0` stay until the code around them is touched. | review only |
| **Catch only what you can handle.** One catch-all is allowed: `KonnekWebhooksFailedCountLabel::afterEntryPoint` catches `Throwable`, because a page must load whatever went wrong. It logs and carries a comment saying so. | `phpmd.xml` `EmptyCatchBlock` for the empty catch; the rest is review only |
| **Name repeated values.** A value used twice is a constant (`GRACE_SECONDS`, `KEEP_SENT_DAYS`, `PAGE_SIZE`). HTTP status codes in `KonnekWebhooksSender::reasonFor` read better as named constants. | review only: PHPMD 3 has no magic-number rule |
| **Use PHP's own parser, encoder and hash.** `json_decode`, `hash_hmac`, `escapeshellarg`, `htmlspecialchars`. Never hand-roll one. | review only |
| **Collaborators arrive through the constructor** in new classes that hold state. A static helper is for pure functions (`KonnekWebhooksSigner::signature`) and thin wrappers around SuiteCRM. | review only |
| **Liskov.** A class that extends SuiteCRM's (`Basic`, `SugarController`, `SugarView`) keeps the parent's method signatures and contract. | integration tests (a broken override fails the run) |
| **Interface segregation, open/closed.** Add an interface when two production classes implement it. With one implementation, use the class. | review only: no tool counts implementations (see the open question in [MODULES.md](MODULES.md#open-questions)) |
| **Validation placement.** A controller reads the request and checks its shape. A rule about the data itself (an address starts with `http://` or `https://`) lives in the class that owns the data, as in `KonnekWebhooksSubscriptionForm::errors`. | `deptrac.yaml`: core has no edge to `RequestInput`; the rest is review only |
| **Dependencies.** The add-on has no runtime dependencies. Do not add one. | `composer.json` `require` holds only `php`; the zip is the folder `suitecrm-webhooks/` and the `LICENSE` (`build-suitecrm-webhooks.sh`) |

## Refactoring

| Rule | Enforced by |
|---|---|
| **Measure first.** Run `bash run-integration-tests.sh` before and after. A refactor starts and ends green. | review only: process |
| **Prove it dead, then delete.** Before you remove code, find every caller, including SuiteCRM's by-name calls (hook methods, `action_*`, `bean_implements`). | review only |
| **An interface with one implementation and one caller: delete it.** | review only |
| **A static helper with one caller in another class: fold it into that class.** | review only |
| **Duplicated code gets one copy.** | review only: no duplicate-code tool is installed |
| **Two names for one thing: keep one.** A method whose body only forwards its arguments to a sibling is a second name. | review only |
| **Leftovers go in the same change.** When a change removes the last use of a helper, a constant, a test row or a doc sentence, remove that too. | PHPStan and PHPMD find unused private members; the rest is review only |
| **Run changes in small batches**, each one green before the next. | review only: process |
