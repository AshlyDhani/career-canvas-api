// Builds the site assets and packages the whole Laravel app (API + public
// website) into career-canvas-deploy.zip, ready to upload and extract on the
// host. Run via `npm run package`.
//
// Left out on purpose: .env (the server keeps its own), node_modules, tests,
// logs, and every runtime cache, so a stale local cache can never ship.
import { execSync } from 'node:child_process';
import { existsSync, rmSync } from 'node:fs';

const zip = 'career-canvas-deploy.zip';
rmSync(zip, { force: true });

execSync('npx vite build', { stdio: 'inherit' });

if (!existsSync('public/build/manifest.json')) {
    throw new Error('public/build/manifest.json is missing: the asset build failed.');
}

// The admin panel (Filament) serves its own CSS and JS from public/. They are
// published by 'php artisan filament:assets' (composer runs it after install).
for (const dir of ['public/js/filament', 'public/css/filament']) {
    if (!existsSync(dir)) {
        throw new Error(dir + ' is missing: run "php artisan filament:assets" first.');
    }
}

const include = [
    'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'storage', 'vendor',
    'artisan', 'composer.json', 'composer.lock', '.env.example',
];
const exclude = [
    'bootstrap/cache/*.php',
    'storage/logs/*.log',
    'storage/framework/cache/data/*',
    'storage/framework/sessions/*',
    'storage/framework/views/*.php',
    'storage/framework/testing/*',
    'storage/app/private/*',
    'storage/app/public/*',
    'public/hot',
    'public/storage',
];

// bsdtar (Windows 10+, macOS, Linux) writes forward-slash paths; PowerShell's
// Compress-Archive does not, which breaks extraction on Linux hosts.
const tar = process.platform === 'win32' ? '"%SystemRoot%\\System32\\tar.exe"' : 'tar';
execSync(
    `${tar} -a -c -f ${zip} ${exclude.map((p) => `--exclude="${p}"`).join(' ')} ${include.join(' ')}`,
    { stdio: 'inherit' },
);

console.log(`\nCreated ${zip}. On the server: extract, keep the existing .env, then run`);
console.log('  php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache');
