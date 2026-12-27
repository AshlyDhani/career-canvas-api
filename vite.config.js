import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        tailwindcss(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                // Loaded only by the pages that need them (@push('scripts')).
                'resources/js/pages/employer.js',
                'resources/js/pages/cv.js',
                'resources/js/pages/talent.js',
                'resources/js/pages/alerts.js',
                'resources/js/pages/job-pdf.js',
                // The Advertise page. Not called "advertise.js": ad blockers stop scripts by that name.
                'resources/js/pages/booking.js',
            ],
            refresh: true,
        }),
    ],
});
