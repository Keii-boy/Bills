import '../css/app.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import type { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import {
    createBrowserEnvironment,
    createSessionPrivacy,
    readSessionMarker,
    STALE_HEADER,
    takeStoredNotice,
    type SessionPrivacy,
} from './lib/session-privacy';

declare global {
    const route: typeof routeFn;
}

function installSessionPrivacy(root: HTMLElement, initialProps: Record<string, unknown>): void {
    const env = createBrowserEnvironment(root, {
        revalidate: () => router.reload(),
        flushPrefetchCache: () => router.flushAll(),
        clearHistory: () => router.clearHistory(),
    });

    const controller: SessionPrivacy = createSessionPrivacy(readSessionMarker(initialProps), env);

    // Attached only after the controller exists, so no callback can reach an uninitialized binding.
    env.listen((signal) => controller.onSignal(signal));

    router.on('before', (event) => {
        if (!controller.beforeVisit(event.detail.visit)) {
            event.preventDefault();
        }
    });

    router.on('navigate', (event) => controller.onNavigate(event.detail.page.props));

    router.on('invalid', (event) => {
        const { response } = event.detail;
        const stale = String(response.headers?.[STALE_HEADER] ?? '') === '1';

        if (controller.onInvalidResponse({ status: response.status, stale })) {
            event.preventDefault();
        }
    });

    router.on('exception', (event) => {
        if (controller.onNetworkError()) {
            event.preventDefault();
        }
    });

    window.addEventListener('popstate', () => controller.onPopState());
    window.addEventListener('pageshow', (event) => controller.onPageShow(event.persisted));
    window.addEventListener('online', () => controller.onOnline());
    window.addEventListener('offline', () => controller.onOffline());

    const notice = takeStoredNotice();

    if (notice) {
        env.showNotice(notice);
    }
}

// A Back or Forward that loads a whole document makes Inertia decrypt and render the stored page before any event
// fires. That page may belong to a sign-in that ended in another tab or expired, because this tab's history key
// survives both. Forgetting the key before Inertia starts makes such a restoration fail to decrypt, so Inertia fetches
// the page from the server as the current user instead. Pages visited after this load use a new key.
try {
    router.clearHistory();
} catch {
    // Without sessionStorage there is no stored key, so nothing can be decrypted either.
}

createInertiaApp({
    title: (title) => `${title} - Bills`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        installSessionPrivacy(el, props.initialPage.props);

        root.render(<App {...props} />);
    },
    progress: {
        color: 'var(--primary)',
    },
});

// This will set light / dark mode on load...
initializeTheme();
