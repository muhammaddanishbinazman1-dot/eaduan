import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/entries/asset.css',
                'resources/css/entries/complaint-form.css',
                'resources/css/entries/complaint-list.css',
                'resources/css/entries/dashboard.css',
                'resources/css/entries/login.css',
                'resources/css/entries/mainpage.css',
                'resources/css/entries/notice.css',
                'resources/css/entries/report.css',
                'resources/css/entries/staff.css',
                'resources/js/app.js',
                'resources/js/asset-page.js',
                'resources/js/portal-session.js',
                'resources/js/public-feedback.js',
                'resources/js/login-restore.js',
                // Skrip carian aset untuk borang aduan.
                'resources/js/complaint-asset-picker.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                    optimizedFallbacks: false,
                }),
            ],
        }),
        // Plugin tersedia dalam Vite. Entri CSS semasa menggunakan CSS projek dan Bootstrap pada dua borang awam.
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
