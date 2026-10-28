<?php
declare(strict_types=1);

date_default_timezone_set(getenv('TZ') ?: 'America/Sao_Paulo');

// ============================================================================
// CONFIGURAÇÃO: Caminho do Vault do Obsidian em Baquara
// ============================================================================
if (!defined('VAULT_DIR')) {
    define('VAULT_DIR', getenv('VAULT_DIR') ?: (is_dir('/vault') ? '/vault' : __DIR__ . '/vault_telemetria'));
}

if (!is_dir(VAULT_DIR)) {
    mkdir(VAULT_DIR, 0755, true);
}

/**
 * Retorna informações do ciclo de telemetria (das 06:00:00 às 05:59:59 do dia seguinte).
 *
 * @param DateTimeInterface|string $dt
 * @return array{cycle: string, start: DateTimeImmutable, end: DateTimeImmutable}
 */
function get_telemetry_cycle(DateTimeInterface|string $dt): array
{
    if (!$dt instanceof DateTimeInterface) {
        $dt = new DateTimeImmutable((string)$dt);
    }

    $hour = (int)$dt->format('H');
    $cycleDate = ($hour < 6)
        ? $dt->modify('-1 day')->format('Y-m-d')
        : $dt->format('Y-m-d');

    $tz = $dt->getTimezone();
    $start = new DateTimeImmutable("{$cycleDate} 06:00:00", $tz);
    $end = $start->modify('+1 day -1 second');

    return [
        'cycle' => $cycleDate,
        'start' => $start,
        'end' => $end,
    ];
}

/**
 * Busca no vault se já existe algum registro salvo no ciclo especificado.
 *
 * @param string $vaultDir
 * @param DateTimeInterface|string $dt
 * @return array{entry: array<string, mixed>, cycle: string, start: string, end: string}|null
 */
function find_entry_in_cycle(string $vaultDir, DateTimeInterface|string $dt): ?array
{
    try {
        $cycleInfo = get_telemetry_cycle($dt);
    } catch (\Throwable) {
        return null;
    }

    $startTimestamp = $cycleInfo['start']->getTimestamp();
    $endTimestamp = $cycleInfo['end']->getTimestamp();

    $months = array_unique([
        $cycleInfo['start']->format('Y-m'),
        $cycleInfo['end']->format('Y-m'),
    ]);

    foreach ($months as $m) {
        $file = $vaultDir . "/telemetria-{$m}.jsonl";
        if (!file_exists($file)) {
            continue;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }

        foreach ($lines as $line) {
            $data = json_decode($line, true);
            if (!is_array($data) || empty($data['ts'])) {
                continue;
            }
            try {
                $entryDt = new DateTimeImmutable((string)$data['ts']);
                $entryTs = $entryDt->getTimestamp();
                if ($entryTs >= $startTimestamp && $entryTs <= $endTimestamp) {
                    return [
                        'entry' => $data,
                        'cycle' => $cycleInfo['cycle'],
                        'start' => $cycleInfo['start']->format(DateTimeInterface::ATOM),
                        'end' => $cycleInfo['end']->format(DateTimeInterface::ATOM),
                    ];
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    return null;
}

// 1. Ícone PWA (SVG nativo com cache longo)
if (isset($_GET['icon'])) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=604800');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" rx="20" fill="#ec4899"/><path d="M20 50 L40 50 L50 20 L60 80 L70 50 L80 50" stroke="white" stroke-width="8" fill="none"/></svg>';
    exit;
}

// 2. Manifesto PWA
if (isset($_GET['manifest'])) {
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode([
        'id' => '/?source=pwa',
        'name' => 'Biruta Telemetria',
        'short_name' => 'Biruta',
        'description' => 'Telemetria pessoal e ingestão para Obsidian Vault',
        'start_url' => './',
        'scope' => './',
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#0d1117',
        'theme_color' => '#0d1117',
        'icons' => [
            [
                'src' => '?icon=1',
                'sizes' => '192x192 512x512',
                'type' => 'image/svg+xml',
                'purpose' => 'any maskable'
            ]
        ]
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// 3. Service Worker (Offline-first com Stale-While-Revalidate & Ciclo Completo)
if (isset($_GET['sw'])) {
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: /');
    ?>
    const CACHE = 'biruta-v2';
    const PRECACHE_URLS = ['./', '?manifest=1', '?icon=1'];

    self.addEventListener('install', e => {
        e.waitUntil(
            caches.open(CACHE)
                .then(c => c.addAll(PRECACHE_URLS))
                .then(() => self.skipWaiting())
        );
    });

    self.addEventListener('activate', e => {
        e.waitUntil(
            caches.keys().then(keys => Promise.all(
                keys.filter(k => k !== CACHE).map(k => caches.delete(k))
            )).then(() => self.clients.claim())
        );
    });

    self.addEventListener('fetch', e => {
        if (e.request.method !== 'GET') return;
        e.respondWith(
            caches.match(e.request).then(cached => {
                const networkFetch = fetch(e.request)
                    .then(res => {
                        if (res && res.status === 200) {
                            const clone = res.clone();
                            caches.open(CACHE).then(c => c.put(e.request, clone));
                        }
                        return res;
                    })
                    .catch(() => cached || caches.match('./'));
                return cached || networkFetch;
            })
        );
    });
    <?php
    exit;
}

// 4. Endpoint de Gravação (POST) com desduplicação por ciclo (06h às 06h)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);

    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ack' => 'ERR_INVALID_PAYLOAD']);
        exit;
    }

    $entries = isset($payload[0]) ? $payload : [$payload];

    // Verificar se já existe registro neste ciclo (no vault ou duplicado no batch)
    $cyclesInBatch = [];
    foreach ($entries as $entry) {
        $ts = $entry['ts'] ?? date('c');
        $cycleInfo = get_telemetry_cycle($ts);
        $cycle = $cycleInfo['cycle'];

        if (isset($cyclesInBatch[$cycle])) {
            http_response_code(409);
            echo json_encode([
                'ack' => 'ERR_ALREADY_POSTED_TODAY',
                'cycle' => $cycle,
                'cycle_window' => [
                    'start' => $cycleInfo['start']->format(DateTimeInterface::ATOM),
                    'end' => $cycleInfo['end']->format(DateTimeInterface::ATOM),
                ],
                'posted_at' => $cyclesInBatch[$cycle],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existing = find_entry_in_cycle(VAULT_DIR, $ts);
        if ($existing !== null) {
            http_response_code(409);
            echo json_encode([
                'ack' => 'ERR_ALREADY_POSTED_TODAY',
                'cycle' => $existing['cycle'],
                'cycle_window' => [
                    'start' => $existing['start'],
                    'end' => $existing['end'],
                ],
                'posted_at' => $existing['entry']['ts'] ?? null,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $cyclesInBatch[$cycle] = $ts;
    }

    $saved = 0;
    foreach ($entries as $entry) {
        $ts = $entry['ts'] ?? date('c');
        $month = substr($ts, 0, 7);

        // Grava JSONL bruto
        $jsonlFile = VAULT_DIR . "/telemetria-{$month}.jsonl";
        file_put_contents($jsonlFile, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

        // Grava Markdown para o Obsidian (Dataview)
        $mdFile = VAULT_DIR . "/Telemetria-{$month}.md";
        if (!file_exists($mdFile)) {
            $header = "---\ntags: [telemetria]\nmonth: {$month}\n---\n# Telemetria ({$month})\n\n";
            file_put_contents($mdFile, $header, LOCK_EX);
        }

        $apagaoStr = !empty($entry['apagao']) ? 'true' : 'false';
        $rupturaStr = !empty($entry['lisi_ruptura']) ? 'true' : 'false';
        $recado = trim((string)($entry['recado'] ?? ''));
        $recadoLine = $recado !== '' ? "\n  - **Recado:** \"{$recado}\"" : "";

        $mdBlock = sprintf(
            "- **%s** | [neblina:: %d] | [pilota_remota:: %d] | [aceleracao:: %d] | [multidao:: %d] | [natasha:: %d] | [hiperfoco:: %d] | [morrer_amanha:: %d] | [fc:: %d] | [sono:: %s] | [apagao:: %s] | [lisi_sintonia:: %d] | [lisi_atrito:: %d] | [lisi_ruptura:: %s]%s\n",
            $ts,
            (int)($entry['neblina'] ?? 0),
            (int)($entry['pilota_remota'] ?? 0),
            (int)($entry['aceleracao'] ?? 0),
            (int)($entry['multidao'] ?? 0),
            (int)($entry['natasha'] ?? 0),
            (int)($entry['hiperfoco'] ?? 0),
            (int)($entry['morrer_amanha'] ?? 0),
            (int)($entry['fc'] ?? 0),
            (float)($entry['sono'] ?? 0),
            $apagaoStr,
            (int)($entry['lisi_sintonia'] ?? 5),
            (int)($entry['lisi_atrito'] ?? 0),
            $rupturaStr,
            $recadoLine
        );

        file_put_contents($mdFile, $mdBlock, FILE_APPEND | LOCK_EX);
        $saved++;
    }

    // HTTP 201 Created + JSON padrão de confirmação
    http_response_code(201);
    echo json_encode([
        'ack' => 'BAQUARA_TELEMETRY_OK',
        'saved' => $saved
    ]);
    exit;
}

// 5. Interface Web (GET /)
$todayEntry = find_entry_in_cycle(VAULT_DIR, new DateTimeImmutable());
$alreadyPosted = ($todayEntry !== null);
$postedData = $alreadyPosted ? ($todayEntry['entry'] ?? []) : [];

$vNeblina = (int)($postedData['neblina'] ?? 5);
$vPilota = (int)($postedData['pilota_remota'] ?? 5);
$vAcel = (int)($postedData['aceleracao'] ?? 5);
$vMulti = (int)($postedData['multidao'] ?? 5);
$vNat = (int)($postedData['natasha'] ?? 5);
$vHiper = (int)($postedData['hiperfoco'] ?? 5);
$vMorrer = (int)($postedData['morrer_amanha'] ?? 5);
$vApagao = !empty($postedData['apagao']);
$vLisiSintonia = (int)($postedData['lisi_sintonia'] ?? 5);
$vLisiAtrito = (int)($postedData['lisi_atrito'] ?? 0);
$vLisiRuptura = !empty($postedData['lisi_ruptura']);
$vFc = (int)($postedData['fc'] ?? 0);
$vSono = (float)($postedData['sono'] ?? 7);
$vRecado = (string)($postedData['recado'] ?? '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Biruta — Telemetria</title>
    <link rel="manifest" href="?manifest=1" crossorigin="use-credentials">
    <link rel="icon" type="image/svg+xml" href="?icon=1">
    <link rel="apple-touch-icon" href="?icon=1">
    <meta name="theme-color" content="#0d1117">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Biruta">
    <style>
        :root {
            --bg: #0d1117;
            --card: #161b22;
            --border: #30363d;
            --text: #c9d1d9;
            --accent: #ec4899;
            --ok: #2ea043;
            --warn: #d29922;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        body { background: var(--bg); color: var(--text); padding: 14px; max-width: 480px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        h1 { font-size: 1rem; color: var(--accent); letter-spacing: 0.05em; }
        #queue-badge { font-size: 0.75rem; padding: 3px 8px; border-radius: 4px; background: var(--card); border: 1px solid var(--border); }
        .banner-posted { background: rgba(46, 160, 67, 0.15); border: 1px solid var(--ok); color: #7ee787; padding: 10px; border-radius: 6px; font-size: 0.85rem; text-align: center; margin-bottom: 12px; }
        .panel { background: var(--card); border: 1px solid var(--border); border-radius: 8px; padding: 12px; margin-bottom: 12px; }
        .row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .row:last-child { margin-bottom: 0; }
        label { font-size: 0.9rem; flex: 1; }
        .val { width: 28px; text-align: right; font-weight: bold; color: var(--accent); font-size: 0.9rem; }
        input[type="range"] { flex: 1.3; accent-color: var(--accent); margin: 0 10px; height: 24px; }
        input[type="number"] { width: 76px; background: var(--bg); border: 1px solid var(--border); color: var(--text); padding: 6px; border-radius: 4px; text-align: right; font-size: 0.9rem; }
        input[type="checkbox"] { width: 22px; height: 22px; accent-color: var(--accent); }
        textarea { width: 100%; background: var(--bg); border: 1px solid var(--border); color: var(--text); padding: 8px; border-radius: 4px; font-size: 0.85rem; resize: vertical; min-height: 54px; margin-top: 8px; }
        button { width: 100%; background: var(--accent); color: #fff; border: none; padding: 14px; border-radius: 8px; font-size: 0.95rem; font-weight: bold; cursor: pointer; }
        button:active { opacity: 0.85; }
        button:disabled { opacity: 0.6; cursor: not-allowed; background: var(--card); border: 1px solid var(--border); color: #8b949e; }
        #toast { text-align: center; font-size: 0.8rem; margin-top: 8px; min-height: 1.2em; }
    </style>
</head>
<body>

<header>
    <h1>TELEMETRIA</h1>
    <div style="display: flex; gap: 8px; align-items: center;">
        <button id="install-btn" type="button" style="display: none; padding: 4px 8px; font-size: 0.75rem; width: auto; background: var(--card); border: 1px solid var(--accent); color: var(--accent); border-radius: 4px;">Instalar App</button>
        <span id="queue-badge">Fila: 0</span>
    </div>
</header>

<form id="telemetry-form">
    <?php if ($alreadyPosted): ?>
    <div class="banner-posted">
        ✓ Telemetria de hoje já enviada (Ciclo <?= htmlspecialchars($todayEntry['cycle'] ?? '') ?>)
    </div>
    <?php endif; ?>

    <div class="panel">
        <div class="row">
            <label>Neblina</label>
            <input type="range" id="neblina" min="0" max="10" value="<?= $vNeblina ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-neblina"><?= $vNeblina ?></span>
        </div>
        <div class="row">
            <label>Pilota remota</label>
            <input type="range" id="pilota_remota" min="0" max="10" value="<?= $vPilota ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-pilota_remota"><?= $vPilota ?></span>
        </div>
        <div class="row">
            <label>Aceleração</label>
            <input type="range" id="aceleracao" min="0" max="10" value="<?= $vAcel ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-aceleracao"><?= $vAcel ?></span>
        </div>
        <div class="row">
            <label>Multidão</label>
            <input type="range" id="multidao" min="0" max="10" value="<?= $vMulti ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-multidao"><?= $vMulti ?></span>
        </div>
        <div class="row">
            <label>Natasha</label>
            <input type="range" id="natasha" min="0" max="10" value="<?= $vNat ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-natasha"><?= $vNat ?></span>
        </div>
        <div class="row">
            <label>Hiperfoco</label>
            <input type="range" id="hiperfoco" min="0" max="10" value="<?= $vHiper ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-hiperfoco"><?= $vHiper ?></span>
        </div>
        <div class="row">
            <label>Morrer amanhã</label>
            <input type="range" id="morrer_amanha" min="0" max="10" value="<?= $vMorrer ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-morrer_amanha"><?= $vMorrer ?></span>
        </div>
        <div class="row">
            <label for="apagao">Apagão</label>
            <input type="checkbox" id="apagao" <?= $vApagao ? 'checked' : '' ?> <?= $alreadyPosted ? 'disabled' : '' ?>>
        </div>
        <div class="row">
            <label>Lisi: Sintonia</label>
            <input type="range" id="lisi_sintonia" min="0" max="10" value="<?= $vLisiSintonia ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-lisi_sintonia"><?= $vLisiSintonia ?></span>
        </div>
        <div class="row">
            <label>Lisi: Atrito</label>
            <input type="range" id="lisi_atrito" min="0" max="10" value="<?= $vLisiAtrito ?>" <?= $alreadyPosted ? 'disabled' : '' ?> oninput="u(this)">
            <span class="val" id="v-lisi_atrito"><?= $vLisiAtrito ?></span>
        </div>
        <div class="row">
            <label for="lisi_ruptura">Crise / Ruptura</label>
            <input type="checkbox" id="lisi_ruptura" <?= $vLisiRuptura ? 'checked' : '' ?> <?= $alreadyPosted ? 'disabled' : '' ?>>
        </div>
        <div class="row">
            <label>FC</label>
            <input type="number" id="fc" value="<?= $vFc ?>" min="0" max="250" <?= $alreadyPosted ? 'disabled' : '' ?>>
        </div>
        <div class="row">
            <label>Sono (h)</label>
            <input type="number" id="sono" value="<?= $vSono ?>" min="0" max="24" step="0.5" <?= $alreadyPosted ? 'disabled' : '' ?>>
        </div>
        <textarea id="recado" placeholder="Recado para a Natasha..." <?= $alreadyPosted ? 'disabled' : '' ?>><?= htmlspecialchars($vRecado) ?></textarea>
    </div>

    <button type="submit" id="submit-btn" <?= $alreadyPosted ? 'disabled' : '' ?>>
        <?= $alreadyPosted ? '✓ Telemetria de hoje já enviada' : 'GRAVAR' ?>
    </button>
    <div id="toast"></div>
</form>

<script>
const STORAGE_KEY = 'lumen_telemetry_queue';
const ALREADY_POSTED = <?= $alreadyPosted ? 'true' : 'false' ?>;

function u(el) {
    document.getElementById('v-' + el.id).textContent = el.value;
}

function getQueue() {
    try { return JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]'); }
    catch { return []; }
}

function saveQueue(q) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(q));
    const badge = document.getElementById('queue-badge');
    badge.textContent = `Fila: ${q.length}`;
    badge.style.borderColor = q.length > 0 ? 'var(--warn)' : 'var(--ok)';
}

function showToast(msg, color = 'var(--ok)') {
    const t = document.getElementById('toast');
    t.style.color = color;
    t.textContent = msg;
    setTimeout(() => { t.textContent = ''; }, 3500);
}

function markAlreadyPosted() {
    const btn = document.getElementById('submit-btn');
    if (btn) {
        btn.disabled = true;
        btn.textContent = '✓ Telemetria de hoje já enviada';
    }
    const inputs = document.querySelectorAll('#telemetry-form input, #telemetry-form textarea');
    inputs.forEach(el => el.disabled = true);
}

async function flushQueue() {
    const q = getQueue();
    if (q.length === 0) return;

    try {
        const res = await fetch('./', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify(q),
            credentials: 'include'
        });

        if (res.status === 409) {
            saveQueue([]);
            markAlreadyPosted();
            showToast('✓ Telemetria deste ciclo já registrada', 'var(--ok)');
            return;
        }

        // Validação estrita: exige HTTP 201 + JSON assinado
        if (res.status !== 201) {
            throw new Error(`HTTP ${res.status}`);
        }

        const data = await res.json();
        if (data && data.ack === 'BAQUARA_TELEMETRY_OK') {
            saveQueue([]);
            markAlreadyPosted();
            showToast(`✓ Sincronizado (${data.saved})`);
        } else {
            throw new Error('Assinatura JSON inválida');
        }
    } catch (e) {
        showToast('Na fila local (aguardando rede/Authelia)', 'var(--warn)');
    }
}

document.getElementById('telemetry-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (document.getElementById('submit-btn')?.disabled) return;

    const now = new Date();
    const tzOffset = -now.getTimezoneOffset();
    const diff = tzOffset >= 0 ? '+' : '-';
    const pad = n => String(Math.floor(Math.abs(n))).padStart(2, '0');
    const isoLocal = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate()) +
        'T' + pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds()) +
        diff + pad(tzOffset / 60) + ':' + pad(tzOffset % 60);

    const entry = {
        ts: isoLocal,
        neblina: Number(document.getElementById('neblina').value),
        pilota_remota: Number(document.getElementById('pilota_remota').value),
        aceleracao: Number(document.getElementById('aceleracao').value),
        multidao: Number(document.getElementById('multidao').value),
        natasha: Number(document.getElementById('natasha').value),
        hiperfoco: Number(document.getElementById('hiperfoco').value),
        morrer_amanha: Number(document.getElementById('morrer_amanha').value),
        apagao: document.getElementById('apagao').checked,
        lisi_sintonia: Number(document.getElementById('lisi_sintonia').value),
        lisi_atrito: Number(document.getElementById('lisi_atrito').value),
        lisi_ruptura: document.getElementById('lisi_ruptura').checked,
        fc: Number(document.getElementById('fc').value),
        sono: Number(document.getElementById('sono').value),
        recado: document.getElementById('recado').value
    };

    const q = getQueue();
    q.push(entry);
    saveQueue(q);

    document.getElementById('lisi_ruptura').checked = false;

    await flushQueue();
});

let deferredPrompt;
const installBtn = document.getElementById('install-btn');

window.addEventListener('beforeinstallprompt', e => {
    e.preventDefault();
    deferredPrompt = e;
    if (installBtn) {
        installBtn.style.display = 'inline-block';
    }
});

if (installBtn) {
    installBtn.addEventListener('click', async () => {
        if (!deferredPrompt) return;
        deferredPrompt.prompt();
        const { outcome } = await deferredPrompt.userChoice;
        if (outcome === 'accepted') {
            installBtn.style.display = 'none';
        }
        deferredPrompt = null;
    });
}

window.addEventListener('online', flushQueue);
window.addEventListener('load', () => {
    saveQueue(getQueue());
    flushQueue();
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('?sw=1', { scope: './' });
    }
});
</script>
</body>
</html>
