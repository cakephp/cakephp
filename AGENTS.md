# AGENTS.md

This repository contains the CakePHP framework core (`cakephp/cakephp`). Consider how each
change affects applications and plugins that use or extend the framework.

See the CakePHP Book for [coding conventions](https://book.cakephp.org/latest/contributing/cakephp-coding-conventions.html),
[contributing code](https://book.cakephp.org/latest/contributing/code.html) and
[backwards compatibility](https://book.cakephp.org/latest/contributing/backwards-compatibility.html).

## Choose the target branch first

For new work, determine the stable major `N` from the upstream repository's default branch.
For an existing PR, check its base branch.

| Change | Target branch |
|---|---|
| Bugfix or performance improvement | Current stable branch (`N.x`) |
| Backwards-compatible feature | Next minor branch (`N.next`) |
| Intentional breaking change | Next major branch (`(N+1).x`) |

Branch from the intended target. Split fixes and features that target different branches
into separate PRs.

## Branch-specific requirements

- Check the target branch's `composer.json` for dependencies, scripts and the minimum PHP
  version. Use modern language features and built-in APIs supported by that minimum.
- Follow the branch's `phpcs.xml`, `phpstan.neon.dist`, `tests/phpstan.neon` and `rector.php`.
  Check `.github/workflows/ci.yml` for tool setup, additional checks and database drivers.
- Verify that the APIs you plan to use exist on the target branch.

## Upward merges

- Preserve the behavior of incoming fixes and adapt the implementation to the destination
  branch. Check whether the affected code has moved or the bug is already fixed there.
- Do not restore APIs or compatibility layers the destination branch deliberately removed.
  Resolve conflicts using the intended behavior and tests from both branches.
- Run the destination branch's tests and quality checks. Keep this file version-independent.

## Backwards compatibility

Patch releases fix bugs or improve performance. Minor releases add compatible features.
Reserve breaking changes for a major release and follow its migration plan.
Classes, methods and properties marked `@internal` or `@experimental` carry no BC promise.

| Allowed in a minor | Major only |
|---|---|
| Add a public or protected property | Remove a public property |
| Add a public or protected method | Remove a public method |
| Move a method to a parent class | Reduce a method's visibility |
| Add a new argument **with a default value** | Add a new required argument |
| Change a return type to `void` | Remove a default value from an argument |
| Rename a class or method, keeping the old name working | Remove a class, interface or trait |
| Remove a protected member (avoid when possible) | Make a class `final` or `abstract` |

- Keep existing interface signatures unchanged outside a major. Minor releases may add methods.
- Keep public parameter names stable for callers using named arguments. Preserve parameter
  order, defaults and return behavior. Consider subclass overrides before changing a signature.
- Document new optional arguments and any protected member removals in the migration guide.
- Preserve configuration keys, event names, callback signatures and argument order.

### Deprecations

- Deprecate APIs in a minor release and remove them in the next major. Include the release
  introducing the deprecation and a replacement, when available, in `@deprecated`.
- Follow the component's existing pattern. Where runtime detection is possible, call
  `Cake\Core\deprecationWarning()` with the same version and explain how to migrate.
- Document deprecations in the migration guide. When moving or renaming classes, check
  compatibility aliases with `php contrib/validate-deprecation-aliases.php`.

## Scope and simplicity

- Follow the surrounding code and check for existing framework functionality before adding APIs.
- Choose the simplest change that solves the problem. Add abstractions, interfaces or options
  only for a concrete use case. Avoid pass-through methods and splitting methods solely for length.
- Keep unrelated cleanup, renaming and formatting out of the diff.

## Coding conventions

Use the CakePHP ruleset for formatting. Run `composer cs-fix` on affected files as needed.
In templates, use `<?= $name ?>` for output and alternative syntax (`if (...):` / `endif;`) for
control structures.

### Control flow

- Return or throw early on failure to keep the happy path unindented.
- Assign values before testing them in a condition.
- Keep ternaries on one line and avoid nesting them. Use `if`/`else` for longer expressions.
- Always use braces, even for one-statement bodies.

### Comparisons and emptiness

- Compare strictly (`===`, `!==`). Explain deliberate loose comparisons in a comment.
- Keep the checked value on the left (`$this->config === null`).
- Use boolean coercion only when all falsy values mean the same thing. Compare explicitly
  when `null`, `false`, `0`, `'0'`, `''` or `[]` have distinct meanings. Avoid `empty()` when zero is valid.
- Merge option defaults with `$options += $defaults`. Use `array_key_exists()` before merging
  when a missing key and an explicit `null` have different meanings.

### Types and signatures

- Start new PHP source files with `<?php` followed by `declare(strict_types=1);` on the next line.
- Use native parameter, property and return types where compatible with inherited contracts
  and existing callers. Keep optional parameters last. Avoid narrowing an API to satisfy a tool.
- Prefer constructor property promotion and `readonly` properties where the lifecycle permits.
- Use `static` for fluent returns where compatible. Document `@return $this` only when returning
  the same instance. Preserve immutability in `with*()` methods that return a modified copy.

### Extensibility

- Keep framework classes open for extension by default. Use `final` only when there is a clear
  reason to prevent inheritance.
- Prefer `protected` for methods that applications or plugins may reasonably need to override or
  reuse. Reserve `private` for implementation details that should remain isolated from subclasses.
- Avoid marking methods as `final` unless overriding them would break an essential invariant.
- Preserve existing extension points when refactoring.

### Naming

- Use short, descriptive camelBack names for methods and variables (`$userTable`, `getConfig()`).
- Classes, interfaces, traits, enums and enum cases use CamelCase.
- End new interface names with `Interface` and new trait names with `Trait`, as in
  `EventDispatcherInterface` and `EventDispatcherTrait`.
- Place new enums in an `Enum` subnamespace and omit the `Enum` suffix, as in
  `Cake\Utility\Fs\Enum\FinderMode`. Preserve existing public enum names outside major releases.
- Use `UPPER_SNAKE_CASE` for constants and `lower_snake_case.php` for files without classes.
- Always declare visibility explicitly (`public`, `protected`, `private`).
- Example hosts and emails use `example.com`, `example.org` or `example.net`.

### Docblocks and comments

- Write comments in English. Explain non-obvious decisions, constraints and edge cases.
  Avoid repeating what the code does.
- Keep class and method docblocks concise. Describe behavior and document relevant exceptions
  with `@throws`. Use `@inheritDoc` when the inherited description applies.
- Use fully qualified class names in docblocks. Preserve PHPStan and Psalm type information,
  including generics, array shapes and `class-string`. Avoid repeating native types without
  adding information.

## Tests and checks

### Writing tests

- Reproduce each bug with a failing test before fixing it. Cover new features, relevant edge
  cases, failure paths and existing behavior that must remain compatible.
- Test observable behavior through public APIs. Avoid reflection when a public entry point
  exercises the behavior. Do not weaken existing assertions to make a change pass.
- Extend nearby test cases and reuse CakePHP fixtures, helpers and data providers. Prefer
  Mockery when a test double is needed.
- Use `$this->deprecated()` to exercise deprecated code and assert its behavior.

### Running checks

Install static analysis tools with `composer stan-setup` if needed. Run the affected tests
first, then the full suite and checks for the target branch.

```bash
vendor/bin/phpunit tests/TestCase/ORM/EntityTest.php  # Replace with the affected test file
composer test
composer cs-check
composer stan
```

- For test changes, install the PHPStan PHPUnit extension as in CI and run `composer stan-tests`
  to analyze tests with `tests/phpstan.neon`.
- For PHP changes, run `composer rector-setup` if needed, then `composer rector-check`.
  Review the dry run before applying fixes. Keep temporary tool dependencies out of commits.
- Run additional lint and validation steps enabled in the target branch's CI workflow.

Tests run against in-memory SQLite by default. When changing database or ORM behavior, use
`DB_URL` (see `phpunit.xml.dist`) to run the affected tests against each driver whose behavior
changes. Record the drivers you tested in the PR.

Fix analysis errors at their source. Avoid unnecessary casts and ignore rules. If a tool
limitation requires a suppression, scope it narrowly and explain why. Only update baselines
when explicitly requested, using the PHP version that runs the corresponding analysis in CI.

### Split packages

Components with their own `src/<Package>/composer.json` ship independently. Check runtime
dependencies against that manifest. When changing constraints, follow the branch's split
package checks, including `php contrib/validate-split-packages.php` where enabled.

## Commits and PRs

- Make one logical change per commit. Explain what changed and why, and reference any issue.
- Keep AI tools out of commit author and co-author fields and omit tool session trailers.
- Run `git diff --check` to catch whitespace errors before committing.
- Rebase onto the target branch before opening the PR.
- Write for human reviewers. Explain the problem the PR solves or the feature it introduces
  and why it matters. A few sentences are usually enough.
- When helpful, show one or two short examples of how to use the feature or how behavior changed.
- Skip file-by-file summaries, implementation walkthroughs, redundant checklists and generic
  introductions or closing statements. Let the diff speak for itself.
- Document new public APIs and user-facing changes in the [CakePHP Book](https://github.com/cakephp/docs).
  Link the companion documentation PR from the core PR when available.
