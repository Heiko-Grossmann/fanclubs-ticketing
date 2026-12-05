// S0 Grundlinie: one user, 20x each page, no load. Booking must be open (seed with --start-in=0).
import { TREND_STATS, admins, adminOrders, availability, book, home, memberForVu, members, sleep, summary, tripPage } from './lib.js';

const ROUNDS = Number(__ENV.ROUNDS || 20);

export const options = {
    summaryTrendStats: TREND_STATS,
    scenarios: { baseline: { executor: 'per-vu-iterations', vus: 1, iterations: 1, maxDuration: '15m' } },
    thresholds: {
        'http_req_duration{name:home}': ['p(95)<800'],
        'http_req_duration{name:trip}': ['p(95)<800'],
        'http_req_duration{name:plaetze}': ['p(95)<300'],
        'http_req_duration{name:buchen}': ['p(95)<2000'],
        'http_req_duration{name:admin_bestellungen}': ['p(95)<2000'],
        http_req_failed: ['rate<0.001'],
    },
};

export default function () {
    const member = memberForVu();
    for (let i = 0; i < ROUNDS; i++) {
        home(member);
        tripPage(member);
        availability(member);
        sleep(0.5);
    }
    // bookings from different members (limit 10 tickets each, throttle 10/min per account)
    for (let i = 0; i < ROUNDS; i++) {
        book(members[i % members.length], 1);
        sleep(0.5);
    }
    if (admins.length > 0) {
        for (let i = 0; i < ROUNDS; i++) {
            adminOrders(admins[0]);
            sleep(0.5);
        }
    }
}

export const handleSummary = summary('s0-baseline');
