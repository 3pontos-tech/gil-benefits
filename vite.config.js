import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/site.css',
                'resources/js/app.js',
                'resources/js/flamma-motion.js',
                'resources/js/lead-capture.js',
                'resources/css/filament/admin/theme.css',
                'resources/css/filament/app/theme.css',
                'resources/css/filament/guest/theme.css'
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
