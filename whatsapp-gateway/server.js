/**
 * TaskTrack - WhatsApp Gateway Service (Powered by @whiskeysockets/baileys)
 * Kompatibel 100% dengan REST API OpenWA (POST /api/sessions/:sessionId/messages/send-text)
 * Port: 2785
 */

const { default: makeWASocket, useMultiFileAuthState, DisconnectReason, fetchLatestBaileysVersion, fetchLatestWaWebVersion, Browsers } = require('@whiskeysockets/baileys');
const express = require('express');
const qrcodeTerminal = require('qrcode-terminal');
const QRCode = require('qrcode');
const pino = require('pino');
const path = require('path');
const fs = require('fs');
const crypto = require('crypto');
const cors = require('cors');

function loadEnvApiKey() {
    if (process.env.OPENWA_API_KEY) return process.env.OPENWA_API_KEY.trim();
    try {
        const envPath = path.join(__dirname, '..', '.env');
        if (fs.existsSync(envPath)) {
            const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
            for (const line of lines) {
                const trimmed = line.trim();
                if (!trimmed || trimmed.startsWith('#')) continue;
                const idx = trimmed.indexOf('=');
                if (idx !== -1 && trimmed.slice(0, idx).trim() === 'OPENWA_API_KEY') {
                    return trimmed.slice(idx + 1).trim();
                }
            }
        }
    } catch (_) {}
    return '';
}

const GATEWAY_API_KEY = loadEnvApiKey();

function isLoopbackDirect(req) {
    if (req.header('cf-connecting-ip') || req.header('x-forwarded-for')) {
        return false;
    }
    const ip = req.socket?.remoteAddress || '';
    return ip === '127.0.0.1' || ip === '::1' || ip === '::ffff:127.0.0.1';
}

function timingSafeMatch(a, b) {
    const bufA = Buffer.from(String(a));
    const bufB = Buffer.from(String(b));
    if (bufA.length !== bufB.length) return false;
    return crypto.timingSafeEqual(bufA, bufB);
}

function requireGatewayAuth(req, res, next) {
    if (GATEWAY_API_KEY) {
        const provided = req.header('x-api-key') || '';
        if (timingSafeMatch(provided, GATEWAY_API_KEY)) {
            return next();
        }
        return res.status(401).json({
            status: 'error',
            message: 'Unauthorized: X-API-Key tidak valid atau tidak disertakan.'
        });
    }

    // Fail-closed: jika OPENWA_API_KEY belum disetel, hanya izinkan akses lokal langsung (bukan tunnel)
    if (isLoopbackDirect(req)) {
        return next();
    }
    return res.status(401).json({
        status: 'error',
        message: 'Unauthorized: OPENWA_API_KEY wajib dikonfigurasi untuk akses publik/tunnel.'
    });
}

const app = express();
app.use(cors());
app.use(express.json());
app.use('/api', requireGatewayAuth);

const PORT = process.env.PORT || 2785;
const AUTH_DIR = path.join(__dirname, 'auth_info_baileys');

let sock = null;
let currentQr = null;
let currentQrDataUrl = null;
let connectionStatus = 'INITIALIZING'; // INITIALIZING, SCAN_QR, CONNECTED, DISCONNECTED
let connectedUser = null;

async function startWhatsApp() {
    try {
        const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
        let version;
        try {
            const waVer = await fetchLatestWaWebVersion({});
            version = waVer.version;
        } catch (_) {
            const bVer = await fetchLatestBaileysVersion();
            version = bVer.version;
        }

        sock = makeWASocket({
            version,
            auth: state,
            printQRInTerminal: false,
            logger: pino({ level: 'silent' }),
            browser: Browsers.ubuntu('Chrome')
        });

        sock.ev.on('creds.update', saveCreds);

        sock.ev.on('connection.update', async (update) => {
            const { connection, lastDisconnect, qr } = update;

            if (qr) {
                currentQr = qr;
                connectionStatus = 'SCAN_QR';
                try {
                    currentQrDataUrl = await QRCode.toDataURL(qr, { margin: 2, scale: 7 });
                } catch (e) {
                    currentQrDataUrl = null;
                }

                console.log('\n' + '='.repeat(60));
                console.log(' [TASKTRACK WHATSAPP GATEWAY]');
                console.log(' Pindai QR Code berikut menggunakan WhatsApp di HP Anda:');
                console.log(' (Buka WhatsApp > Perangkat Tertaut > Tautkan Perangkat)');
                console.log('='.repeat(60) + '\n');
                qrcodeTerminal.generate(qr, { small: true });
                console.log(`\nAtau buka tampilan web di browser: http://localhost:${PORT}\n`);
            }

            if (connection === 'close') {
                const statusCode = (lastDisconnect?.error)?.output?.statusCode;
                const shouldReconnect = statusCode !== DisconnectReason.loggedOut;
                connectionStatus = 'DISCONNECTED';
                currentQr = null;
                currentQrDataUrl = null;
                connectedUser = null;

                console.log(`[WA] Koneksi terputus (status: ${statusCode}). Reconnect: ${shouldReconnect}`);
                if (shouldReconnect) {
                    setTimeout(startWhatsApp, 3000);
                } else {
                    console.log('[WA] Sesi telah keluar (logged out). Membersihkan sesi lama & menyiapkan QR baru...');
                    try {
                        fs.rmSync(AUTH_DIR, { recursive: true, force: true });
                        fs.mkdirSync(AUTH_DIR, { recursive: true });
                    } catch (_) {}
                    setTimeout(startWhatsApp, 2000);
                }
            } else if (connection === 'open') {
                currentQr = null;
                currentQrDataUrl = null;
                connectionStatus = 'CONNECTED';
                connectedUser = sock.user?.id ? sock.user.id.split(':')[0] : 'Aktif';

                console.log('\n' + '='.repeat(60));
                console.log(' [BERHASIL TERHUBUNG] WhatsApp Gateway Aktif!');
                console.log(` Nomor Akun : +${connectedUser}`);
                console.log(` Gateway URL: http://localhost:${PORT}`);
                console.log(' Siap mengirim notifikasi deadline tugas dari TaskTrack!');
                console.log('='.repeat(60) + '\n');
            }
        });
    } catch (err) {
        console.error('[WA Boot Error]', err);
        setTimeout(startWhatsApp, 5000);
    }
}

// 1. Dashboard Web Status & QR Code (http://localhost:2785) — hanya untuk akses lokal langsung
app.get('/', (req, res) => {
    if (!isLoopbackDirect(req)) {
        return res.status(403).send('Forbidden: Dashboard QR hanya dapat diakses secara lokal di localhost.');
    }
    res.setHeader('Content-Type', 'text/html; charset=utf-8');
    const isConnected = connectionStatus === 'CONNECTED';

    const html = `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TaskTrack - WhatsApp Gateway</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background: #0c0e14; color: #edf0f7; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; padding: 1.5rem; box-sizing: border-box; }
        .card { background: #131722; border: 1px solid rgba(255,255,255,0.08); border-radius: 16px; padding: 2.5rem 2rem; max-width: 480px; width: 100%; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.5); }
        .badge { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.35rem 0.85rem; border-radius: 999px; font-size: 0.85rem; font-weight: 600; margin-bottom: 1.25rem; }
        .badge-connected { background: rgba(16,185,129,0.15); color: #34d399; border: 1px solid rgba(16,185,129,0.35); }
        .badge-scan { background: rgba(245,158,11,0.15); color: #fbbf24; border: 1px solid rgba(245,158,11,0.35); }
        .badge-wait { background: rgba(59,130,246,0.15); color: #60a5fa; border: 1px solid rgba(59,130,246,0.35); }
        h1 { font-size: 1.5rem; margin: 0 0 0.5rem; color: #fff; font-weight: 700; }
        p { color: #9aa2b4; font-size: 0.9rem; line-height: 1.5; margin: 0 0 1.5rem; }
        .qr-wrap { background: #fff; padding: 1rem; border-radius: 12px; display: inline-block; margin: 0 auto 1.5rem; }
        .qr-img { display: block; width: 240px; height: 240px; }
        .instructions { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; padding: 1rem; text-align: left; font-size: 0.825rem; color: #cbd5e1; line-height: 1.6; }
        .instructions ol { margin: 0; padding-left: 1.25rem; }
        .btn-link { display: inline-block; margin-top: 1.5rem; background: #3b82f6; color: #fff; text-decoration: none; padding: 0.65rem 1.25rem; border-radius: 8px; font-weight: 600; font-size: 0.875rem; }
    </style>
    ${!isConnected ? '<script>setTimeout(() => location.reload(), 4000);</script>' : ''}
</head>
<body>
    <div class="card">
        ${isConnected ? `
            <div class="badge badge-connected">● TERHUBUNG</div>
            <h1>WhatsApp Siap Digunakan!</h1>
            <p>Gateway berhasil terhubung ke nomor <strong>+${connectedUser || ''}</strong>. Notifikasi deadline dari TaskTrack dapat dikirim secara otomatis ke nomor pribadi maupun grup.</p>
            <a href="http://localhost/TaskTrack/dashboard.php" class="btn-link">Buka Dashboard TaskTrack</a>
        ` : currentQrDataUrl ? `
            <div class="badge badge-scan">● MENUNGGU SCAN</div>
            <h1>Pindai QR Code</h1>
            <p>Pindai kode berikut menggunakan aplikasi WhatsApp di HP Anda untuk menghubungkan notifikasi TaskTrack:</p>
            <div class="qr-wrap">
                <img src="${currentQrDataUrl}" alt="WhatsApp QR Code" class="qr-img">
            </div>
            <div class="instructions">
                <ol>
                    <li>Buka WhatsApp di HP Anda</li>
                    <li>Ketuk menu titik tiga (⋮) atau <strong>Pengaturan</strong></li>
                    <li>Pilih <strong>Perangkat Tertaut</strong> > <strong>Tautkan Perangkat</strong></li>
                    <li>Arahkan kamera ke QR Code di atas</li>
                </ol>
            </div>
        ` : `
            <div class="badge badge-wait">● MEMUAT SESI</div>
            <h1>Memulai WhatsApp Gateway...</h1>
            <p>Sedang menghubungkan ke server WhatsApp. Halaman akan otomatis memperbarui dalam beberapa detik.</p>
        `}
    </div>
</body>
</html>`;
    res.send(html);
});

// 2. REST API: Cek status gateway & dapatkan QR Data URL jika menunggu scan
app.get('/api/status', (req, res) => {
    res.json({
        status: 'success',
        connection: connectionStatus,
        user: connectedUser,
        qr_ready: Boolean(currentQr),
        qr_data_url: currentQrDataUrl
    });
});

// REST API: Putus sesi / Logout akun WhatsApp untuk scan akun baru
app.post('/api/logout', async (req, res) => {
    try {
        if (sock) {
            try {
                await sock.logout();
            } catch (errLogout) {
                console.warn('[WA Logout Graceful Fail]', errLogout.message);
            }
        }
        connectionStatus = 'DISCONNECTED';
        connectedUser = null;
        currentQr = null;
        currentQrDataUrl = null;
        setTimeout(startWhatsApp, 2000);
        return res.json({
            status: 'success',
            message: 'Tautan sesi WhatsApp berhasil diputus. QR code baru akan siap dalam beberapa detik.'
        });
    } catch (e) {
        console.error('[WA Logout Error]', e);
        return res.status(500).json({
            status: 'error',
            message: 'Gagal memutus sesi WhatsApp: ' + (e.message || 'Unknown error')
        });
    }
});

// 3. REST API: Dapatkan daftar Grup WhatsApp yang diikuti akun
app.get('/api/groups', async (req, res) => {
    if (connectionStatus !== 'CONNECTED' || !sock) {
        return res.status(503).json({
            status: 'error',
            message: 'WhatsApp belum terhubung. Silakan pindai QR code terlebih dahulu.'
        });
    }

    try {
        const groupsData = await sock.groupFetchAllParticipating();
        const list = Object.values(groupsData).map(g => ({
            id: g.id,
            name: g.subject || 'Grup WhatsApp',
            participants_count: g.participants?.length || 0
        }));

        list.sort((a, b) => a.name.localeCompare(b.name));

        return res.json({
            status: 'success',
            data: list
        });
    } catch (err) {
        console.error('[WA Groups Error]', err);
        return res.status(500).json({
            status: 'error',
            message: 'Gagal mengambil daftar grup WhatsApp: ' + (err.message || 'Unknown error')
        });
    }
});

// 4. REST API: OpenWA Parity (POST /api/sessions/:sessionId/messages/send-text)
app.post('/api/sessions/:sessionId/messages/send-text', async (req, res) => {
    if (connectionStatus !== 'CONNECTED' || !sock) {
        return res.status(503).json({
            status: 'error',
            message: 'WhatsApp Gateway belum terhubung. Silakan buka http://localhost:' + PORT + ' dan scan QR code terlebih dahulu.'
        });
    }

    const { chatId, text } = req.body || {};
    if (!chatId || !text) {
        return res.status(400).json({
            status: 'error',
            message: 'Parameter "chatId" dan "text" wajib disertakan.'
        });
    }

    // Normalisasi format JID Baileys (Mendukung Pribadi & Grup)
    let targetJid = String(chatId).trim();
    if (targetJid.endsWith('@g.us')) {
        // ID Grup WhatsApp valid, gunakan langsung
    } else if (targetJid.includes('@c.us')) {
        targetJid = targetJid.replace('@c.us', '@s.whatsapp.net');
    } else if (!targetJid.includes('@')) {
        targetJid = targetJid.replace(/\D/g, '') + '@s.whatsapp.net';
    }

    try {
        const sent = await sock.sendMessage(targetJid, { text });
        console.log(`[WA Sent] Pesan pengingat berhasil dikirim ke: ${targetJid}`);
        return res.json({
            status: 'success',
            message: 'Pesan berhasil dikirim via WhatsApp!',
            data: sent
        });
    } catch (err) {
        console.error(`[WA Send Error] Gagal mengirim ke ${targetJid}:`, err);
        return res.status(500).json({
            status: 'error',
            message: 'Gagal mengirim pesan WhatsApp: ' + (err.message || 'Unknown error')
        });
    }
});

// 5. Session info parity (GET /api/sessions/:sessionId)
app.get('/api/sessions/:sessionId', (req, res) => {
    res.json({
        sessionId: req.params.sessionId || 'default',
        status: connectionStatus.toLowerCase()
    });
});

// Mulai HTTP Server
app.listen(PORT, () => {
    console.log(`\n======================================================`);
    console.log(` TaskTrack WhatsApp Gateway Service berjalan di:`);
    console.log(` -> http://localhost:${PORT}`);
    console.log(`======================================================\n`);
    startWhatsApp();
});
