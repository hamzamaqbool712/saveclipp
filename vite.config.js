import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            // Keep HMR focused on source files. Runtime media, logs and queue
            // artifacts must never trigger a browser refresh or discard form state.
            refresh: [
                'resources/views/**/*.blade.php',
                'routes/**/*.php',
                'app/View/Components/**/*.php',
                'app/Livewire/**/*.php',
            ],
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: [
                '**/storage/**',
                '**/bootstrap/cache/**',
                '**/public/build/**',
                '**/public/hot',
                '**/public/storage/**',
                '**/.phpunit.result.cache',
                '**/*.log',
                '**/*.part',
                '**/*.ytdl',
                '**/.*/**',
                '**/tmp/**',
                '**/cache/**',
            ],
        },
    },
});
