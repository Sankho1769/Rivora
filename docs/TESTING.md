# Testing and verification

## Test strategy

- PHPUnit unit tests cover session/redirect policy, migration statement parsing/safety, logging, password-reset mail and related helpers.
- PHPUnit integration tests exercise migrations, auth-version behavior, idempotent writes, concurrent duplicate submissions and health checks against only `rivora_test`.
- Playwright covers guest/member/admin journeys, account creation, discussion and reply operations, uploads, votes, bookmarks, reports, responsive navigation, theme switching and axe-core checks.
- PHPStan and PHPCS cover maintained PHP modules; Node checks validate JavaScript syntax.
- GitHub Actions provisions a disposable MariaDB 10.11 database, runs dependency checks and secret scanning, then runs the local HTTP browser suite and read-only benchmark.

## Local commands

Install development dependencies before running checks:

```powershell
composer install
npm ci
```

```powershell
composer test
composer test:integration
composer analyse
composer cs
node --check assets/js/app.js
node --check tests/E2E/rivora-journey.spec.js
npm run test:e2e
```

Integration tests skip unless their environment points to a database explicitly named `rivora_test`. Configure `RIVORA_TEST_DB_HOST`, `RIVORA_TEST_DB_PORT`, `RIVORA_TEST_DB_NAME`, `RIVORA_TEST_DB_USER` and `RIVORA_TEST_DB_PASSWORD`. The app-level health test also requires `RIVORA_DB_*` values for the same isolated database. Never point tests at a presentation database.

To run browser tests locally, start Rivora on loopback with the isolated test database and set `PLAYWRIGHT_BASE_URL`, for example `http://127.0.0.1:8080/`. Use synthetic account credentials and run `tools/ci-seed-admin.php` only with its explicit `rivora_test` guard. The complete reproducible sequence, including separate DB grants and migrations, is in `.github/workflows/ci.yml`.

The HTTP workload is read-only and accepts loopback URLs only:

```powershell
$env:RIVORA_BENCHMARK_BASE_URL = 'http://127.0.0.1:8080/'
npm run benchmark
Remove-Item Env:RIVORA_BENCHMARK_BASE_URL
```

## Verified results

Local static checks were rerun on 10 December 2026 after this documentation update. Since the change is docs and screenshot assets only, application checks run against the same source baseline, `b558262b8b1f317272209c46f379cb90393edaa7`.

| Check | Result on the baseline | Evidence / limitation |
| --- | --- | --- |
| GitHub Actions run 19 on `main` | PASS | Run `48573102108`; both quality/database and secret-scan jobs succeeded |
| GitHub Actions run 18 on hardening branch | PASS | Run `48572014353`; same two workflow jobs succeeded |
| Unit suite | PASS | 23 tests, 52 assertions |
| PHPStan | PASS | No errors |
| PHPCS | PASS | 24 files passed |
| PHP syntax | PASS | 67 project PHP files linted |
| JavaScript syntax | PASS | `assets/js/app.js` and the Playwright journey spec |
| Documentation links/images | PASS | 12 Markdown files checked; zero missing local targets |
| Integration suite on this workstation | BLOCKED | XAMPP MariaDB was unavailable; all 8 integration tests skipped without a connected isolated DB |
| Browser and accessibility suite | PASS in CI | Run 17 annotation reported 4 Playwright tests passed; runs 18 and 19 also passed their workflow jobs. Not rerun locally because no reachable database service was available. |
| Dependency audit and secret scan | PASS in CI | Composer/npm audit and Gitleaks steps are in the workflow; run 19 jobs succeeded |
| Exact benchmark metrics | BLOCKED | Successful workflow status is known, but raw job log output is not available in this checkout |

These checks were run before committing this documentation update. Check the resulting Actions run before describing the published commit as green.

## Isolation and cleanup

The CI scripts hard-code `rivora_test` as the only test target. Integration fixtures use synthetic emails under `example.invalid`, random test tokens and cleanup in test teardown. The CI pagination fixture refuses to duplicate its slug set. Do not run seeders against `rivora_db` or delete existing demo data to make tests pass.
