import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { resolvePortalLayout } from './app/resolvePortalLayout';
import { startOfflineIdentity } from './app/offlineIdentity';

const pages = import.meta.glob<ComponentType>('./pages/**/*.tsx', { import: 'default' });

void createInertiaApp({
    layout: resolvePortalLayout,
    resolve: name => resolvePageComponent<ComponentType>(`./pages/${name}.tsx`, pages),
    setup({ el, App, props }) {
        startOfflineIdentity(props.initialPage.props.offlineOwner);
        createRoot(el).render(<App {...props} />);
    },
});
