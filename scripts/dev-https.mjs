import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, renameSync } from 'node:fs';
import { createServer } from 'node:https';
import { request as httpRequest } from 'node:http';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(dirname(fileURLToPath(import.meta.url)));
const certDir = join(root, 'storage', 'dev-certs');
const keyPath = join(certDir, 'localhost-key.pem');
const certPath = join(certDir, 'localhost-cert.pem');
const hotPath = join(root, 'public', 'hot');
const hotBackup = join(root, 'storage', 'framework', 'hot.dev-https');

const targetPort = Number(process.env.DEV_HTTPS_TARGET_PORT || 8000);
const listenPort = Number(process.env.DEV_HTTPS_PORT || 8443);

function findOpenssl() {
    const candidates = [
        process.env.OPENSSL_BIN,
        'openssl',
        'C:\\Program Files\\Git\\usr\\bin\\openssl.exe',
    ].filter(Boolean);

    for (const candidate of candidates) {
        try {
            execFileSync(candidate, ['version'], { stdio: 'ignore' });

            return candidate;
        } catch {
            // Sigue con el siguiente candidato.
        }
    }

    return null;
}

function ensureCertificate() {
    if (existsSync(keyPath) && existsSync(certPath)) {
        return;
    }

    const openssl = findOpenssl();

    if (!openssl) {
        console.error('No se encontró OpenSSL. Instálalo o define OPENSSL_BIN con la ruta al ejecutable.');
        process.exit(1);
    }

    mkdirSync(certDir, { recursive: true });

    execFileSync(openssl, [
        'req', '-x509', '-newkey', 'rsa:2048', '-sha256', '-days', '825', '-nodes',
        '-keyout', keyPath, '-out', certPath,
        '-subj', '/CN=localhost',
        '-addext', 'subjectAltName=DNS:localhost,IP:127.0.0.1',
    ], { stdio: 'inherit' });

    console.log(`Certificado de desarrollo creado en ${certDir}`);
}

function hideHotFile() {
    if (!existsSync(hotPath)) {
        return false;
    }

    mkdirSync(dirname(hotBackup), { recursive: true });
    renameSync(hotPath, hotBackup);

    return true;
}

function restoreHotFile(hidden) {
    if (hidden && existsSync(hotBackup)) {
        renameSync(hotBackup, hotPath);
    }
}

// Si una ejecución anterior se interrumpió, restaura Vite antes de continuar.
restoreHotFile(true);

ensureCertificate();

if (!existsSync(join(root, 'public', 'build', 'manifest.json'))) {
    console.error('No hay assets compilados. Ejecuta `npm run build` antes de `npm run dev:https`.');
    process.exit(1);
}

const hiddenHotFile = hideHotFile();

if (hiddenHotFile) {
    console.log('Vite queda pausado para este proceso; se usarán los assets compilados.');
}

const handler = (req, res) => {
    const proxyRequest = httpRequest({
        host: '127.0.0.1',
        port: targetPort,
        method: req.method,
        path: req.url,
        headers: {
            ...req.headers,
            'x-forwarded-proto': 'https',
            'x-forwarded-host': req.headers.host,
            'x-forwarded-for': req.socket.remoteAddress,
        },
    }, (proxyResponse) => {
        res.writeHead(proxyResponse.statusCode || 502, proxyResponse.headers);
        proxyResponse.pipe(res);
    });

    proxyRequest.on('error', (error) => {
        res.writeHead(502, { 'Content-Type': 'text/plain; charset=utf-8' });
        res.end(`No se pudo conectar con Laravel en http://127.0.0.1:${targetPort}: ${error.message}`);
    });

    req.pipe(proxyRequest);
};

const options = { key: readFileSync(keyPath), cert: readFileSync(certPath) };
const servers = [
    createServer(options, handler).listen(listenPort, '127.0.0.1'),
    createServer(options, handler).listen(listenPort, '::1'),
];

console.log('');
console.log(`HTTPS de desarrollo: https://localhost:${listenPort}`);
console.log(`Laravel debe seguir corriendo con \`php artisan serve\` en el puerto ${targetPort}.`);
console.log('Si el navegador muestra una advertencia de certificado, elige continuar.');
console.log('Pulsa Ctrl+C para detener el proxy y restaurar Vite.');

let stopping = false;

const stop = () => {
    if (stopping) {
        return;
    }

    stopping = true;

    for (const server of servers) {
        server.close();
    }

    restoreHotFile(hiddenHotFile);
    process.exit(0);
};

process.on('SIGINT', stop);
process.on('SIGTERM', stop);
process.on('exit', () => restoreHotFile(hiddenHotFile));
