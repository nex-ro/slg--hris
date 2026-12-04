import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { jagaSesi } from './utils/session';
import LoadingHalaman from './Components/LoadingHalaman';

// Nama tetap: nilai APP_NAME/VITE_APP_NAME di .env tidak dipakai untuk judul
const appName = 'MY SLG';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        jagaSesi(props.initialPage);

        const root = createRoot(el);

        root.render(
            <>
                <App {...props} />
                <LoadingHalaman />
            </>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});
