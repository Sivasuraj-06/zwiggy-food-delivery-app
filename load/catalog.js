// Read-heavy public traffic: browse, search, restaurant pages. Exercises the cache layer.
//   k6 run -e BASE=http://localhost:8000/api/v1 load/catalog.js
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Rate } from 'k6/metrics';

const BASE = __ENV.BASE || 'http://localhost:8000/api/v1';
const cacheHits = new Rate('cache_hit_rate');

export const options = {
  stages: [
    { duration: '20s', target: 20 },
    { duration: '40s', target: 100 },
    { duration: '20s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    http_req_duration: ['p(95)<250'],     // tune after your first run, then lock it in as a regression gate
    cache_hit_rate: ['rate>0.80'],
  },
};

const SLUGS = ['italian-den', 'mexicano', 'sushi-soul', 'indian-nation'];
const TERMS = ['pizza', 'biriyani', 'sushi', 'taco', 'pasta'];

export default function () {
  const pick = (a) => a[Math.floor(Math.random() * a.length)];
  const roll = Math.random();
  let res;

  if (roll < 0.4) {
    res = http.get(`${BASE}/restaurants?per_page=12`);
  } else if (roll < 0.7) {
    res = http.get(`${BASE}/restaurants/${pick(SLUGS)}`);
  } else if (roll < 0.9) {
    res = http.get(`${BASE}/restaurants?q=${pick(TERMS)}`);
  } else {
    res = http.get(`${BASE}/menu-items/search?q=${pick(TERMS)}`);
  }

  check(res, { 'status 200': (r) => r.status === 200 });
  if (res.headers['X-Cache']) cacheHits.add(res.headers['X-Cache'] === 'HIT');
  sleep(Math.random() * 0.5);
}
