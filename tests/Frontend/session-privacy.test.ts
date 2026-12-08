import assert from 'node:assert/strict';
import test from 'node:test';
import {
    CHANNEL_NAME,
    createBrowserEnvironment,
    createSessionPrivacy,
    readSessionMarker,
    readSignalMessage,
    SESSION_HEADER,
    type NoticeCode,
    type PrivacyEnvironment,
    type SessionSignal,
} from '../../resources/js/lib/session-privacy.ts';

// Synthetic markers only. They stand in for the opaque per-sign-in values Laravel issues.
const MARKER_A = 'synthetic-marker-user-a';
const MARKER_B = 'synthetic-marker-user-b';

type Call = [string, ...unknown[]];

function fakeEnvironment(online = true): PrivacyEnvironment & { calls: Call[]; online: boolean; named(name: string): Call[] } {
    const calls: Call[] = [];

    return {
        calls,
        online,
        named: (name) => calls.filter(([call]) => call === name),
        isOnline() {
            return this.online;
        },
        reload: (notice?: NoticeCode) => calls.push(notice === undefined ? ['reload'] : ['reload', notice]),
        revalidate: () => calls.push(['revalidate']),
        flushPrefetchCache: () => calls.push(['flushPrefetchCache']),
        clearHistory: () => calls.push(['clearHistory']),
        lock: (notice: NoticeCode) => calls.push(['lock', notice]),
        showNotice: (notice: NoticeCode) => calls.push(['showNotice', notice]),
        clearNotice: () => calls.push(['clearNotice']),
        broadcast: (signal: SessionSignal) => calls.push(['broadcast', signal]),
    };
}

const page = (marker: string | null) => ({ name: 'synthetic', session_marker: marker });
const visit = (method: string) => ({ method, headers: {} as Record<string, string> });

test('echoes the sign-in marker on every visit and sends none when signed out', () => {
    const signedIn = createSessionPrivacy(MARKER_A, fakeEnvironment());
    const read = visit('get');
    const write = visit('post');

    assert.equal(signedIn.beforeVisit(read), true);
    assert.equal(signedIn.beforeVisit(write), true);
    assert.deepEqual(read.headers, { [SESSION_HEADER]: MARKER_A });
    assert.deepEqual(write.headers, { [SESSION_HEADER]: MARKER_A });

    const guestVisit = visit('post');
    assert.equal(createSessionPrivacy(null, fakeEnvironment()).beforeVisit(guestVisit), true);
    assert.deepEqual(guestVisit.headers, {});
});

test('same-tab Back and Forward revalidate restored private pages with the server', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    // A restored page of the same sign-in is shown, then refreshed from the server.
    privacy.onPopState();
    privacy.onNavigate(page(MARKER_A));
    assert.deepEqual(env.calls, [['revalidate']]);

    // A restored guest page needs no check and does not count as a logout.
    privacy.onPopState();
    privacy.onNavigate(page(null));
    assert.deepEqual(env.calls, [['revalidate']]);
    assert.equal(privacy.marker, MARKER_A);
    assert.equal(privacy.locked, false);
});

test('a restored private page of another sign-in is hidden and reloaded, never shown', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(null, env);

    // Signed out in this tab, then Back to a private page from the earlier sign-in.
    privacy.onPopState();
    privacy.onNavigate(page(MARKER_A));

    // The page is hidden before anything else happens. The reload carries no notice, as the session may be valid.
    assert.deepEqual(env.calls, [['lock', 'checking'], ['clearHistory'], ['reload']]);
    assert.equal(privacy.locked, true);
    assert.equal(privacy.marker, null);
});

test('a new visit after a history event treats the next page as a server response', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onPopState();
    privacy.beforeVisit(visit('post'));
    privacy.onNavigate(page(null));

    assert.deepEqual(env.calls, [['flushPrefetchCache'], ['broadcast', 'session-ended']]);
    assert.equal(privacy.marker, null);
});

test('cross-tab logout hides private UI at once and reloads as the current session', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onSignal('session-ended');

    assert.deepEqual(env.calls, [
        ['lock', 'checking'],
        ['clearHistory'],
        ['reload', 'session-ended'],
    ]);
    assert.equal(privacy.locked, true);

    // Nothing can be sent from the locked page, and later signals do not reload again.
    assert.equal(privacy.beforeVisit(visit('post')), false);
    privacy.onSignal('session-changed');
    assert.equal(env.named('reload').length, 1);
});

test('signals are ignored by signed-out tabs and when malformed', () => {
    const guestEnv = fakeEnvironment();
    createSessionPrivacy(null, guestEnv).onSignal('session-ended');
    assert.deepEqual(guestEnv.calls, []);

    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);
    privacy.onSignal('logout-everything');
    privacy.onSignal({ type: 'session-ended' });
    assert.deepEqual(env.calls, []);

    assert.equal(readSignalMessage({ type: 'session-ended' }), 'session-ended');
    assert.equal(readSignalMessage({ type: 'session-changed', marker: MARKER_A }), 'session-changed');
    assert.equal(readSignalMessage({ type: 'reload' }), null);
    assert.equal(readSignalMessage('session-ended'), null);
    assert.equal(readSignalMessage(null), null);
});

test('switching from user A to user B flushes caches, tells other tabs, and reloads', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onNavigate(page(MARKER_B));

    assert.deepEqual(env.calls, [
        ['flushPrefetchCache'],
        ['broadcast', 'session-changed'],
        ['lock', 'checking'],
        ['clearHistory'],
        ['reload', 'session-ended'],
    ]);
});

test('logout and login in this tab flush caches and tell other tabs without reloading', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onNavigate(page(null));
    privacy.onNavigate(page(MARKER_B));
    privacy.onNavigate(page(MARKER_B));

    assert.deepEqual(env.calls, [
        ['flushPrefetchCache'],
        ['broadcast', 'session-ended'],
        ['flushPrefetchCache'],
        ['broadcast', 'session-changed'],
    ]);
    assert.equal(privacy.marker, MARKER_B);
    assert.equal(privacy.locked, false);
});

test('an expired session or stale write reloads the page and is never replayed', () => {
    for (const response of [
        { status: 419, stale: false },
        { status: 409, stale: true },
    ]) {
        const env = fakeEnvironment();
        const privacy = createSessionPrivacy(MARKER_A, env);

        assert.equal(privacy.onInvalidResponse(response), true);
        // A reload is a GET of the current URL. No write is resent, and nothing else is requested.
        assert.deepEqual(env.calls, [
            ['lock', 'checking'],
            ['clearHistory'],
            ['reload', 'session-ended'],
        ]);
    }

    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);
    assert.equal(privacy.onInvalidResponse({ status: 409, stale: false }), false);
    assert.equal(privacy.onInvalidResponse({ status: 500, stale: false }), false);
    assert.deepEqual(env.calls, []);
});

test('offline writes are refused without queueing, and offline reads may still try', () => {
    const env = fakeEnvironment(false);
    const privacy = createSessionPrivacy(MARKER_A, env);
    const write = visit('PUT');

    assert.equal(privacy.beforeVisit(write), false);
    assert.deepEqual(write.headers, {});
    assert.deepEqual(env.calls, [['showNotice', 'offline-write']]);

    assert.equal(privacy.beforeVisit(visit('get')), true);

    // Coming back online does not resend the refused write.
    env.online = true;
    privacy.onOnline();
    assert.deepEqual(env.calls, [['showNotice', 'offline-write'], ['clearNotice']]);
});

test('a network failure warns without retrying the write', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    assert.equal(privacy.onNetworkError(), true);
    assert.deepEqual(env.calls, [['showNotice', 'network-error']]);

    privacy.onOffline();
    assert.deepEqual(env.calls.at(-1), ['showNotice', 'offline']);
    assert.equal(env.named('reload').length, 0);
    assert.equal(env.named('revalidate').length, 0);
});

test('a back-forward cache restoration while offline stays hidden until a single reload online', () => {
    const env = fakeEnvironment(false);
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onPageShow(false);
    assert.deepEqual(env.calls, []);

    privacy.onPageShow(true);
    assert.deepEqual(env.calls, [['lock', 'offline'], ['clearHistory']]);
    assert.equal(privacy.locked, true);

    env.online = true;
    privacy.onOnline();
    privacy.onOnline();
    assert.deepEqual(env.calls, [['lock', 'offline'], ['clearHistory'], ['clearNotice'], ['reload'], ['clearNotice']]);
});

test('a back-forward cache restoration online is hidden and reloaded, and guest pages are left alone', () => {
    const env = fakeEnvironment();
    createSessionPrivacy(MARKER_A, env).onPageShow(true);
    assert.deepEqual(env.calls, [['lock', 'checking'], ['clearHistory'], ['reload']]);

    const guestEnv = fakeEnvironment();
    createSessionPrivacy(null, guestEnv).onPageShow(true);
    assert.deepEqual(guestEnv.calls, []);
});

test('delayed responses after the page is locked never reveal data or reload twice', () => {
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);

    privacy.onSignal('session-ended');
    privacy.onNavigate(page(MARKER_A));
    privacy.onNavigate(page(MARKER_B));
    assert.equal(privacy.onInvalidResponse({ status: 419, stale: false }), true);
    assert.equal(privacy.onNetworkError(), true);

    assert.deepEqual(env.calls, [
        ['lock', 'checking'],
        ['clearHistory'],
        ['reload', 'session-ended'],
    ]);
    assert.equal(privacy.marker, MARKER_A);
});

test('every lock forgets this tab history key before reloading, so no earlier page can be decrypted and shown', () => {
    // The key lives in this tab's sessionStorage, so a logout or switch in another tab never removes it.
    const triggers: Array<[string, boolean, (privacy: ReturnType<typeof createSessionPrivacy>) => void]> = [
        ['cross-tab signal', true, (privacy) => privacy.onSignal('session-ended')],
        ['stale write 409', true, (privacy) => privacy.onInvalidResponse({ status: 409, stale: true })],
        ['expired session 419', true, (privacy) => privacy.onInvalidResponse({ status: 419, stale: false })],
        ['user switch seen in this tab', true, (privacy) => privacy.onNavigate(page(MARKER_B))],
        [
            'restored page of another sign-in',
            true,
            (privacy) => {
                privacy.onPopState();
                privacy.onNavigate(page(MARKER_B));
            },
        ],
        ['bfcache restoration online', true, (privacy) => privacy.onPageShow(true)],
        ['bfcache restoration offline', false, (privacy) => privacy.onPageShow(true)],
    ];

    for (const [name, online, trigger] of triggers) {
        const env = fakeEnvironment(online);
        trigger(createSessionPrivacy(MARKER_A, env));

        const order = env.calls.map(([call]) => call);
        assert.equal(env.named('clearHistory').length, 1, `${name}: the key is forgotten exactly once`);
        assert.ok(order.indexOf('lock') < order.indexOf('clearHistory'), `${name}: private UI is hidden first`);

        if (online) {
            assert.ok(order.indexOf('clearHistory') < order.indexOf('reload'), `${name}: the key is gone before the reload`);
        }
    }

    // Same-tab sign-in changes are cleared by the server response itself, and a same-sign-in restoration keeps history.
    const env = fakeEnvironment();
    const privacy = createSessionPrivacy(MARKER_A, env);
    privacy.onPopState();
    privacy.onNavigate(page(MARKER_A));
    privacy.onNavigate(page(null));
    assert.equal(env.named('clearHistory').length, 0);
});

test('reads only non-empty string markers from page props', () => {
    assert.equal(readSessionMarker({ session_marker: MARKER_A }), MARKER_A);
    assert.equal(readSessionMarker({ session_marker: '' }), null);
    assert.equal(readSessionMarker({ session_marker: 42 }), null);
    assert.equal(readSessionMarker({}), null);
    assert.equal(readSessionMarker(undefined), null);
});

test('cross-tab messages carry only the signal name, and a tab ignores its own and malformed messages', async () => {
    const received: SessionSignal[] = [];
    let signalArrived: () => void = () => undefined;
    const otherTab = new BroadcastChannel(CHANNEL_NAME);
    const env = createBrowserEnvironment({} as HTMLElement, {
        revalidate: () => undefined,
        flushPrefetchCache: () => undefined,
        clearHistory: () => undefined,
    });

    env.listen((signal) => {
        received.push(signal);
        signalArrived();
    });

    try {
        const message = new Promise<unknown>((resolve) => {
            otherTab.onmessage = (event: MessageEvent) => resolve(event.data);
        });

        env.broadcast('session-ended');
        assert.deepEqual(await message, { type: 'session-ended' });

        // Messages are delivered in order, so the malformed one is processed before the valid one arrives.
        const arrived = new Promise<void>((resolve) => {
            signalArrived = resolve;
        });
        otherTab.postMessage({ type: 'not-a-signal' });
        otherTab.postMessage({ type: 'session-changed' });
        await arrived;

        // The tab's own 'session-ended' broadcast and the malformed message were not delivered as signals.
        assert.deepEqual(received, ['session-changed']);
    } finally {
        otherTab.close();
        env.dispose();
    }
});

test('creating the browser environment calls nothing back, and signals reach only a listener attached afterwards', async () => {
    const otherTab = new BroadcastChannel(CHANNEL_NAME);
    const env = createBrowserEnvironment({} as HTMLElement, {
        revalidate: () => assert.fail('revalidate must not run during creation'),
        flushPrefetchCache: () => assert.fail('flushPrefetchCache must not run during creation'),
        clearHistory: () => assert.fail('clearHistory must not run during creation'),
    });
    const received: SessionSignal[] = [];
    let signalArrived: () => void = () => undefined;
    const arrived = new Promise<void>((resolve) => {
        signalArrived = resolve;
    });

    try {
        // Attached in the same synchronous turn as creation, as app.tsx does after building the controller.
        env.listen((signal) => {
            received.push(signal);
            signalArrived();
        });

        otherTab.postMessage({ type: 'session-changed' });
        await arrived;
        assert.deepEqual(received, ['session-changed']);
    } finally {
        otherTab.close();
        env.dispose();
    }
});
