// S1 Freiplatz-Abfrage in Stufen, optional S5 Dauerlast (BOOK_RATE > 0, eine Stufe, lange Dauer).
//
// LEVELS        Anzahl gleichzeitiger Mitglieder je Stufe (Standard 250,500,1000,1500,2000,3000)
// STAGE_MINUTES Dauer je Stufe (Standard 5)
// INTERVAL      Abfrage-Intervall in Sekunden wie im Formular (Standard 15)
// BOOK_RATE     zusätzlich Buchungen je Sekunde von zufälligen Mitgliedern (Standard 0)
import { TREND_STATS, availability, book, control, controlScenario, memberForVu, randomMember, sleep, summary } from './lib.js';

const levels = (__ENV.LEVELS || '250,500,1000,1500,2000,3000').split(',').map(Number);
const stageMinutes = Number(__ENV.STAGE_MINUTES || 5);
const interval = Number(__ENV.INTERVAL || 15);
const bookRate = Number(__ENV.BOOK_RATE || 0);

const stages = [];
for (const level of levels) {
    stages.push({ duration: '30s', target: level }); // ramp
    stages.push({ duration: `${stageMinutes * 60 - 30}s`, target: level }); // hold
}
stages.push({ duration: '30s', target: 0 });
const total = levels.length * stageMinutes * 60 + 30;

const scenarios = {
    polling: { executor: 'ramping-vus', startVUs: 0, stages, gracefulRampDown: '20s', exec: 'poll' },
    ...controlScenario(),
};
if (bookRate > 0) {
    scenarios.bookings = {
        executor: 'constant-arrival-rate',
        rate: bookRate,
        timeUnit: '1s',
        duration: `${total}s`,
        preAllocatedVUs: Math.max(5, bookRate * 5),
        maxVUs: Math.max(20, bookRate * 20),
        exec: 'booking',
    };
}

export const options = {
    summaryTrendStats: TREND_STATS,
    scenarios,
    thresholds: {
        'http_req_duration{name:plaetze}': ['p(95)<300', 'p(99)<1000', { threshold: 'p(95)<5000', abortOnFail: true, delayAbortEval: '1m' }],
        'http_req_duration{name:trip}': ['p(95)<800'],
        'http_req_duration{name:buchen}': ['p(95)<2000'],
        'http_req_duration{name:control}': ['p(95)<1000'],
        http_req_failed: ['rate<0.001', { threshold: 'rate<0.05', abortOnFail: true, delayAbortEval: '1m' }],
    },
};

export function poll() {
    const member = memberForVu();
    if (__ITER === 0) sleep(Math.random() * interval); // spread like real browsers
    availability(member);
    sleep(interval);
}

export function booking() {
    book(randomMember(), 2);
}

export { control };

export const handleSummary = summary(bookRate > 0 ? 's5-soak' : 's1-availability');
