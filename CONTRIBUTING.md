# Contributing

Thanks for considering a contribution. ApexDocs aims to stay small, framework
agnostic, and pleasant to use. Please keep changes aligned with that.

## Getting set up

```bash
git clone https://github.com/anilkumarthakur60/apexdocs
cd apexdocs
composer install
vendor/bin/pest
```

You need PHP 8.2+ locally. The CI matrix runs 8.2, 8.3, 8.4, 8.5, and 8.6 against
Laravel 12 and 13. Laravel 13 needs PHP 8.3 or newer and Laravel 12
supports PHP up to 8.5, so those pairs are skipped on 8.2 and 8.6.

The committed `composer.lock` tracks the newest supported stack, which puts its
floor at PHP 8.3. On 8.2, run `composer update` instead of `composer install`
and you will get the Laravel 12 line.

## What to send

- **Bug fixes**: always welcome. Include a Pest test that fails without your
  change.
- **New features**: open an issue first so we can align on scope. The core
  ships intentionally lean; framework specifics live in bridges, and the
  documentation UI lives in `Http\UiRenderer` with its palette in `Http\Theme`.
- **Documentation**: corrections, clarifications, and examples are always
  welcome and don't require an issue.

## What to avoid

- New runtime dependencies. The core requires `phpstan/phpdoc-parser`,
  `symfony/yaml`, and three PSR interface packages, with zero framework
  packages. Adding to that list needs strong justification.
- Tooling sprawl. The project uses Pest only. CI runs `composer ci`
  (`php -l` over every file, the Pest suite, and `composer audit`); it does not
  run PHPStan, Pint, Rector, or Infection. Style is enforced by review.
- Breaking changes to the public API (`ApexDocs\ApexDocs`, `ApexDocs\Config`,
  `ApexDocs\Contract\*`, `ApexDocs\Attribute\*`) without a deprecation cycle.
  Internals (`Generator/`, `Extractor/`, `Http/`) carry no BC promise.

## Pull request flow

1. Fork and create a topic branch off `main`.
2. Make the change. Add or update tests in `tests/Unit/` or `tests/Feature/`.
3. Run `vendor/bin/pest` locally and check it is green.
4. Open the PR with a clear description: what changed, why, and any tradeoff
   you considered. Link the issue if one exists.
5. CI will run the test matrix. Reviews typically happen within a week.

## Commit messages

Conventional Commit prefixes are preferred but not required:

- `feat:` new feature
- `fix:` bug fix
- `docs:` docs only
- `refactor:` no behaviour change
- `test:` test only
- `chore:` infrastructure / repo hygiene

Squash-merge is the default, so write the final commit message in the PR body.

## Security issues

Do not file a public issue. See `SECURITY.md`.

## Releasing

Maintainers only.

1. Move the `[Unreleased]` section of `CHANGELOG.md` under a new version
   heading with today's date, and add the compare/release links at the bottom.
2. Note any breaking change in `UPGRADING.md`, with the migration step.
3. `composer ci` must be green.
4. Tag and push: `git tag v0.2.0 && git push origin main --tags`.

Pushing a SemVer tag triggers `.github/workflows/release.yml`, which publishes a
GitHub Release using that CHANGELOG section as the body. Packagist picks the tag
up through the GitHub webhook, with no manual step.
