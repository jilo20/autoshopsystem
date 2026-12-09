const configuredOrigin = process.env.RENDER_ORIGIN?.trim();
if (!configuredOrigin) throw new Error('Set RENDER_ORIGIN to your Render service URL in Vercel.');

const render = new URL(configuredOrigin);
if (render.protocol !== 'https:' || !render.hostname.endsWith('.onrender.com')
    || render.port || render.username || render.password || render.pathname !== '/'
    || render.search || render.hash) {
    throw new Error('RENDER_ORIGIN must be a bare HTTPS URL ending in .onrender.com.');
}

export const config = {
    framework: null,
    installCommand: 'true',
    buildCommand: 'node --check vercel.mjs',
    outputDirectory: 'deploy/vercel/public',
    rewrites: [
        { source: '/', destination: `${render.origin}/index.php` },
        { source: '/index.php', destination: `${render.origin}/index.php` },
        { source: '/health.php', destination: `${render.origin}/health.php` },
        { source: '/assets/:path*', destination: `${render.origin}/assets/:path*` },
    ],
};
