# Modules and boundaries

Which code may name which other code: what deptrac enforces today, and the layout planned for later. For people and coding agents who add, move or rename a class.

## Words

| Word | Means | Example |
|---|---|---|
| shell | A file SuiteCRM loads by a fixed name or path | `modules/KonnekWebhookSubscriptions/controller.php` |
| core | The add-on's own logic: everything in `suitecrm-webhooks/include/` except the hook registry | `KonnekWebhooksSender` |
| layer | A group of classes that deptrac checks as one unit | `Core`, `Bean` |
| SuiteCRM class | A class SuiteCRM ships and the add-on names | `BeanFactory`, `SugarBean` |

## Enforced today

The add-on has no namespaces. SuiteCRM loads files by path and expects fixed global class names, so `deptrac.yaml` cuts the layers by directory and class name. `check.sh` runs deptrac with `--fail-on-uncovered`.

| Layer | Holds | May name |
|---|---|---|
| `Core` | `suitecrm-webhooks/include/*` except the hook registry and the subscription form | `SuiteCrm`, `Bean`, `Form` |
| `Hooks` | `include/KonnekWebhooksHookRegistry.php` | `SuiteCrm`, `Core` |
| `Form` | `include/KonnekWebhooksSubscriptionForm.php`: the rules a subscription must meet to be saved | `SuiteCrm`, `Bean` |
| `Bean` | `modules/*/KonnekWebhook*.php` | `Hooks`, `Form`, `SuiteCrm` |
| `Script` | `scripts/*` (the uninstall script) | `Core`, `Hooks`, `SuiteCrm` |
| `Controller` | `modules/*/controller.php` | `Core`, `Bean`, `Form`, `SuiteCrm`, `RequestInput` |
| `View` | `modules/*/views/*` | `Core`, `Bean`, `Form`, `SuiteCrm`, `RequestInput` |
| `Tests` | `tests/*` | `TestTooling` |
| `SuiteCrm` | A fixed list of SuiteCRM classes (a `classNameRegex`) | nothing |
| `TestTooling` | `GuzzleHttp`, `PHPUnit`, `Psr`, `Symfony`, `Testcontainers` | nothing |
| `RequestInput` | `$_GET`, `$_POST`, `$_REQUEST` | nothing |

| Rule | Enforced by |
|---|---|
| Every class sits in a layer. A class in no layer fails the run. | `check.sh` step "deptrac": `deptrac analyse --config-file=deptrac.yaml --fail-on-uncovered` |
| Core names no controller and no view. The screens depend on core, never the reverse. | `deptrac.yaml` ruleset `Core: [SuiteCrm, Bean, Form]` |
| Core reads no request input. A controller or view reads `$_POST` or `$_REQUEST` and hands the values over (`KonnekWebhooksSettings::errors($_POST)`). | `deptrac.yaml`: `Core` has no edge to `RequestInput` (analyser types `class_superglobal`, `function_superglobal`) |
| A bean names the hook registry, the subscription form and SuiteCRM, no other add-on logic. The subscription's `save` applies the form's rules, so that no way into SuiteCRM saves what the edit form refuses. | `deptrac.yaml` ruleset `Bean: [Hooks, Form, SuiteCrm]` |
| A controller and a view name core, beans, the form and SuiteCRM. They never name each other. | `deptrac.yaml` rulesets `Controller`, `View` |
| Tests name test tooling only: no add-on class. The add-on never names a test class. | `deptrac.yaml` ruleset `Tests: [TestTooling]`; no layer lists `Tests` |
| A SuiteCRM class the add-on starts to name is added to layer `SuiteCrm` on purpose. | `deptrac.yaml` header comment; an unlisted class is "uncovered" |

## Names SuiteCRM fixes

These names cannot change, because SuiteCRM derives behavior from them.

| Name | Where | Why fixed |
|---|---|---|
| Bean `class` and `path` | `manifest.php` `installdefs.beans` | SuiteCRM loads the bean from there |
| `controller.php`, `views/view.<name>.php` | `modules/<Module>/` | SuiteCRM builds the class name from the module and file name |
| Logic hook entry `[order, label, file, class, method]` | `KonnekWebhooksHookRegistry::entry` | SuiteCRM calls it by name |
| Files copied to `custom/include/konnek_webhooks/` | `manifest.php` `installdefs.copy` | Every `require_once 'custom/include/konnek_webhooks/X.php'` depends on it |

Enforced by: `bash run-integration-tests.sh` installs the built zip through the Module Loader of a real SuiteCRM 8 (and, with `--suitecrm-7`, 7.15), so a renamed class or path fails there.

## Where new code goes

| You add | Put it in | Notes |
|---|---|---|
| Logic | `include/KonnekWebhooks<Name>.php`, a `final class` | Begins with the `sugarEntry` guard. Loaded with `require_once 'custom/include/konnek_webhooks/...'`. |
| A screen or an action | `modules/<Module>/views/` or `controller.php` | Reads request input here and nowhere else. |
| A new SuiteCRM class to call | Add it to layer `SuiteCrm` in `deptrac.yaml` | Declare its signature in `phpstan/suitecrm.stub` if PHPStan cannot infer it. |

The `sugarEntry` guard (`if (!defined('sugarEntry') || !sugarEntry) { die(...); }`) opens every PHP file except `manifest.php`. Review only: no check looks for it.

## Target layout (not yet applied)

This part is a plan. It needs a restructure step that nobody has done. Until then, the layers above are the only enforced boundaries. Nothing in this section is checked today.

### Why change

Core names SuiteCRM classes directly (`DBManagerFactory::getInstance()` in `KonnekWebhooksSender`, `BeanFactory` in `KonnekWebhooksDispatcher`). So no logic can run outside a booted SuiteCRM, and deptrac cannot tell the add-on's public surface from its details.

### Shape

One module is one namespace under `Konnek\Webhooks`. Two modules: `Subscription` and `Delivery`. Names below are proposals.

```
suitecrm-webhooks/
|-- include/                  shells only: global classes SuiteCRM names (hook targets, send_delivery.php), plus autoload.php
|-- modules/<Module>/         shells: bean, controller, views, vardefs, metadata keep SuiteCRM's names
`-- src/                      copied to custom/include/konnek_webhooks/src
    |-- Delivery/             namespace Konnek\Webhooks\Delivery = the public API of the module
    |   `-- Internal/         everything else of the module (rules, ports, adapters)
    |       |-- SuiteCrm/     the only code naming SuiteCRM classes
    |       `-- Curl/         the HTTP adapter
    |-- Subscription/         same shape
    `-- Support/              utility namespace: any module may name it, it names no module
```

Proposed split of today's classes:

| Module | Classes |
|---|---|
| `Subscription` | `KonnekWebhookSubscription` (bean), `KonnekWebhooksSubscriptionForm`, `KonnekWebhooksHookRegistry`, `KonnekWebhooksModules` |
| `Delivery` | `KonnekWebhooksDispatcher`, `KonnekWebhooksDeliveries`, `KonnekWebhooksPayload`, `KonnekWebhooksSender`, `KonnekWebhooksSigner`, `KonnekWebhooksReasons`, `KonnekWebhooksPurge`, `KonnekWebhooksFailedCountLabel`, `KonnekWebhooksTestMessage`, `KonnekWebhooksKeyRenewal`, `KonnekWebhooksSettings` |

`TestMessage`, `KeyRenewal` and `Settings` could go either way. `TestMessage` calls `Sender`, `Sender` calls `KeyRenewal`, and `Settings` feeds `Sender` and `Purge`. So they sit in `Delivery`. That keeps one direction: `Delivery` names `Subscription`'s public API, never the reverse.

### Rules after the restructure

| Rule | Enforcement after the restructure |
|---|---|
| The root namespace of a module is its public API. Nothing outside the module, including another module, names its `Internal`. | deptrac: one layer per module root, one per `Internal`; no outside edge to `Internal` |
| Adapters (`Internal\SuiteCrm`, `Internal\Curl`) may name `Internal` and the module's public namespace. `Internal` never names an adapter. Name an adapter after its technology, never `Service` or `Impl`. | deptrac ruleset |
| A public namespace names no SuiteCRM class and reads no `$GLOBALS`, `$_POST` or `$_GET`. Only `Internal\SuiteCrm` and the shells do. | deptrac `SuiteCrm` layer plus a `superglobal` collector |
| `Support` names no module. | deptrac: `Support` has no outgoing edge |
| `Delivery` may name `Subscription`. `Subscription` never names `Delivery`. No cycles. | deptrac ruleset for the direction; a cycle is found by reading the ruleset (review only) |
| Only the module that owns `konnek_webhook_deliveries` (or `_subscriptions`) writes SQL against it. Others ask through its public API. Today `KonnekWebhooksSender`, `KonnekWebhooksDispatcher` and `KonnekWebhooksPurge` all name the deliveries table. | review only: no tool reads SQL strings |
| A class that does not name SuiteCRM can be loaded and run in a PHPUnit process. That is what makes a unit suite possible (see [TESTING.md](TESTING.md#unit-tests-and-mutation-testing)). | review only |
| The class-per-file name matches the PSR-4 path under `src/`. | `composer dump-autoload --strict-psr` (not in `check.sh` yet) |

### Ports

A port is an interface that the code needing something declares and another class implements. Rule: an interface needs two production implementations. With one, delete the interface and use the class. Enforcement: review only, because no tool counts implementations.

### Autoloader and installing

- The Module Loader copies `<basepath>/src` next to `include/` (one more `installdefs.copy` entry in `manifest.php`).
- A short `include/autoload.php` registers one `spl_autoload_register` for `Konnek\Webhooks\` and is `require_once`d from every shell that loads add-on code today.
- Composer's autoloader is for dev tools only. The zip carries no `vendor/`.
- The integration suite already installs and uninstalls through the Module Loader, so it proves that `src/` arrives and goes.

### Open questions

1. **A port with one implementation at the SuiteCRM boundary.** The two-implementation rule would forbid a `SuiteCrmRecords`-style interface. But that seam is what lets pure logic run without SuiteCRM, and an in-memory fake would be its second implementation. Decide: allow this one exception, or write no unit tests and rely on the integration suite.
2. **Can SuiteCRM load namespaced hook, bean and controller classes?** SuiteCRM's page on [logic hooks](https://docs.suitecrm.com/developer/core-framework/logic-hooks/) is silent on namespaces. A spike must prove it first: one integration test that installs a zip with a namespaced hook class (slot 4 of the entry) and a namespaced bean. Until then the hook shell, bean, controllers and views stay global, as they are.
3. **If the spike fails.** Fall back to class-name prefixes (`KonnekWebhooksDelivery*`) with deptrac name collectors. That cannot express "public versus `Internal`", so the boundaries would rest on naming alone.
4. **Where `TestMessage`, `KeyRenewal` and `Settings` live.** The split above puts them in `Delivery`. Confirm during the restructure.
