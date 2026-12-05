// S2 Buchungsstart (Hauptszenario), auch S3 (ein großer Fanclub) und S4 (Warteliste):
// das Szenario hängt von den Testdaten ab (app:loadtest-seed --fanclubs/--members/--quota).
//
// START_AT  Buchungsstart als ISO-Zeit, wie ihn app:loadtest-seed ausgibt, z. B. 2026-12-10T19:30:00+01:00 (Pflicht)
// MEMBERS   Anzahl der beteiligten Mitglieder (Standard: alle aus der CSV)
// RELOAD    Anteil, der zum Start die Seite neu lädt (Standard 0.8, innerhalb RELOAD_WINDOW s, Standard 10)
// BOOK      Anteil, der bucht (Standard 0.5, innerhalb BOOK_WINDOW s, Standard 180), je 1–MAX_TICKETS Tickets (Standard 4)
// AFTER     Minuten nach dem Start, bis der Lauf endet (Standard 10)
// INTERVAL  Abfrage-Intervall in Sekunden (Standard 15)
import { TREND_STATS, availability, book, control, controlScenario, members, sleep, sleepUntil, summary, tripPage } from './lib.js';

if (!__ENV.START_AT) throw new Error('START_AT fehlt (Buchungsstart aus app:loadtest-seed).');
const startAt = Date.parse(__ENV.START_AT);
if (Number.isNaN(startAt)) throw new Error(`START_AT ist keine gültige Zeit: ${__ENV.START_AT}`);

const count = Math.min(Number(__ENV.MEMBERS || members.length), members.length);
const reload = Number(__ENV.RELOAD || 0.8);
const reloadWindow = Number(__ENV.RELOAD_WINDOW || 10);
const bookShare = Number(__ENV.BOOK || 0.5);
const bookWindow = Number(__ENV.BOOK_WINDOW || 180);
const maxTickets = Number(__ENV.MAX_TICKETS || 4);
const after = Number(__ENV.AFTER || 10);
const interval = Number(__ENV.INTERVAL || 15);

const endAt = startAt + after * 60 * 1000;
const maxDuration = `${Math.ceil((endAt - Date.now()) / 1000) + 120}s`;

export const options = {
    summaryTrendStats: TREND_STATS,
    scenarios: {
        members: { executor: 'per-vu-iterations', vus: count, iterations: 1, maxDuration, exec: 'member' },
        ...controlScenario(),
    },
    thresholds: {
        'http_req_duration{name:plaetze}': ['p(95)<300', 'p(99)<1000'],
        'http_req_duration{name:trip}': ['p(95)<800', { threshold: 'p(95)<5000', abortOnFail: true, delayAbortEval: '1m' }],
        'http_req_duration{name:buchen}': ['p(95)<2000', 'p(99)<5000'],
        'http_req_duration{name:control}': ['p(95)<1000'],
        http_req_failed: ['rate<0.001', { threshold: 'rate<0.05', abortOnFail: true, delayAbortEval: '1m' }],
    },
};

/** Polls until `until` with the form interval; returns early if the run ends. */
function pollUntil(session, until) {
    while (Date.now() + interval * 1000 < until) {
        availability(session);
        sleep(interval);
    }
    sleepUntil(until);
}

export function member() {
    const session = members[(__VU - 1) % members.length];

    // waiting on the trip page before the start (form polls; a closed trip answers {open:false})
    if (Date.now() < startAt) {
        tripPage(session);
        sleep(Math.random() * interval);
        pollUntil(session, startAt);
    }

    // "Jetzt geöffnet – Seite neu laden"
    if (Math.random() < reload) {
        sleep(Math.random() * reloadWindow);
        tripPage(session);
    }

    if (Math.random() < bookShare) {
        const bookAt = startAt + Math.random() * bookWindow * 1000;
        pollUntil(session, bookAt);
        book(session, maxTickets);
    }

    // the open form keeps polling until the end of the run
    pollUntil(session, endAt);
}

export { control };

export const handleSummary = summary('s2-booking-start');
