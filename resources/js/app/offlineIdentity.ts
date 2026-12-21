import { router } from '@inertiajs/react';

export function startOfflineIdentity(initialOwner: unknown) {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }

    let owner = typeof initialOwner === 'string' ? initialOwner : null;

    function send() {
        navigator.serviceWorker.controller?.postMessage({ type: 'adin:identity', owner });
        window.dispatchEvent(new CustomEvent('adin:identity', { detail: owner }));
    }

    router.on('navigate', (event) => {
        const next = event.detail.page.props.offlineOwner;
        owner = typeof next === 'string' ? next : null;
        send();
    });
    navigator.serviceWorker.addEventListener('controllerchange', send);
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type === 'adin:identity-cleared') {
            owner = null;
            window.dispatchEvent(new CustomEvent('adin:identity', { detail: null }));
        }
    });
    send();
    void navigator.serviceWorker.register('/portal-worker.js', { updateViaCache: 'none' }).then(() => {
        void navigator.serviceWorker.ready.then(send);
    }).catch(() => {
        // The online portal remains usable when installation is unavailable.
    });
}
