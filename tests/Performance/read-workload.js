'use strict';

const os = require('node:os');
const { performance } = require('node:perf_hooks');

const baseUrl = process.env.RIVORA_BENCHMARK_BASE_URL;
if (!baseUrl) {
  throw new Error('Set RIVORA_BENCHMARK_BASE_URL to a local Rivora URL.');
}

const base = new URL(baseUrl);
if (
  !['http:', 'https:'].includes(base.protocol)
  || !['127.0.0.1', '::1', 'localhost'].includes(base.hostname)
  || base.username !== ''
  || base.password !== ''
  || base.search !== ''
  || base.hash !== ''
) {
  throw new Error('The read workload benchmark only accepts a loopback URL without credentials.');
}

const routes = [
  { name: 'health', path: 'health.php' },
  { name: 'discussion_feed', path: 'discussions.php?sort=latest' },
  { name: 'search', path: 'api/search.php?q=demo' },
];
const concurrencyLevels = [10, 50, 100, 250];
const roundsPerLevel = 2;

function percentile(values, percentileValue) {
  if (values.length === 0) {
    return 0;
  }

  const sorted = [...values].sort((left, right) => left - right);
  const index = Math.max(0, Math.ceil(sorted.length * percentileValue) - 1);
  return Number(sorted[index].toFixed(2));
}

async function request(route) {
  const startedAt = performance.now();
  try {
    const response = await fetch(new URL(route.path, base), {
      method: 'GET',
      headers: { accept: 'text/html,application/json' },
      redirect: 'manual',
      signal: AbortSignal.timeout(15000),
    });
    await response.arrayBuffer();
    return {
      route: route.name,
      durationMs: performance.now() - startedAt,
      status: response.status,
      ok: response.status >= 200 && response.status < 300,
    };
  } catch (error) {
    return {
      route: route.name,
      durationMs: performance.now() - startedAt,
      status: 0,
      ok: false,
      errorType: error instanceof Error ? error.name : 'UnknownError',
    };
  }
}

async function run() {
  const stages = [];
  let totalFailures = 0;
  let totalRequests = 0;

  for (const concurrency of concurrencyLevels) {
    const observations = [];
    const stageStartedAt = performance.now();

    for (let round = 0; round < roundsPerLevel; round += 1) {
      const batch = Array.from({ length: concurrency }, (_, index) => (
        request(routes[(index + round) % routes.length])
      ));
      observations.push(...await Promise.all(batch));
    }

    const elapsedMs = performance.now() - stageStartedAt;
    const failures = observations.filter((observation) => !observation.ok).length;
    totalFailures += failures;
    totalRequests += observations.length;

    const byRoute = Object.fromEntries(routes.map((route) => {
      const routeObservations = observations.filter((item) => item.route === route.name);
      const routeFailures = routeObservations.filter((item) => !item.ok).length;
      const latencies = routeObservations.map((item) => item.durationMs);
      return [route.name, {
        requests: routeObservations.length,
        failures: routeFailures,
        p50Ms: percentile(latencies, 0.50),
        p95Ms: percentile(latencies, 0.95),
        p99Ms: percentile(latencies, 0.99),
      }];
    }));

    stages.push({
      concurrency,
      requests: observations.length,
      failures,
      errorRatePercent: Number(((failures / observations.length) * 100).toFixed(2)),
      elapsedMs: Number(elapsedMs.toFixed(2)),
      requestsPerSecond: Number((observations.length / (elapsedMs / 1000)).toFixed(2)),
      latencyMs: {
        p50: percentile(observations.map((item) => item.durationMs), 0.50),
        p95: percentile(observations.map((item) => item.durationMs), 0.95),
        p99: percentile(observations.map((item) => item.durationMs), 0.99),
      },
      routes: byRoute,
    });
  }

  console.log(JSON.stringify({
    benchmark: 'rivora-read-only-http-v1',
    runtime: process.version,
    platform: `${os.platform()}-${os.arch()}`,
    logicalCpus: os.availableParallelism(),
    requestMethods: ['GET'],
    routeNames: routes.map((route) => route.name),
    roundsPerConcurrency: roundsPerLevel,
    totalRequests,
    totalFailures,
    totalErrorRatePercent: Number(((totalFailures / totalRequests) * 100).toFixed(2)),
    stages,
  }, null, 2));

  if (totalFailures / totalRequests > 0.01) {
    process.exitCode = 1;
  }
}

run().catch((error) => {
  console.error(error instanceof Error ? error.message : 'Benchmark failed.');
  process.exitCode = 1;
});
