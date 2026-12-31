# Contributing to YourWordpressAd

Thanks for helping. This guide covers how to propose changes.

## Ground rules

- Be respectful. Assume good intent.
- Open an issue before large changes so the approach can be agreed first.
- Keep pull requests focused: one feature or fix per PR.
- Never commit secrets, real analytics data or personal data.

## Workflow

1. Fork the repository and create a branch from `main`: `feature/<short-name>` or `fix/<short-name>`.
2. Set up the development environment ([docs/DEVELOPMENT.md](docs/DEVELOPMENT.md)).
3. Make your change, with tests.
4. Run the checks:
   ```bash
   composer test      # PHPUnit (WordPress integration tests)
   composer lint      # PHP_CodeSniffer with WordPress Coding Standards
   npm run lint:js    # ESLint
   npm run build      # Make sure the admin app compiles
   ```
5. Update documentation (`docs/`, `README.md`) and add an entry under **Unreleased** in `CHANGELOG.md`.
6. Open a pull request against `main` describing **what** changed and **why**.

## Commit messages

Use the imperative mood with a short summary line (max ~72 characters), for example:

```
Add hour-of-day targeting to the delivery simulator
```

Reference issues with `Fixes #123` in the body when relevant.

## Coding standards

- PHP: [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/), PHP 8.1 syntax, namespaced classes under `YourWordpressAd\`, one class per file (PSR-4 under `includes/`).
- Escape late, sanitize early. Use `$wpdb->prepare()` for every query with variable input. Whitelist column names.
- Every REST route needs a `permission_callback` that checks a capability (or `__return_true` only for the public serve/track/click endpoints).
- JavaScript: `@wordpress/scripts` ESLint config, functional React components, `@wordpress/components` for UI, `@wordpress/i18n` for every string.
- All user-facing strings must be translatable with the `yourwordpressad` text domain.

## Tests

- Add or update tests in `tests/phpunit/integration/`. Use the factories in `tests/phpunit/TestCase.php`.
- Delivery and strategy tests must use a seeded `RandomSource` so results are deterministic.
- Do not add fake statistics to fixtures that could be mistaken for real data. Insert stats explicitly in the test that needs them.

## Licensing

By contributing you agree that your contributions are licensed under GPL-2.0-or-later.
