<?php

declare(strict_types=1);

it('serve o ícone SVG do PWA com headers corretos', function () {
    $res = $this->request('GET', '/?icon=1');

    expect($res['status'])->toBe(200)
        ->and($res['body'])->toContain('<svg xmlns="http://www.w3.org/2000/svg"')
        ->and($res['body'])->toContain('viewBox="0 0 100 100"')
        ->and($res['body'])->toContain('fill="#ec4899"');
});

it('serve o manifesto PWA com os parâmetros corretos', function () {
    $res = $this->request('GET', '/?manifest=1');

    expect($res['status'])->toBe(200);

    $manifest = json_decode($res['body'], true);
    expect($manifest)->toBeArray()
        ->and($manifest['id'])->toBe('/?source=pwa')
        ->and($manifest['name'])->toBe('Biruta Telemetria')
        ->and($manifest['short_name'])->toBe('Biruta')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('./')
        ->and($manifest['scope'])->toBe('./')
        ->and($manifest['icons'])->toHaveCount(1)
        ->and($manifest['icons'][0]['src'])->toBe('?icon=1')
        ->and($manifest['icons'][0]['purpose'])->toBe('any maskable');
});

it('serve o service worker com ciclo completo e precache', function () {
    $res = $this->request('GET', '/?sw=1');

    expect($res['status'])->toBe(200)
        ->and($res['body'])->toContain("const CACHE = 'biruta-v")
        ->and($res['body'])->toContain("self.addEventListener('install'")
        ->and($res['body'])->toContain("'?manifest=1'")
        ->and($res['body'])->toContain("'?icon=1'")
        ->and($res['body'])->toContain("self.addEventListener('activate'")
        ->and($res['body'])->toContain("self.clients.claim()")
        ->and($res['body'])->toContain("self.addEventListener('fetch'");
});

it('renderiza a interface web com metatags de PWA e suporte a instalacao', function () {
    $res = $this->request('GET', '/');

    expect($res['status'])->toBe(200)
        ->and($res['body'])->toContain('<!DOCTYPE html>')
        ->and($res['body'])->toContain('<title>Biruta — Telemetria</title>')
        ->and($res['body'])->toContain('rel="manifest" href="?manifest=1" crossorigin="use-credentials"')
        ->and($res['body'])->toContain('rel="icon" type="image/svg+xml" href="?icon=1"')
        ->and($res['body'])->toContain('rel="apple-touch-icon" href="?icon=1"')
        ->and($res['body'])->toContain('name="mobile-web-app-capable" content="yes"')
        ->and($res['body'])->toContain('name="apple-mobile-web-app-capable" content="yes"')
        ->and($res['body'])->toContain('beforeinstallprompt')
        ->and($res['body'])->toContain('id="neblina"')
        ->and($res['body'])->toContain('id="pilota_remota"')
        ->and($res['body'])->toContain('id="recado"');
});

it('rejeita requisições POST com payload inválido retornando HTTP 400', function () {
    $res = $this->request('POST', '/', 'invalid-non-json');

    expect($res['status'])->toBe(400);

    $data = json_decode($res['body'], true);
    expect($data)->toBe(['ack' => 'ERR_INVALID_PAYLOAD']);
});

it('processa entrada de telemetria individual e grava no vault em JSONL e Markdown', function () {
    $payload = [
        'ts' => '2026-10-27T12:00:00-03:00',
        'neblina' => 3,
        'pilota_remota' => 1,
        'aceleracao' => 4,
        'multidao' => 2,
        'natasha' => 0,
        'hiperfoco' => 5,
        'morrer_amanha' => 0,
        'apagao' => false,
        'fc' => 72,
        'sono' => 7.5,
        'recado' => 'Sessão de testes Pest com conformidade GOST'
    ];

    $res = $this->request('POST', '/', json_encode($payload));

    expect($res['status'])->toBe(201);
    $data = json_decode($res['body'], true);
    expect($data)->toBe([
        'ack' => 'BAQUARA_TELEMETRY_OK',
        'saved' => 1,
    ]);

    // Verificar gravação no vault
    $jsonlPath = self::$tempVault . '/telemetria-2026-10.jsonl';
    $mdPath = self::$tempVault . '/Telemetria-2026-10.md';

    expect(file_exists($jsonlPath))->toBeTrue();
    expect(file_exists($mdPath))->toBeTrue();

    $jsonlContent = file_get_contents($jsonlPath);
    expect($jsonlContent)->toContain('Sessão de testes Pest');

    $mdContent = file_get_contents($mdPath);
    expect($mdContent)->toContain('tags: [telemetria]')
        ->and($mdContent)->toContain('[neblina:: 3]')
        ->and($mdContent)->toContain('[aceleracao:: 4]')
        ->and($mdContent)->toContain('[fc:: 72]')
        ->and($mdContent)->toContain('[sono:: 7.5]')
        ->and($mdContent)->toContain('**Recado:** "Sessão de testes Pest com conformidade GOST"');
});

it('processa lotes de telemetria preservando todos os registros', function () {
    $batch = [
        [
            'ts' => '2026-10-27T08:00:00-03:00',
            'neblina' => 1,
            'recado' => 'Manhã'
        ],
        [
            'ts' => '2026-10-27T18:00:00-03:00',
            'neblina' => 2,
            'recado' => 'Tarde'
        ]
    ];

    $res = $this->request('POST', '/', json_encode($batch));

    expect($res['status'])->toBe(201);
    $data = json_decode($res['body'], true);
    expect($data['saved'])->toBe(2);

    $jsonlPath = self::$tempVault . '/telemetria-2026-10.jsonl';
    $lines = file($jsonlPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    expect($lines)->toHaveCount(2);
});
