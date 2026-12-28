// Realistic write traffic: browse -> add to cart -> place a COD order (unique Idempotency-Key per attempt).
//   php artisan load:prepare --users=50
//   k6 run -e BASE=http://localhost:8000/api/v1 load/checkout.js
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';

const BASE = __ENV.BASE || 'http://localhost:8000/api/v1';
const data = JSON.parse(open('./.generated/tokens.json'));
const checkoutTime = new Trend('checkout_duration', true);

export const options = {
  stages: [
    { duration: '20s', target: 10 },
    { duration: '60s', target: Math.min(40, data.users.length) },
    { duration: '20s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checkout_duration: ['p(95)<800'],
    'http_req_duration{kind:browse}': ['p(95)<250'],
  },
};

export default function () {
  const user = data.users[(__VU - 1) % data.users.length];
  const headers = { Authorization: `Bearer ${user.token}`, 'Content-Type': 'application/json' };

  http.get(`${BASE}/restaurants`, { tags: { kind: 'browse' } });

  const cart = http.put(
    `${BASE}/cart/items`,
    JSON.stringify({ menu_item_id: data.plenty_item_id, quantity: 2 }),
    { headers, tags: { kind: 'cart' } },
  );
  check(cart, { 'cart updated': (r) => r.status === 200 });

  const key = `k6-${__VU}-${__ITER}-${Date.now()}`;
  const order = http.post(
    `${BASE}/orders`,
    JSON.stringify({ address_id: user.address_id, payment_method: 'cod' }),
    { headers: { ...headers, 'Idempotency-Key': key }, tags: { kind: 'checkout' } },
  );
  checkoutTime.add(order.timings.duration);
  check(order, { 'order created': (r) => r.status === 201 });

  sleep(Math.random());
}
