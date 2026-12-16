import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny, google } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            fonts: [
                // Variable Inter (one file, continuous weight axis), so the
                // design system's in-between weights -- 550 on secondary
                // buttons, 650 on headings -- render exactly instead of
                // snapping to 500/700. Google, not Bunny: Bunny only
                // serves static instances. Downloaded at build time and
                // self-hosted like the others.
                google('Inter', {
                    weights: ['400..700'],
                }),
                // Japanese text (vendor portal, bilingual labels) -- the
                // font-sans stack falls through to it after Inter. Large,
                // so not preloaded: unicode-range loads only the glyph
                // chunks a page actually uses.
                bunny('Noto Sans JP', {
                    weights: [400, 500, 600, 700],
                    subsets: ['latin', 'japanese'],
                    preload: false,
                }),
                // Request IDs, chassis/VIN and tracking numbers (font-mono).
                bunny('JetBrains Mono', {
                    weights: [400, 500],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
