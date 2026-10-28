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

/**
 * Salva ou atualiza a entrada de telemetria no vault (.jsonl e .md).
 * Se já existir entrada no mesmo ciclo das 06h às 06h, atualiza a existente.
 *
 * @param string $vaultDir
 * @param array<string, mixed> $entry
 * @return void
 */
function save_or_update_entry(string $vaultDir, array $entry): void
{
    $ts = $entry['ts'] ?? date('c');
    $cycleInfo = get_telemetry_cycle($ts);
    $startTimestamp = $cycleInfo['start']->getTimestamp();
    $endTimestamp = $cycleInfo['end']->getTimestamp();

    $months = array_unique([
        $cycleInfo['start']->format('Y-m'),
        $cycleInfo['end']->format('Y-m'),
    ]);

    // 1. Atualizar ou gravar no .jsonl
    $foundInJsonl = false;
    foreach ($months as $m) {
        $jsonlFile = $vaultDir . "/telemetria-{$m}.jsonl";
        if (!file_exists($jsonlFile)) {
            continue;
        }
        $lines = file($jsonlFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }

        $newLines = [];
        $modified = false;
        foreach ($lines as $line) {
            $data = json_decode($line, true);
            if (is_array($data) && !empty($data['ts'])) {
                try {
                    $entryDt = new DateTimeImmutable((string)$data['ts']);
                    $entryTs = $entryDt->getTimestamp();
                    if ($entryTs >= $startTimestamp && $entryTs <= $endTimestamp) {
                        $newLines[] = json_encode($entry, JSON_UNESCAPED_UNICODE);
                        $modified = true;
                        $foundInJsonl = true;
                        continue;
                    }
                } catch (\Throwable) {}
            }
            $newLines[] = $line;
        }

        if ($modified) {
            file_put_contents($jsonlFile, implode("\n", $newLines) . "\n", LOCK_EX);
            break;
        }
    }

    if (!$foundInJsonl) {
        $targetMonth = substr($ts, 0, 7);
        $jsonlFile = $vaultDir . "/telemetria-{$targetMonth}.jsonl";
        file_put_contents($jsonlFile, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    }

    // 2. Formatar linha do Dataview em Markdown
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

    // 3. Atualizar ou gravar no .md do Obsidian
    $foundInMd = false;
    foreach ($months as $m) {
        $mdFile = $vaultDir . "/Telemetria-{$m}.md";
        if (!file_exists($mdFile)) {
            continue;
        }

        $lines = file($mdFile, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            continue;
        }

        $newMdLines = [];
        $inTargetBlock = false;
        foreach ($lines as $line) {
            if (str_starts_with($line, '- **')) {
                $inTargetBlock = false;
                if (preg_match('/^- \*\*([^\*]+)\*\*/', $line, $matches)) {
                    try {
                        $itemDt = new DateTimeImmutable($matches[1]);
                        $itemTs = $itemDt->getTimestamp();
                        if ($itemTs >= $startTimestamp && $itemTs <= $endTimestamp) {
                            $inTargetBlock = true;
                            $foundInMd = true;
                            $newMdLines[] = rtrim($mdBlock, "\n");
                            continue;
                        }
                    } catch (\Throwable) {}
                }
            } elseif ($inTargetBlock) {
                if (str_starts_with($line, '  ') || trim($line) === '') {
                    continue;
                } else {
                    $inTargetBlock = false;
                }
            }
            $newMdLines[] = $line;
        }

        if ($foundInMd) {
            file_put_contents($mdFile, implode("\n", $newMdLines) . "\n", LOCK_EX);
            break;
        }
    }

    if (!$foundInMd) {
        $targetMonth = substr($ts, 0, 7);
        $mdFile = $vaultDir . "/Telemetria-{$targetMonth}.md";
        if (!file_exists($mdFile)) {
            $header = "---\ntags: [telemetria]\nmonth: {$targetMonth}\n---\n# Telemetria ({$targetMonth})\n\n";
            file_put_contents($mdFile, $header, LOCK_EX);
        }
        file_put_contents($mdFile, $mdBlock, FILE_APPEND | LOCK_EX);
    }
}

/**
 * Retorna todos os registros salvos nos arquivos .jsonl do vault ordenados por data.
 *
 * @param string $vaultDir
 * @param string|null $month YYYY-MM
 * @return array<int, array<string, mixed>>
 */
function get_vault_entries(string $vaultDir, ?string $month = null): array
{
    $entries = [];
    if ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $files = [$vaultDir . "/telemetria-{$month}.jsonl"];
    } else {
        $files = glob($vaultDir . '/telemetria-*.jsonl') ?: [];
        sort($files);
    }

    foreach ($files as $file) {
        if (!file_exists($file)) {
            continue;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            continue;
        }
        foreach ($lines as $line) {
            $data = json_decode($line, true);
            if (is_array($data) && !empty($data['ts'])) {
                $entries[] = $data;
            }
        }
    }

    usort($entries, function ($a, $b) {
        return strcmp((string)($a['ts'] ?? ''), (string)($b['ts'] ?? ''));
    });

    return $entries;
}

// 0. Endpoint de Dados para a Aba de Análise (GET /?data=1)
if (isset($_GET['data'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-cache');
    $month = isset($_GET['month']) ? (string)$_GET['month'] : null;
    $entries = get_vault_entries(VAULT_DIR, $month);
    echo json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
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
    const CACHE = 'biruta-v4';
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

// 4. Endpoint de Gravação (POST) com atualização de ciclo ativo (06h às 06h)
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
    $saved = 0;
    foreach ($entries as $entry) {
        save_or_update_entry(VAULT_DIR, $entry);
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
            --text-dim: #8b949e;
            --accent: #ec4899;
            --ok: #2ea043;
            --warn: #d29922;
            --err: #f85149;
            --blue: #58a6ff;
            --purple: #a371f7;
            --orange: #f0883e;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        body { background: var(--bg); color: var(--text); padding: 14px; max-width: 500px; margin: 0 auto; }
        header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        h1 { font-size: 1.05rem; color: var(--accent); letter-spacing: 0.05em; font-weight: bold; }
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
        button.action-btn { width: 100%; background: var(--accent); color: #fff; border: none; padding: 14px; border-radius: 8px; font-size: 0.95rem; font-weight: bold; cursor: pointer; }
        button.action-btn:active { opacity: 0.85; }
        button.action-btn:disabled { opacity: 0.6; cursor: not-allowed; background: var(--card); border: 1px solid var(--border); color: #8b949e; }
        #toast { text-align: center; font-size: 0.8rem; margin-top: 8px; min-height: 1.2em; }

        /* Abas */
        .tab-nav { display: flex; gap: 8px; margin-bottom: 14px; }
        .tab-btn { flex: 1; padding: 10px; border-radius: 6px; background: var(--card); border: 1px solid var(--border); color: var(--text-dim); font-weight: bold; font-size: 0.9rem; cursor: pointer; text-align: center; }
        .tab-btn.active { background: rgba(236, 72, 153, 0.15); border-color: var(--accent); color: var(--accent); }
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        /* Controles de Análise */
        .filter-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .period-group { display: flex; gap: 4px; }
        .period-btn { background: var(--card); border: 1px solid var(--border); color: var(--text-dim); padding: 5px 10px; border-radius: 4px; font-size: 0.78rem; cursor: pointer; }
        .period-btn.active { background: rgba(236, 72, 153, 0.25); border-color: var(--accent); color: #fff; }

        /* KPIs */
        .kpi-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; margin-bottom: 12px; }
        .kpi-card { background: var(--card); border: 1px solid var(--border); border-radius: 6px; padding: 10px; text-align: center; }
        .kpi-val { font-size: 1.25rem; font-weight: bold; color: var(--accent); margin-top: 3px; }
        .kpi-lbl { font-size: 0.7rem; color: var(--text-dim); text-transform: uppercase; letter-spacing: 0.05em; }

        /* Gráficos */
        .chart-box { background: var(--card); border: 1px solid var(--border); border-radius: 8px; padding: 12px; margin-bottom: 12px; }
        .chart-title { font-size: 0.85rem; font-weight: bold; color: #fff; margin-bottom: 4px; }
        .chart-desc { font-size: 0.7rem; color: var(--text-dim); margin-bottom: 8px; }
        .chart-legend { display: flex; gap: 10px; font-size: 0.72rem; flex-wrap: wrap; margin-bottom: 8px; }
        .legend-item { display: flex; align-items: center; gap: 4px; }
        .legend-dot { width: 9px; height: 9px; border-radius: 2px; }
        .chart-container { width: 100%; min-height: 120px; overflow-x: auto; }
        svg.chart-svg { width: 100%; height: 130px; display: block; }
        .chart-empty { text-align: center; color: var(--text-dim); font-size: 0.8rem; padding: 30px 0; }

        /* Mural */
        .mural-card { border-left: 3px solid var(--accent); background: rgba(13, 17, 23, 0.7); padding: 8px 10px; border-radius: 0 4px 4px 0; margin-bottom: 8px; font-size: 0.82rem; }
        .mural-meta { display: flex; justify-content: space-between; font-size: 0.7rem; color: var(--text-dim); margin-bottom: 4px; }
        .mural-text { white-space: pre-wrap; word-break: break-word; color: #e6edf3; }
    </style>
</head>
<body>

<header>
    <h1>BIRUTA</h1>
    <div style="display: flex; gap: 8px; align-items: center;">
        <button id="install-btn" type="button" style="display: none; padding: 4px 8px; font-size: 0.75rem; width: auto; background: var(--card); border: 1px solid var(--accent); color: var(--accent); border-radius: 4px;">Instalar App</button>
        <span id="queue-badge">Fila: 0</span>
    </div>
</header>

<div class="tab-nav">
    <button type="button" id="tab-btn-registro" class="tab-btn active" onclick="switchTab('registro')">Registro</button>
    <button type="button" id="tab-btn-analise" class="tab-btn" onclick="switchTab('analise')">Análise</button>
</div>

<div id="tab-registro" class="tab-content active">
<form id="telemetry-form">
    <?php if ($alreadyPosted): ?>
    <div class="banner-posted">
        ✎ Ciclo <?= htmlspecialchars($todayEntry['cycle'] ?? '') ?> ativo — Editando telemetria de hoje
    </div>
    <?php endif; ?>

    <div class="panel">
        <div class="row">
            <label>Neblina</label>
            <input type="range" id="neblina" min="0" max="10" value="<?= $vNeblina ?>" oninput="u(this)">
            <span class="val" id="v-neblina"><?= $vNeblina ?></span>
        </div>
        <div class="row">
            <label>Pilota remota</label>
            <input type="range" id="pilota_remota" min="0" max="10" value="<?= $vPilota ?>" oninput="u(this)">
            <span class="val" id="v-pilota_remota"><?= $vPilota ?></span>
        </div>
        <div class="row">
            <label>Aceleração</label>
            <input type="range" id="aceleracao" min="0" max="10" value="<?= $vAcel ?>" oninput="u(this)">
            <span class="val" id="v-aceleracao"><?= $vAcel ?></span>
        </div>
        <div class="row">
            <label>Multidão</label>
            <input type="range" id="multidao" min="0" max="10" value="<?= $vMulti ?>" oninput="u(this)">
            <span class="val" id="v-multidao"><?= $vMulti ?></span>
        </div>
        <div class="row">
            <label>Natasha</label>
            <input type="range" id="natasha" min="0" max="10" value="<?= $vNat ?>" oninput="u(this)">
            <span class="val" id="v-natasha"><?= $vNat ?></span>
        </div>
        <div class="row">
            <label>Hiperfoco</label>
            <input type="range" id="hiperfoco" min="0" max="10" value="<?= $vHiper ?>" oninput="u(this)">
            <span class="val" id="v-hiperfoco"><?= $vHiper ?></span>
        </div>
        <div class="row">
            <label>Morrer amanhã</label>
            <input type="range" id="morrer_amanha" min="0" max="10" value="<?= $vMorrer ?>" oninput="u(this)">
            <span class="val" id="v-morrer_amanha"><?= $vMorrer ?></span>
        </div>
        <div class="row">
            <label for="apagao">Apagão</label>
            <input type="checkbox" id="apagao" <?= $vApagao ? 'checked' : '' ?>>
        </div>
        <div class="row">
            <label>Lisi: Sintonia</label>
            <input type="range" id="lisi_sintonia" min="0" max="10" value="<?= $vLisiSintonia ?>" oninput="u(this)">
            <span class="val" id="v-lisi_sintonia"><?= $vLisiSintonia ?></span>
        </div>
        <div class="row">
            <label>Lisi: Atrito</label>
            <input type="range" id="lisi_atrito" min="0" max="10" value="<?= $vLisiAtrito ?>" oninput="u(this)">
            <span class="val" id="v-lisi_atrito"><?= $vLisiAtrito ?></span>
        </div>
        <div class="row">
            <label for="lisi_ruptura">Crise / Ruptura</label>
            <input type="checkbox" id="lisi_ruptura" <?= $vLisiRuptura ? 'checked' : '' ?>>
        </div>
        <div class="row">
            <label>FC</label>
            <input type="number" id="fc" value="<?= $vFc ?>" min="0" max="250" placeholder="0 = ignorar">
        </div>
        <div class="row">
            <label>Sono (h)</label>
            <input type="number" id="sono" value="<?= $vSono ?>" min="0" max="24" step="0.5">
        </div>
        <textarea id="recado" placeholder="Recado para a Natasha..."><?= htmlspecialchars($vRecado) ?></textarea>
    </div>

    <button type="submit" id="submit-btn" class="action-btn">
        <?= $alreadyPosted ? 'ATUALIZAR TELEMETRIA' : 'GRAVAR' ?>
    </button>
    <div id="toast"></div>
</form>
</div>

<div id="tab-analise" class="tab-content">
    <div class="filter-bar">
        <span style="font-size: 0.78rem; color: var(--text-dim); text-transform: uppercase;">Período:</span>
        <div class="period-group">
            <button type="button" class="period-btn" data-days="7" onclick="setPeriod(7, this)">7d</button>
            <button type="button" class="period-btn active" data-days="30" onclick="setPeriod(30, this)">30d</button>
            <button type="button" class="period-btn" data-days="90" onclick="setPeriod(90, this)">90d</button>
            <button type="button" class="period-btn" data-days="180" onclick="setPeriod(180, this)">180d</button>
            <button type="button" class="period-btn" data-days="0" onclick="setPeriod(0, this)">Tudo</button>
        </div>
    </div>

    <!-- KPIs -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-lbl">Sono Médio</div>
            <div class="kpi-val" id="kpi-sono">--</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">FC Média</div>
            <div class="kpi-val" id="kpi-fc">--</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Apagões</div>
            <div class="kpi-val" id="kpi-apagao">0</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-lbl">Crises / Ruptura</div>
            <div class="kpi-val" id="kpi-ruptura">0</div>
        </div>
    </div>

    <!-- 1. Carga Dissociativa -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Carga Dissociativa & Continuidade</span>
        </div>
        <div class="chart-desc">Desrealização (Neblina) e despersonalização (Pilota), com cortes de amnésia (linhas tracejadas vermelhas).</div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#a371f7;"></span> Neblina</span>
            <span class="legend-item"><span class="legend-dot" style="background:#58a6ff;"></span> Pilota Remota</span>
            <span class="legend-item"><span class="legend-dot" style="background:#f85149;"></span> Apagão</span>
        </div>
        <div class="chart-container" id="chart-dissociacao"></div>
    </div>

    <!-- 2. Taquipsiquismo vs Hiperfoco -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Giro do Motor vs Contenção</span>
        </div>
        <div class="chart-desc">Velocidade mental vs foco camisa de força e bug temporal de 'Morrer Amanhã'.</div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#f0883e;"></span> Aceleração</span>
            <span class="legend-item"><span class="legend-dot" style="background:#3fb950;"></span> Hiperfoco</span>
            <span class="legend-item"><span class="legend-dot" style="background:#f85149;"></span> Morrer Amanhã</span>
        </div>
        <div class="chart-container" id="chart-motor"></div>
    </div>

    <!-- 3. Matriz de Ruído Mental -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Ruído Interno: Natasha vs Multidão</span>
        </div>
        <div class="chart-desc">Dispersão de estados mentais: Fluxo transparente (TDAH/TEA) vs Intrusão hipervigilante opaca.</div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#ec4899;"></span> Último Ciclo</span>
            <span class="legend-item"><span class="legend-dot" style="background:#58a6ff;"></span> Ciclos Anteriores</span>
        </div>
        <div class="chart-container" id="chart-ruido"></div>
    </div>

    <!-- 4. Sensores Biológicos -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Termostato Biológico (Sono x FC)</span>
        </div>
        <div class="chart-desc">Horas de sono (barras azuis) e pulso adrenérgico de repouso (linha vermelha).</div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#58a6ff;"></span> Sono (h)</span>
            <span class="legend-item"><span class="legend-dot" style="background:#f85149;"></span> FC (bpm)</span>
        </div>
        <div class="chart-container" id="chart-bio"></div>
    </div>

    <!-- 5. Eixo Lisi -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Eixo Lisi (Sintonia, Atrito & Ruptura)</span>
        </div>
        <div class="chart-desc">Conexão afetiva vs fricção relacional, com disparos de impulso de término.</div>
        <div class="chart-legend">
            <span class="legend-item"><span class="legend-dot" style="background:#3fb950;"></span> Sintonia</span>
            <span class="legend-item"><span class="legend-dot" style="background:#f0883e;"></span> Atrito</span>
            <span class="legend-item"><span class="legend-dot" style="background:#f85149;"></span> Crise / Ruptura</span>
        </div>
        <div class="chart-container" id="chart-lisi"></div>
    </div>

    <!-- Mural de Recados -->
    <div class="chart-box">
        <div class="chart-header">
            <span class="chart-title">Diário & Recados para a Natasha</span>
        </div>
        <div class="chart-desc">Dimensão narrativa dos ciclos com anotações.</div>
        <div id="mural-recados"></div>
    </div>
</div>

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
        btn.disabled = false;
        btn.textContent = 'ATUALIZAR TELEMETRIA';
    }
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

        // Validação estrita: exige HTTP 200/201 + JSON assinado
        if (res.status !== 200 && res.status !== 201) {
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

// ============================================================================
// LÓGICA DA ABA DE ANÁLISE E RENDERIZAÇÃO DE GRÁFICOS SVG
// ============================================================================
let currentPeriodDays = 30;
let cachedEntries = [];

function switchTab(tab) {
    const isReg = (tab === 'registro');
    document.getElementById('tab-btn-registro').classList.toggle('active', isReg);
    document.getElementById('tab-btn-analise').classList.toggle('active', !isReg);
    document.getElementById('tab-registro').classList.toggle('active', isReg);
    document.getElementById('tab-analise').classList.toggle('active', !isReg);

    if (!isReg) {
        loadAnalysisData();
    }
}

function setPeriod(days, btn) {
    currentPeriodDays = days;
    document.querySelectorAll('.period-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    renderAllCharts();
}

async function loadAnalysisData() {
    try {
        const rawLocal = localStorage.getItem('biruta_cached_vault');
        if (rawLocal) {
            cachedEntries = JSON.parse(rawLocal);
            renderAllCharts();
        }
    } catch (e) {}

    try {
        const res = await fetch('./?data=1');
        if (res.ok) {
            const data = await res.json();
            if (Array.isArray(data)) {
                cachedEntries = data;
                localStorage.setItem('biruta_cached_vault', JSON.stringify(data));
                renderAllCharts();
            }
        }
    } catch (e) {
        // Modo offline mantido via cache local
    }
}

function getFilteredData() {
    if (!currentPeriodDays || currentPeriodDays <= 0) return cachedEntries;
    const now = Date.now();
    const cutoff = now - (currentPeriodDays * 24 * 60 * 60 * 1000);
    return cachedEntries.filter(e => {
        const t = new Date(e.ts).getTime();
        return !isNaN(t) && t >= cutoff;
    });
}

function renderAllCharts() {
    const data = getFilteredData();

    // Atualização de KPIs
    const kpiSono = document.getElementById('kpi-sono');
    const kpiFc = document.getElementById('kpi-fc');
    const kpiApagao = document.getElementById('kpi-apagao');
    const kpiRuptura = document.getElementById('kpi-ruptura');

    if (!data || data.length === 0) {
        if (kpiSono) kpiSono.textContent = '--';
        if (kpiFc) kpiFc.textContent = '--';
        if (kpiApagao) kpiApagao.textContent = '0';
        if (kpiRuptura) kpiRuptura.textContent = '0';

        const emptyMsg = '<div class="chart-empty">Nenhum dado registrado para este período.</div>';
        ['chart-dissociacao', 'chart-motor', 'chart-ruido', 'chart-bio', 'chart-lisi', 'mural-recados'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.innerHTML = emptyMsg;
        });
        return;
    }

    let sumSono = 0, countSono = 0;
    let sumFc = 0, countFc = 0;
    let totalApagao = 0;
    let totalRuptura = 0;

    data.forEach(d => {
        if (d.sono !== undefined && d.sono > 0) { sumSono += Number(d.sono); countSono++; }
        if (d.fc !== undefined && d.fc > 0) { sumFc += Number(d.fc); countFc++; }
        if (d.apagao) totalApagao++;
        if (d.lisi_ruptura) totalRuptura++;
    });

    if (kpiSono) kpiSono.textContent = countSono > 0 ? (sumSono / countSono).toFixed(1) + 'h' : '--';
    if (kpiFc) kpiFc.textContent = countFc > 0 ? Math.round(sumFc / countFc) + ' bpm' : '--';
    if (kpiApagao) kpiApagao.textContent = String(totalApagao);
    if (kpiRuptura) kpiRuptura.textContent = String(totalRuptura);

    // 1. Carga Dissociativa
    renderLineChart('chart-dissociacao', data, [
        { key: 'neblina', color: '#a371f7' },
        { key: 'pilota_remota', color: '#58a6ff' }
    ], [{ key: 'apagao', color: '#f85149' }], 10);

    // 2. Giro do Motor
    renderLineChart('chart-motor', data, [
        { key: 'aceleracao', color: '#f0883e' },
        { key: 'hiperfoco', color: '#3fb950' },
        { key: 'morrer_amanha', color: '#f85149' }
    ], [], 10);

    // 3. Matriz de Ruído
    renderScatterRuido('chart-ruido', data);

    // 4. Sensores Biológicos
    renderBioChart('chart-bio', data);

    // 5. Eixo Lisi
    renderLineChart('chart-lisi', data, [
        { key: 'lisi_sintonia', color: '#3fb950' },
        { key: 'lisi_atrito', color: '#f0883e' }
    ], [{ key: 'lisi_ruptura', color: '#f85149' }], 10);

    // 6. Mural de Recados
    renderMural('mural-recados', data);
}

function formatDateLabel(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (isNaN(d.getTime())) return '';
    const pad = n => String(n).padStart(2, '0');
    return pad(d.getDate()) + '/' + pad(d.getMonth() + 1);
}

function renderLineChart(containerId, data, series, flags, yMax = 10) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const w = 340, h = 120;
    const padLeft = 24, padRight = 14, padTop = 10, padBottom = 20;
    const plotW = w - padLeft - padRight;
    const plotH = h - padTop - padBottom;
    const n = data.length;

    let svg = `<svg viewBox="0 0 ${w} ${h}" class="chart-svg">`;

    // Linhas de grade
    [0, 5, 10].forEach(val => {
        const y = padTop + plotH - (val / yMax) * plotH;
        svg += `<line x1="${padLeft}" y1="${y}" x2="${w - padRight}" y2="${y}" stroke="#30363d" stroke-dasharray="2,2" stroke-width="1"/>`;
        svg += `<text x="${padLeft - 4}" y="${y + 3}" fill="#8b949e" font-size="8" text-anchor="end">${val}</text>`;
    });

    // Marcadores verticais de flags (Apagão / Ruptura)
    if (flags && flags.length > 0) {
        flags.forEach(f => {
            data.forEach((d, i) => {
                if (d[f.key]) {
                    const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
                    svg += `<line x1="${x}" y1="${padTop}" x2="${x}" y2="${padTop + plotH}" stroke="${f.color}" stroke-dasharray="3,3" stroke-width="1.5"/>`;
                    svg += `<circle cx="${x}" cy="${padTop + 4}" r="3" fill="${f.color}"/>`;
                }
            });
        });
    }

    // Séries de linha
    series.forEach(s => {
        const points = [];
        data.forEach((d, i) => {
            const val = Number(d[s.key] ?? 0);
            const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
            const y = padTop + plotH - (Math.min(yMax, Math.max(0, val)) / yMax) * plotH;
            points.push(`${x.toFixed(1)},${y.toFixed(1)}`);
        });

        if (points.length > 0) {
            svg += `<polyline fill="none" stroke="${s.color}" stroke-width="2" stroke-linejoin="round" points="${points.join(' ')}"/>`;
            // Pontos
            data.forEach((d, i) => {
                const val = Number(d[s.key] ?? 0);
                const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
                const y = padTop + plotH - (Math.min(yMax, Math.max(0, val)) / yMax) * plotH;
                svg += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="2.5" fill="${s.color}"/>`;
            });
        }
    });

    // Rótulos de data no eixo X
    const step = Math.max(1, Math.floor(n / 5));
    for (let i = 0; i < n; i += step) {
        const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
        svg += `<text x="${x}" y="${h - 4}" fill="#8b949e" font-size="8" text-anchor="middle">${formatDateLabel(data[i].ts)}</text>`;
    }

    svg += '</svg>';
    container.innerHTML = svg;
}

function renderScatterRuido(containerId, data) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const w = 340, h = 140;
    const padLeft = 28, padRight = 14, padTop = 12, padBottom = 22;
    const plotW = w - padLeft - padRight;
    const plotH = h - padTop - padBottom;

    let svg = `<svg viewBox="0 0 ${w} ${h}" class="chart-svg">`;

    // Quadrantes (centro em 5, 5)
    const midX = padLeft + plotW / 2;
    const midY = padTop + plotH / 2;

    svg += `<rect x="${padLeft}" y="${padTop}" width="${plotW}" height="${plotH}" fill="rgba(22, 27, 34, 0.4)" stroke="#30363d" stroke-width="1"/>`;
    svg += `<line x1="${midX}" y1="${padTop}" x2="${midX}" y2="${padTop + plotH}" stroke="#30363d" stroke-dasharray="2,2"/>`;
    svg += `<line x1="${padLeft}" y1="${midY}" x2="${padLeft + plotW}" y2="${midY}" stroke="#30363d" stroke-dasharray="2,2"/>`;

    // Rótulos dos quadrantes
    svg += `<text x="${padLeft + 4}" y="${padTop + 10}" fill="#8b949e" font-size="7">Cerco Opaco</text>`;
    svg += `<text x="${w - padRight - 4}" y="${padTop + 10}" fill="#f85149" font-size="7" text-anchor="end">Sobrecarga Crítica</text>`;
    svg += `<text x="${padLeft + 4}" y="${padTop + plotH - 4}" fill="#8b949e" font-size="7">Silêncio</text>`;
    svg += `<text x="${w - padRight - 4}" y="${padTop + plotH - 4}" fill="#58a6ff" font-size="7" text-anchor="end">Fluxo Criativo</text>`;

    // Eixos
    svg += `<text x="${midX}" y="${h - 4}" fill="#8b949e" font-size="8" text-anchor="middle">Multidão (TDAH/TEA) →</text>`;
    svg += `<text x="8" y="${midY}" fill="#8b949e" font-size="8" text-anchor="middle" transform="rotate(-90 8 ${midY})">Natasha →</text>`;

    // Pontos
    data.forEach((d, i) => {
        const xVal = Number(d.multidao ?? 0);
        const yVal = Number(d.natasha ?? 0);
        const cx = padLeft + (xVal / 10) * plotW;
        const cy = padTop + plotH - (yVal / 10) * plotH;
        const isLatest = (i === data.length - 1);

        if (isLatest) {
            svg += `<circle cx="${cx.toFixed(1)}" cy="${cy.toFixed(1)}" r="6" fill="rgba(236, 72, 153, 0.3)"/>`;
            svg += `<circle cx="${cx.toFixed(1)}" cy="${cy.toFixed(1)}" r="3.5" fill="#ec4899" stroke="#fff" stroke-width="1.5"/>`;
        } else {
            svg += `<circle cx="${cx.toFixed(1)}" cy="${cy.toFixed(1)}" r="2.8" fill="#58a6ff" opacity="0.6"/>`;
        }
    });

    svg += '</svg>';
    container.innerHTML = svg;
}

function renderBioChart(containerId, data) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const w = 340, h = 120;
    const padLeft = 24, padRight = 28, padTop = 10, padBottom = 20;
    const plotW = w - padLeft - padRight;
    const plotH = h - padTop - padBottom;
    const n = data.length;

    let svg = `<svg viewBox="0 0 ${w} ${h}" class="chart-svg">`;

    // Grade do Sono (0..12h)
    [0, 6, 12].forEach(val => {
        const y = padTop + plotH - (val / 12) * plotH;
        svg += `<line x1="${padLeft}" y1="${y}" x2="${w - padRight}" y2="${y}" stroke="#30363d" stroke-dasharray="2,2" stroke-width="1"/>`;
        svg += `<text x="${padLeft - 4}" y="${y + 3}" fill="#58a6ff" font-size="8" text-anchor="end">${val}h</text>`;
    });

    // Rótulos de FC no lado direito (40..120 bpm)
    [50, 80, 110].forEach(val => {
        const y = padTop + plotH - ((val - 40) / 80) * plotH;
        svg += `<text x="${w - padRight + 4}" y="${y + 3}" fill="#f85149" font-size="8" text-anchor="start">${val}</text>`;
    });

    // Barras de Sono
    const barWidth = Math.max(3, Math.min(14, (plotW / n) * 0.55));
    data.forEach((d, i) => {
        const sono = Number(d.sono ?? 0);
        const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2) - barWidth / 2;
        const barH = (Math.min(12, Math.max(0, sono)) / 12) * plotH;
        const y = padTop + plotH - barH;
        svg += `<rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barWidth.toFixed(1)}" height="${barH.toFixed(1)}" rx="1.5" fill="rgba(88, 166, 255, 0.45)" stroke="#58a6ff" stroke-width="1"/>`;
    });

    // Linha de FC (40 a 120 bpm)
    const fcPoints = [];
    data.forEach((d, i) => {
        const fc = Number(d.fc ?? 0);
        if (fc > 0) {
            const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
            const clampedFc = Math.min(120, Math.max(40, fc));
            const y = padTop + plotH - ((clampedFc - 40) / 80) * plotH;
            fcPoints.push(`${x.toFixed(1)},${y.toFixed(1)}`);
        }
    });

    if (fcPoints.length > 0) {
        svg += `<polyline fill="none" stroke="#f85149" stroke-width="1.8" stroke-linejoin="round" points="${fcPoints.join(' ')}"/>`;
        data.forEach((d, i) => {
            const fc = Number(d.fc ?? 0);
            if (fc > 0) {
                const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
                const clampedFc = Math.min(120, Math.max(40, fc));
                const y = padTop + plotH - ((clampedFc - 40) / 80) * plotH;
                svg += `<circle cx="${x.toFixed(1)}" cy="${y.toFixed(1)}" r="2.2" fill="#f85149"/>`;
            }
        });
    }

    // Datas no rodapé
    const step = Math.max(1, Math.floor(n / 5));
    for (let i = 0; i < n; i += step) {
        const x = padLeft + (n > 1 ? (i / (n - 1)) * plotW : plotW / 2);
        svg += `<text x="${x}" y="${h - 4}" fill="#8b949e" font-size="8" text-anchor="middle">${formatDateLabel(data[i].ts)}</text>`;
    }

    svg += '</svg>';
    container.innerHTML = svg;
}

function renderMural(containerId, data) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const entriesWithNotes = data
        .filter(d => d.recado && d.recado.trim().length > 0)
        .slice()
        .reverse();

    if (entriesWithNotes.length === 0) {
        container.innerHTML = '<div class="chart-empty" style="padding: 15px 0;">Nenhum recado registrado no período.</div>';
        return;
    }

    let html = '';
    entriesWithNotes.forEach(d => {
        const dt = new Date(d.ts);
        const dateStr = !isNaN(dt.getTime()) ? dt.toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : (d.ts || '');
        const metaTags = [];
        if (d.neblina !== undefined) metaTags.push(`Neb: ${d.neblina}`);
        if (d.aceleracao !== undefined) metaTags.push(`Acel: ${d.aceleracao}`);
        if (d.natasha !== undefined) metaTags.push(`Nat: ${d.natasha}`);
        if (d.lisi_ruptura) metaTags.push('⚠️ Ruptura');
        if (d.apagao) metaTags.push('⚡ Apagão');

        html += `<div class="mural-card">
            <div class="mural-meta">
                <span>${dateStr}</span>
                <span>${metaTags.join(' • ')}</span>
            </div>
            <div class="mural-text">${escapeHtml(d.recado)}</div>
        </div>`;
    });

    container.innerHTML = html;
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
</script>
</body>
</html>
