// Concurrency proof: N customers all try to buy the LAST few units at the same instant.
// Correct behaviour: exactly `stock` orders succeed (201), everyone else gets a clean 409, nothing oversold.
//   php artisan load:prepare --users=50 --stock=5
//   PHP_CLI_SERVER_WORKERS=8 php artisan serve        (or use docker compose / nginx + php-fpm)
//   k6 run -e BASE=http://localhost:8000/api/v1 load/oversell.js
//   php artisan load:verify
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';

const BASE = __ENV.BASE || 'http://localhost:8000/api/v1';
const data = JSON.parse(open('./.generated/tokens.json'));

const created = new Counter('orders_created');
const rejected = new Counter('orders_rejected_out_of_stock');
const unexpected = new Counter('orders_unexpected_status');

export const options = {
  scenarios: {
    race: { executor: 'per-vu-iterations', vus: data.users.length, iterations: 1, maxDuration: '2m' },
  },
  thresholds: {
    // The whole point: never more successful orders than units in stock.
    orders_created: [`count<=${data.stock}`],
    orders_unexpected_status: ['count==0'],
  },
};

export function setup() {
  return { startAt: Date.now() + 8000 };   // gives every VU time to fill its cart, then all fire together
}

export default function (ctx) {
  const user = data.users[__VU - 1];
  const headers = { Authorization: `Bearer ${user.token}`, 'Content-Type': 'application/json' };

  const add = http.put(`${BASE}/cart/items`, JSON.stringify({ menu_item_id: data.limited_item_id, quantity: 1 }), { headers });
  check(add, { 'in cart': (r) => r.status === 200 });

  const wait = (ctx.startAt - Date.now()) / 1000;
  if (wait > 0) sleep(wait);

  const res = http.post(
    `${BASE}/orders`,
    JSON.stringify({ address_id: user.address_id, payment_method: 'cod' }),
    { headers: { ...headers, 'Idempotency-Key': `race-${__VU}-${ctx.startAt}` } },
  );

  if (res.status === 201) created.add(1);
  else if (res.status === 409) rejected.add(1);
  else unexpected.add(1);
}
