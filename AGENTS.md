# AGENTS.md

This repository is the CakePHP framework core (`cakephp/cakephp`). Changes here ship to every
CakePHP application, so the backwards-compatibility promise below decides what is allowed.

Sources this file condenses (read them when a case is not covered here):

- Coding conventions: https://book.cakephp.org/latest/contributing/cakephp-coding-conventions.html
- Contributing code / target branch: https://book.cakephp.org/latest/contributing/code.html#choosing-where-your-changes-will-be-merged-into
- Backwards compatibility: https://book.cakephp.org/latest/contributing/backwards-compatibility.html

## Choose the target branch first

The base branch of a PR cannot be changed after it is opened, so decide it before writing code.
Branches follow a fixed scheme relative to the current major `N`; the examples show it while
5.x is current.

| Change | Branch | Currently |
|---|---|---|
| Bugfix: corrects behaviour of the current release, adds no functionality | `N.x` (default branch) | `5.x` |
| New feature or addition, fully backwards compatible | `N.next` | `5.next` |
| Breaking change to existing behaviour or API | `(N+1).x` | `6.x` |

Branch your work from the same branch you will target. When a change mixes a fix and a
feature, split it into separate PRs per branch. Check the target branch's PHP requirement in
`composer.json` before using a newer language feature or built-in API.

## Backwards compatibility

Breaking changes land only in a major release. Minor releases (`N.next`) add features without
breaking compatibility; patch releases (`N.x`) fix bugs or improve performance and add nothing new.
Classes, methods and properties marked `@internal` or `@experimental` carry no BC promise.

What a minor release may do to existing code:

| Allowed in a minor | Major only |
|---|---|
| Add a public or protected property | Remove a public property |
| Add a public or protected method | Remove a public method |
| Move a method to a parent class | Reduce a method's visibility |
| Add a new argument **with a default value** | Add a new required argument |
| Change a return type to `void` | Remove a default value from an argument |
| Rename a class or method, keeping the old name working | Remove a class, interface or trait |
| Remove a protected property/method (avoid; document in the migration guide) | Make a class `final` or `abstract` |

Interfaces keep their existing method signatures outside a major; new methods may be added in a
minor. Configuration that applications already use keeps working unchanged.

To retire an API, deprecate it in a minor release and remove it in the next major. A deprecation
has two parts, both required:

```php
/**
 * @deprecated 5.3.0 Use hasValue() instead.
 */
public function isEmpty(string $field): bool
{
    deprecationWarning('5.3.0', 'isEmpty() is deprecated. Use hasValue() instead.');
    ...
}
```

The version is the release that introduces the deprecation, i.e. the upcoming minor on `N.next` (e.g. `5.3.0` in the example above).

## Coding conventions

The base is PSR-12 plus the CakePHP ruleset in `phpcs.xml`. `composer cs-check` enforces the
mechanical rules (4-space indent, braces, spacing, line length of 120 hard / ~100 soft);
`composer cs-fix` repairs most of them. The rules below are the ones a sniffer cannot judge.

### Control flow

- Bail early: return or throw on the failure case at the top, keeping the happy path unindented.
- Assign before testing: `$value = $this->compute();` then `if ($value) {`.
- Ternaries fit on one line and are never nested; anything longer becomes `if`/`else`.
- Always use braces, even for one-statement bodies.

### Comparisons and emptiness

- Compare strictly (`===`, `!==`). A deliberate loose comparison gets a comment saying why.
- Null checks keep the checked value on the left: `$this->foo() === null`.
- Variables: rely on boolean coercion (`if ($var)`, `!$var`).
- Declared properties: compare against `null` (`$this->config === null`).
- Arrays with optional keys: merge defaults first (`$options += ['key' => null];`), then
  `$options['key'] !== null`.
- Reserve `empty()` for genuinely possibly-undefined values; on defined values it hides `'0'` and `0`.

### Types and signatures

- Every parameter, property and return carries a native type; parameters with defaults go last.
- Docblock types use fully qualified class names (`@param \Cake\ORM\Table $table`).
- Union types use `|`; accept both arrays and `\ArrayObject` as `array|\ArrayObject`.
- A fluent method declares `: static` and documents `@return $this`.
- Casts use the cast syntax: `(int)$var`, `(float)$var`, `(bool)$var`, `(string)$var`.

### Extensibility

- Keep framework classes open for extension by default. Use `final` only when there is a clear
  reason to prevent inheritance.
- Prefer `protected` for methods that applications or plugins may reasonably need to override or
  reuse. Reserve `private` for implementation details that should remain isolated from subclasses.
- Avoid marking methods as `final` unless overriding them would break an essential invariant.
- Preserve existing extension points when refactoring.

### Naming

- Methods and variables: camelBack (`$userTable`, `getConfig()`); descriptive but short.
- Classes, interfaces, traits, enums and enum cases use CamelCase.
- End new interface names with `Interface` and new trait names with `Trait`, as in
  `EventDispatcherInterface` and `EventDispatcherTrait`.
- Place new enums in an `Enum` subnamespace and omit the `Enum` suffix, as in
  `Cake\Utility\Fs\Enum\FinderMode`. Preserve existing public enum names on `5.x`.
- Constants: `UPPER_SNAKE_CASE`.
- Always declare visibility explicitly (`public`, `protected`, `private`).
- Class-less files: `lower_snake_case.php`.
- Example hosts and emails use `example.com`, `example.org` or `example.net`.

### Docblocks and comments

- Write comments in English. Explain non-obvious decisions, constraints and edge cases.
  Avoid repeating what the code does.
- Keep docblocks concise and meaningful. Describe the behavior without rephrasing the method name.
- Leave a blank line before every comment block except the first in a file.
- Use only these phpDocumentor tags besides type tags: `@deprecated`, `@example`, `@ignore`,
  `@internal`, `@link`, `@see`, `@since`, `@version`.

### Formatting details

- Multi-line calls: open parenthesis ends the line, one argument per line, closing parenthesis on
  its own line.
- Method chains: one call per line, indented one level.
- Closures: `function ($a) use ($b) {` with spaces around `use`.
- `require_once 'file.php';` without parentheses.
- Templates use long tags `<?php ?>`, short echo as `<?= $name ?>`, and the alternative syntax
  (`if (...):` / `endif;`) for control structures.

## Tests and checks

Every bugfix comes with a test that fails before the fix; every feature comes with tests covering
it. Before handing work back, run and get green:

```bash
composer cs-check                                  # coding standard
vendor/bin/phpunit tests/TestCase/<Area>/<File>Test.php   # the tests you touched, then `composer test`
composer stan                                      # PHPStan, Psalm and StructArmed
```

Install the static analysis tools with `composer stan-setup`. Use `composer stan-tests` for
test changes. It uses `tests/phpstan.neon` and the PHPStan PHPUnit extension installed in CI.
For PHP source changes, run `composer rector-check` after `composer rector-setup` to review
Rector's changes in dry-run mode.

Tests run against in-memory SQLite by default. When changing database or ORM behavior, use
`DB_URL` (see `phpunit.xml.dist`) to run the affected tests against each driver whose behavior
changes. Record the drivers you tested in the PR.

Regenerate static analysis baselines only when the task calls for it, using the PHP version
that runs the corresponding analysis in CI.

`src/<Package>/` directories are split into standalone packages (`cakephp/orm`, `cakephp/database`,
...). Code in a split package depends only on the packages listed in its own `composer.json`.
When changing a split package's dependencies, run `php contrib/validate-split-packages.php`
to check its Composer constraints against the root manifest.

## Commits and PRs

- One logical change per commit, message explaining what changed and why, referencing the issue
  (`#1234`) when there is one.
- Run `git diff --check` to catch whitespace errors before committing.
- Rebase onto the target branch before opening the PR.
- Write for human reviewers. Explain the problem the PR solves or the feature it introduces
  and why it matters. A few sentences are usually enough.
- When helpful, show one or two short examples of how to use the feature or how behavior changed.
- Skip file-by-file summaries, implementation walkthroughs, redundant checklists and generic
  introductions or closing statements. Let the diff speak for itself.
- Document new public APIs and user-facing changes in the [CakePHP Book](https://github.com/cakephp/docs).
  Link the companion documentation PR from the core PR when available.
