// Browser-side session privacy for Bills.
//
// The server is authoritative: every Inertia request echoes the marker of the sign-in that rendered the page, and
// Laravel refuses requests from pages of another sign-in. This module keeps a tab from showing stale private data:
// - another tab's logout or user switch hides this tab's private UI and reloads it as the current user,
// - history and back-forward-cache restorations of private pages are revalidated with the server,
// - session expiry and stale writes reload the page instead of showing an error modal,
// - offline writes are refused, and no failed write is ever resent automatically.
//
// It never polls, never broadcasts credentials, session IDs, markers, or financial data, and keeps no queue of writes.
// The controller is pure and takes its browser effects as an environment, so it runs in Node tests.

export const SESSION_HEADER = 'X-Bills-Session';
export const STALE_HEADER = 'x-bills-session-stale';
export const CHANNEL_NAME = 'bills-session';
export const NOTICE_STORAGE_KEY = 'bills:privacy-notice';

export type SessionSignal = 'session-ended' | 'session-changed';
export type NoticeCode = 'session-ended' | 'offline-write' | 'network-error' | 'offline' | 'checking';

export const NOTICE_MESSAGES: Record<NoticeCode, string> = {
    'session-ended': 'Your session ended or changed in another tab, so the page was reloaded. Any change you were making was not saved.',
    'offline-write': 'You are offline, so nothing was sent. Bills never queues or resends changes. Try again when you are back online.',
    'network-error':
        'Bills could not reach the server. If you were saving a change, reload the page and check whether it was saved before trying again. Nothing is resent automatically.',
    offline: 'You are offline. Changes are not sent while offline, and nothing is queued or resent later.',
    checking: 'Checking your session…',
};

export interface PrivacyEnvironment {
    isOnline(): boolean;
    /** A full page load of the current URL, which is a GET. It never resubmits a form. */
    reload(notice?: NoticeCode): void;
    /** An Inertia GET of the current page, so the server can confirm the session and send current data. */
    revalidate(): void;
    flushPrefetchCache(): void;
    /**
     * Forgets this tab's history encryption key. The key lives in this tab's sessionStorage, so a logout or user
     * switch in another tab never removes it. Without it no earlier page can be decrypted, and Inertia fetches such a
     * page from the server as the current user instead of showing it.
     */
    clearHistory(): void;
    /** Hides all private UI until the page unloads or reloads. */
    lock(notice: NoticeCode): void;
    showNotice(notice: NoticeCode): void;
    clearNotice(): void;
    broadcast(signal: SessionSignal): void;
}

export interface VisitLike {
    method: string;
    headers: Record<string, string>;
}

export interface FailedResponseLike {
    status: number;
    stale: boolean;
}

export function readSessionMarker(props: Record<string, unknown> | undefined): string | null {
    const marker = props?.session_marker;

    return typeof marker === 'string' && marker !== '' ? marker : null;
}

export function isSessionSignal(value: unknown): value is SessionSignal {
    return value === 'session-ended' || value === 'session-changed';
}

export function readSignalMessage(data: unknown): SessionSignal | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const type = (data as { type?: unknown }).type;

    return isSessionSignal(type) ? type : null;
}

const isWrite = (method: string) => !['get', 'head'].includes(method.toLowerCase());

export function createSessionPrivacy(initialMarker: string | null, env: PrivacyEnvironment) {
    let marker = initialMarker;
    let locked = false;
    let restoring = false;
    let reloadWhenOnline = false;

    // The notice is shown after the reload. Restorations reload without one, because the session may still be valid.
    const lockAndReload = (notice?: NoticeCode) => {
        if (locked) {
            return;
        }

        locked = true;
        env.lock('checking');
        env.clearHistory();
        env.reload(notice);
    };

    return {
        get marker() {
            return marker;
        },

        get locked() {
            return locked;
        },

        /** Returns false to cancel the visit. */
        beforeVisit(visit: VisitLike): boolean {
            restoring = false;

            if (locked) {
                return false;
            }

            if (isWrite(visit.method) && !env.isOnline()) {
                env.showNotice('offline-write');

                return false;
            }

            if (marker !== null) {
                visit.headers[SESSION_HEADER] = marker;
            }

            return true;
        },

        /** Called when the browser restores an entry from session history (Back or Forward). */
        onPopState() {
            restoring = true;
        },

        onNavigate(props: Record<string, unknown> | undefined) {
            if (locked) {
                // A late response must never replace the locked screen with private data.
                return;
            }

            const next = readSessionMarker(props);

            if (restoring) {
                restoring = false;

                if (next === null) {
                    return;
                }

                // A restored private page is only history. Ask the server before trusting it.
                if (next === marker) {
                    env.revalidate();
                } else {
                    lockAndReload();
                }

                return;
            }

            if (next === marker) {
                return;
            }

            const previous = marker;
            marker = next;
            env.flushPrefetchCache();
            env.broadcast(next === null ? 'session-ended' : 'session-changed');

            if (previous !== null && next !== null) {
                // In-memory React state may still hold the previous user's data.
                lockAndReload('session-ended');
            }
        },

        /** Returns true when the failure was handled and Inertia's error modal must not appear. */
        onInvalidResponse(response: FailedResponseLike): boolean {
            if (locked) {
                return true;
            }

            if ((response.status === 409 && response.stale) || response.status === 419) {
                lockAndReload('session-ended');

                return true;
            }

            return false;
        },

        /** A network failure. The write may or may not have reached the server, so it is never retried. */
        onNetworkError(): boolean {
            if (!locked) {
                env.showNotice(env.isOnline() ? 'network-error' : 'offline-write');
            }

            return true;
        },

        onSignal(signal: unknown) {
            if (!isSessionSignal(signal) || locked || marker === null) {
                return;
            }

            lockAndReload('session-ended');
        },

        onPageShow(persisted: boolean) {
            if (!persisted || marker === null || locked) {
                return;
            }

            // The back-forward cache restored a frozen private page. It may belong to an ended session.
            if (env.isOnline()) {
                lockAndReload();
            } else {
                locked = true;
                reloadWhenOnline = true;
                env.lock('offline');
                env.clearHistory();
            }
        },

        onOnline() {
            env.clearNotice();

            if (reloadWhenOnline) {
                reloadWhenOnline = false;
                env.reload();
            }
        },

        onOffline() {
            if (!locked) {
                env.showNotice('offline');
            }
        },
    };
}

export type SessionPrivacy = ReturnType<typeof createSessionPrivacy>;

function element(tag: string, text: string, style: string): HTMLElement {
    const node = document.createElement(tag);
    node.textContent = text;
    node.setAttribute('style', style);

    return node;
}

/**
 * Browser effects for the controller. Only used in the browser, never at import time.
 * One channel both sends and receives: BroadcastChannel never delivers a message to the object that posted it,
 * so a tab does not react to its own signal.
 */
export function createBrowserEnvironment(
    root: HTMLElement,
    hooks: { revalidate(): void; flushPrefetchCache(): void; clearHistory(): void },
): PrivacyEnvironment & { listen(listener: (signal: SessionSignal) => void): void; dispose(): void } {
    const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel(CHANNEL_NAME) : null;
    let notice: HTMLElement | null = null;

    const clearNotice = () => {
        notice?.remove();
        notice = null;
    };

    return {
        isOnline: () => navigator.onLine,
        reload(code) {
            try {
                if (code) {
                    sessionStorage.setItem(NOTICE_STORAGE_KEY, code);
                }
            } catch {
                // Storage may be unavailable. The reload is what matters.
            }

            window.location.reload();
        },
        revalidate: hooks.revalidate,
        flushPrefetchCache: hooks.flushPrefetchCache,
        clearHistory: hooks.clearHistory,
        lock(code) {
            clearNotice();
            root.setAttribute('inert', '');
            root.setAttribute('aria-hidden', 'true');
            root.style.visibility = 'hidden';
            document.getElementById('bills-privacy-lock')?.remove();

            const cover = element(
                'div',
                NOTICE_MESSAGES[code],
                'position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;padding:2rem;text-align:center;background:var(--background,#fff);color:var(--foreground,#111);font:inherit',
            );
            cover.id = 'bills-privacy-lock';
            cover.setAttribute('role', 'alert');
            document.body.append(cover);
        },
        showNotice(code) {
            clearNotice();
            notice = element(
                'div',
                NOTICE_MESSAGES[code],
                'position:fixed;left:1rem;right:1rem;bottom:1rem;z-index:2147483646;padding:0.75rem 1rem;border-radius:0.5rem;background:var(--foreground,#111);color:var(--background,#fff);font:inherit;max-width:40rem;margin:0 auto',
            );
            notice.setAttribute('role', 'alert');

            const dismiss = element(
                'button',
                'Dismiss',
                'margin-left:0.75rem;text-decoration:underline;color:inherit;background:none;border:0;cursor:pointer',
            );
            dismiss.setAttribute('type', 'button');
            dismiss.addEventListener('click', clearNotice);
            notice.append(dismiss);
            document.body.append(notice);
        },
        clearNotice,
        broadcast(signal) {
            // Only the signal name crosses tabs: no marker, session ID, credential, or financial data.
            channel?.postMessage({ type: signal });
        },
        /**
         * Attaches the receiver once the controller exists, so no callback can reach a binding before it is initialized.
         * Messages are delivered as later tasks, so none can arrive between creation and this call.
         */
        listen(listener) {
            if (channel) {
                channel.onmessage = (event: MessageEvent) => {
                    const signal = readSignalMessage(event.data);

                    if (signal) {
                        listener(signal);
                    }
                };
            }
        },
        dispose() {
            channel?.close();
        },
    };
}

/** Shows a notice saved before a reload, then forgets it. */
export function takeStoredNotice(): NoticeCode | null {
    try {
        const code = sessionStorage.getItem(NOTICE_STORAGE_KEY);
        sessionStorage.removeItem(NOTICE_STORAGE_KEY);

        return code !== null && Object.hasOwn(NOTICE_MESSAGES, code) ? (code as NoticeCode) : null;
    } catch {
        return null;
    }
}
