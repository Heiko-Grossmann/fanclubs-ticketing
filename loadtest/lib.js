// Shared helpers for the k6 load tests (docs/performance.md, loadtest/README.md).
import http from 'k6/http';
import encoding from 'k6/encoding';
import { check, sleep } from 'k6';
import { SharedArray } from 'k6/data';
import { Counter, Trend } from 'k6/metrics';

// trend statistics shown in the summary and written to the JSON
export const TREND_STATS = ['med', 'p(95)', 'p(99)', 'max'];

export const BASE_URL = (__ENV.BASE_URL || 'http://laravel.test').replace(/\/$/, '');

// HTTP basic auth in front of staging: only via environment, never in a file.
const basic = __ENV.BASIC_USER
    ? { Authorization: `Basic ${encoding.b64encode(`${__ENV.BASIC_USER}:${__ENV.BASIC_PASS || ''}`)}` }
    : {};

// Sessions written by `php artisan app:loadtest-seed` (role, slug, trip_id, category_ids, cookie_name, cookie).
const sessions = new SharedArray('sessions', () => {
    const lines = open(__ENV.SESSIONS || '/data/sessions.csv').split('\n').filter((l) => l.trim() !== '');
    const header = lines.shift().split(',');
    return lines.map((line) => {
        const values = line.split(','); // values never contain commas (cookie is base64)
        const row = {};
        header.forEach((h, i) => (row[h] = (values[i] || '').replace(/^"|"$/g, '')));
        row.categories = row.category_ids.split('|').filter(Boolean);
        return row;
    });
});

export const members = sessions.filter((s) => s.role === 'member');
export const admins = sessions.filter((s) => s.role === 'admin');

/** Session of the current virtual user (VU 1 = first member, wraps around). */
export function memberForVu() {
    if (members.length === 0) throw new Error('Keine Mitglieder-Sitzungen in der CSV.');
    return members[(__VU - 1) % members.length];
}

export function randomMember() {
    return members[Math.floor(Math.random() * members.length)];
}

function headers(session, extra = {}) {
    return Object.assign(
        { Cookie: `${session.cookie_name}=${encodeURIComponent(session.cookie)}`, 'User-Agent': 'k6 load test' },
        basic,
        extra,
    );
}

export function tripUrl(session) {
    return `${BASE_URL}/${session.slug}/fahrten/${session.trip_id}`;
}

export const bookingDuration = new Trend('booking_duration', true);
export const bookingOk = new Counter('booking_ok');
export const bookingRejected = new Counter('booking_rejected');

export function home(session) {
    const res = http.get(`${BASE_URL}/${session.slug}`, { headers: headers(session), redirects: 0, tags: { name: 'home' } });
    check(res, { 'home 200': (r) => r.status === 200 });
    return res;
}

export function tripPage(session) {
    const res = http.get(tripUrl(session), { headers: headers(session), redirects: 0, tags: { name: 'trip' } });
    check(res, { 'trip 200': (r) => r.status === 200 });
    return res;
}

export function availability(session) {
    const res = http.get(`${tripUrl(session)}/plaetze`, {
        headers: headers(session, { Accept: 'application/json' }),
        redirects: 0,
        tags: { name: 'plaetze' },
    });
    check(res, { 'plaetze 200': (r) => r.status === 200 });
    return res;
}

/** Books 1..maxTickets member tickets in a random category, like the form does. */
export function book(session, maxTickets = 4) {
    const page = tripPage(session);
    const match = page.body && page.body.match(/name="_token" value="([^"]+)"/);
    if (!match) {
        bookingRejected.add(1, { reason: 'no_form' });
        return null;
    }

    const count = 1 + Math.floor(Math.random() * maxTickets);
    const category = session.categories[Math.floor(Math.random() * session.categories.length)];
    const form = { _token: match[1], consent: '1', keep_together: Math.random() < 0.5 ? '1' : '0' };
    for (let i = 0; i < count; i++) {
        form[`tickets[${i}][category_id]`] = category;
        form[`tickets[${i}][first_name]`] = 'Last';
        form[`tickets[${i}][last_name]`] = `Test ${__VU}-${__ITER}-${i}`;
        form[`tickets[${i}][email]`] = `ticket-${__VU}-${__ITER}-${i}@example.test`;
        form[`tickets[${i}][is_member]`] = '1';
    }

    const res = http.post(`${tripUrl(session)}/buchen`, form, {
        headers: headers(session, { Referer: tripUrl(session) }),
        redirects: 0,
        tags: { name: 'buchen' },
    });
    bookingDuration.add(res.timings.duration);

    // success: redirect to the order on the trip page; validation errors redirect back without the anchor
    const ok = res.status === 302 && (res.headers.Location || '').endsWith('#bestellung');
    check(res, { 'buchen ok': () => ok });
    (ok ? bookingOk : bookingRejected).add(1, ok ? {} : { reason: String(res.status) });
    return res;
}

export function adminOrders(session) {
    const res = http.get(`${BASE_URL}/${session.slug}/admin/fahrten/${session.trip_id}/bestellungen`, {
        headers: headers(session),
        redirects: 0,
        tags: { name: 'admin_bestellungen' },
    });
    check(res, { 'admin 200': (r) => r.status === 200 });
    return res;
}

/** Sleeps until the given epoch milliseconds (returns immediately if past). */
export function sleepUntil(epochMs) {
    const wait = (epochMs - Date.now()) / 1000;
    if (wait > 0) sleep(wait);
}

/** Optional control request against another environment (e.g. production) while testing. */
export function controlScenario() {
    if (!__ENV.CONTROL_URL) return {};
    return {
        control: {
            executor: 'constant-arrival-rate',
            rate: 1,
            timeUnit: '10s',
            duration: __ENV.CONTROL_DURATION || '15m',
            preAllocatedVUs: 1,
            exec: 'control',
        },
    };
}

export function control() {
    const auth = __ENV.CONTROL_USER
        ? { Authorization: `Basic ${encoding.b64encode(`${__ENV.CONTROL_USER}:${__ENV.CONTROL_PASS || ''}`)}` }
        : {};
    const res = http.get(__ENV.CONTROL_URL, { headers: auth, tags: { name: 'control' } });
    check(res, { 'control 200': (r) => r.status === 200 });
}

/** Writes the summary as JSON next to the scripts and prints the usual text summary. */
export function summary(name) {
    return (data) => {
        const stamp = new Date().toISOString().replace(/[:.]/g, '-');
        return {
            [`/scripts/results/${name}-${stamp}.json`]: JSON.stringify(data, null, 2),
            stdout: textSummary(data),
        };
    };
}

function textSummary(data) {
    const m = data.metrics;
    const line = (label, metric) => {
        if (!metric) return '';
        const v = metric.values;
        return `${label.padEnd(28)} p50=${fmt(v.med)}  p95=${fmt(v['p(95)'])}  p99=${fmt(v['p(99)'])}  max=${fmt(v.max)}\n`;
    };
    const fmt = (ms) => (ms === undefined ? '-' : `${Math.round(ms)}ms`);
    let out = '\n';
    for (const name of ['home', 'trip', 'plaetze', 'buchen', 'admin_bestellungen', ...(__ENV.CONTROL_URL ? ['control'] : [])]) {
        out += line(name, m[`http_req_duration{name:${name}}`]);
    }
    out += line('alle Anfragen', m.http_req_duration);
    const failed = m.http_req_failed ? (m.http_req_failed.values.rate * 100).toFixed(2) : '-';
    out += `Fehlerquote                  ${failed} %\n`;
    out += `Buchungen ok / abgelehnt     ${m.booking_ok?.values.count ?? 0} / ${m.booking_rejected?.values.count ?? 0}\n`;
    out += `Anfragen gesamt              ${m.http_reqs?.values.count ?? 0} (${(m.http_reqs?.values.rate ?? 0).toFixed(1)}/s)\n`;
    return out;
}

export { sleep };
