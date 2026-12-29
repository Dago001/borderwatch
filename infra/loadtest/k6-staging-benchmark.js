/**
 * BORDERWATCH Staging Load & Stress Benchmark Suite (k6) — EXT-05
 *
 * Synthetic workload only. Run ONLY against a dedicated staging environment
 * seeded with synthetic accounts (never against live agency systems).
 *
 * Usage:
 *   k6 run -e TARGET_URL=https://staging.borderwatch.example \
 *          -e OFFICER_EMAIL=officer.north@pilot.test \
 *          -e OFFICER_PASSWORD='...' \
 *          infra/loadtest/k6-staging-benchmark.js
 */
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate, Trend } from 'k6/metrics';

const TARGET_URL = (__ENV.TARGET_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const OFFICER_EMAIL = __ENV.OFFICER_EMAIL || 'officer.north@pilot.test';
const OFFICER_PASSWORD = __ENV.OFFICER_PASSWORD || '';

const errorRate = new Rate('bw_error_rate');
const incidentReadDuration = new Trend('bw_incident_read_ms', true);
const incidentWriteDuration = new Trend('bw_incident_write_ms', true);
const geoDuration = new Trend('bw_geospatial_ms', true);

export const options = {
  stages: [
    { duration: __ENV.RAMP_UP || '30s', target: Number(__ENV.VUS || 15) },
    { duration: __ENV.HOLD || '1m', target: Number(__ENV.VUS || 15) },
    { duration: __ENV.RAMP_DOWN || '15s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.02'],
    bw_error_rate: ['rate<0.02'],
    bw_incident_read_ms: ['p(95)<500', 'p(99)<1200'],
    bw_incident_write_ms: ['p(95)<800', 'p(99)<1800'],
    bw_geospatial_ms: ['p(95)<700', 'p(99)<1500'],
  },
};

export function setup() {
  const healthRes = http.get(`${TARGET_URL}/api/v1/health`, {
    headers: { Accept: 'application/json' },
  });
  check(healthRes, {
    'health endpoint returns 200': (r) => r.status === 200,
    'database reports ok': (r) => r.json('database') === 'ok',
  });

  if (!OFFICER_PASSWORD) {
    return { token: null };
  }

  const loginRes = http.post(
    `${TARGET_URL}/api/v1/auth/login`,
    JSON.stringify({
      email: OFFICER_EMAIL,
      password: OFFICER_PASSWORD,
      device_name: 'k6-staging-benchmark',
    }),
    {
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
    },
  );

  check(loginRes, { 'setup officer login succeeded': (r) => r.status === 200 });
  return { token: loginRes.status === 200 ? loginRes.json('access_token') : null };
}

export default function (data) {
  // 1. Health endpoint probe
  const health = http.get(`${TARGET_URL}/api/v1/health`, {
    headers: { Accept: 'application/json' },
  });
  const okHealth = check(health, { 'health 200': (r) => r.status === 200 });
  errorRate.add(!okHealth);

  if (data.token) {
    const authHeaders = {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      Authorization: `Bearer ${data.token}`,
    };

    // 2. Paginated Incident List (org-node ABAC scoped)
    const listRes = http.get(`${TARGET_URL}/api/v1/incidents?per_page=25`, { headers: authHeaders });
    incidentReadDuration.add(listRes.timings.duration);
    const okList = check(listRes, { 'incidents list 200': (r) => r.status === 200 });
    errorRate.add(!okList);

    // 3. Dashboard Summary
    const dashRes = http.get(`${TARGET_URL}/api/v1/dashboard/summary`, { headers: authHeaders });
    const okDash = check(dashRes, { 'dashboard summary 200': (r) => r.status === 200 });
    errorRate.add(!okDash);

    // 4. Geospatial GeoJSON Query (MySQL 8.4 Spatial SRID 4326)
    const geoRes = http.get(`${TARGET_URL}/api/v1/geospatial/incidents`, { headers: authHeaders });
    geoDuration.add(geoRes.timings.duration);
    const okGeo = check(geoRes, { 'geospatial 200': (r) => r.status === 200 });
    errorRate.add(!okGeo);

    // 5. Controlled Incident Write (10% of iterations, idempotent synthetic record)
    if (__ITER % 10 === 0) {
      const nowIso = new Date().toISOString();
      const idemKey = `k6-${__VU}-${__ITER}-${Date.now()}`;
      const writeRes = http.post(
        `${TARGET_URL}/api/v1/incidents`,
        JSON.stringify({
          category_code: 'officer_patrol_log',
          title: `Synthetic k6 Patrol Check VU-${__VU}-${__ITER}`,
          description: 'Automated synthetic staging load-test observation.',
          border_area: 'Synthetic Load Sector',
          occurred_at: nowIso,
          reported_at: nowIso,
          latitude: 12.1 + (__VU % 5) * 0.01,
          longitude: 8.5 + (__ITER % 5) * 0.01,
        }),
        {
          headers: Object.assign({}, authHeaders, { 'Idempotency-Key': idemKey }),
        },
      );
      incidentWriteDuration.add(writeRes.timings.duration);
      const okWrite = check(writeRes, { 'incident create 201': (r) => r.status === 201 });
      errorRate.add(!okWrite);
    }
  }

  sleep(1);
}
