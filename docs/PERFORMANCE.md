# Performance and benchmark evidence

## Workload

The repository benchmark is a read-only HTTP smoke workload, not a capacity certification. `tests/Performance/read-workload.js` requests:

- `GET /health.php`
- `GET /discussions.php?sort=latest`
- `GET /api/search.php?q=demo`

It runs two batches at each concurrency level (10, 50, 100 and 250), for 820 requests total. Each request has a 15-second timeout. It records overall and per-route throughput, error rate, and P50/P95/P99 elapsed latency. A run fails when the total request error rate exceeds 1%. The target URL must be loopback and cannot contain credentials, query parameters or a fragment.

## CI environment

The workflow runs on `ubuntu-latest`, with PHP 8.2, Node.js 22, MariaDB 10.11 and PHP's single-process built-in HTTP server. The workload is run against the CI application and disposable database, not against the broken local XAMPP database. The concurrency values are concurrent client requests; they do not imply a multi-worker PHP configuration.

## Measurements and limitations

The verified baseline workflow runs 17, 18 and 19 succeeded, including the benchmark step in the `quality-and-database` job. The benchmark prints the measurements as JSON in the Actions log. Authorized raw-log access was unavailable during this review, so exact throughput, P50/P95/P99 and error-rate values cannot be recorded. A green job alone does not establish a numeric result or a safe capacity limit. No fixture or mock-server numbers are substituted.

To capture new values, run `npm run benchmark` against a healthy isolated local Rivora instance and retain the JSON output with the runtime and database details. Keep comparisons on the same workload and environment.

## Database query support

The schema includes indexes for public discussion ordering, category and author lists, pinned discussions, reply lists, votes, bookmarks, notification inboxes, report queues, user lookup, reset expiry, login throttling, audit lookup and daily views. The app uses prepared statements for filter values. The project does not include a separate query-plan report or a claim that every query has been profiled at scale.
