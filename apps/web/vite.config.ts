import { fileURLToPath } from 'node:url';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vitest/config';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx', 'resources/js/desk.tsx', 'resources/js/still.ts'], refresh: true }),
        react(),
        tailwindcss(),
    ],
    resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
    // Every page stands with its file name in the first file that a phone loads. Short names keep that file small (tests/Feature/SpeedTest.php).
    build: { rolldownOptions: { output: { chunkFileNames: 'assets/[hash:6].js' } } },
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
    test: { include: ['resources/js/**/*.test.ts'] },
});
