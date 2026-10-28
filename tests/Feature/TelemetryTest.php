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
        ->and($res['body'])->toContain('id="recado"')
        ->and($res['body'])->toContain('id="lisi_sintonia"')
        ->and($res['body'])->toContain('id="lisi_atrito"')
        ->and($res['body'])->toContain('id="lisi_ruptura"')
        ->and($res['body'])->toContain('Lisi: Sintonia')
        ->and($res['body'])->toContain('Lisi: Atrito')
        ->and($res['body'])->toContain('Crise / Ruptura');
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
        'lisi_sintonia' => 8,
        'lisi_atrito' => 1,
        'lisi_ruptura' => false,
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
    expect($jsonlContent)->toContain('Sessão de testes Pest')
        ->and($jsonlContent)->toContain('"lisi_sintonia":8')
        ->and($jsonlContent)->toContain('"lisi_atrito":1')
        ->and($jsonlContent)->toContain('"lisi_ruptura":false');

    $mdContent = file_get_contents($mdPath);
    expect($mdContent)->toContain('tags: [telemetria]')
        ->and($mdContent)->toContain('[neblina:: 3]')
        ->and($mdContent)->toContain('[aceleracao:: 4]')
        ->and($mdContent)->toContain('[fc:: 72]')
        ->and($mdContent)->toContain('[sono:: 7.5]')
        ->and($mdContent)->toContain('[lisi_sintonia:: 8]')
        ->and($mdContent)->toContain('[lisi_atrito:: 1]')
        ->and($mdContent)->toContain('[lisi_ruptura:: false]')
        ->and($mdContent)->toContain('**Recado:** "Sessão de testes Pest com conformidade GOST"');
});

it('processa e persiste métricas relacionais do Eixo Lisi com ruptura ativada', function () {
    $payload = [
        'ts' => '2026-10-27T18:00:00-03:00',
        'lisi_sintonia' => 2,
        'lisi_atrito' => 9,
        'lisi_ruptura' => true,
        'recado' => 'Crise aguda de relacionamento'
    ];

    $res = $this->request('POST', '/', json_encode($payload));
    expect($res['status'])->toBe(201);

    $mdPath = self::$tempVault . '/Telemetria-2026-10.md';
    $mdContent = file_get_contents($mdPath);
    expect($mdContent)->toContain('[lisi_sintonia:: 2]')
        ->and($mdContent)->toContain('[lisi_atrito:: 9]')
        ->and($mdContent)->toContain('[lisi_ruptura:: true]');
});

it('permite atualizar registro dentro do mesmo ciclo das 6h atualizando JSONL e Markdown', function () {
    // Primeiro envio no ciclo 2026-10-27 (10:00 da manhã - apenas sono e neblina)
    $primeiro = [
        'ts' => '2026-10-27T10:00:00-03:00',
        'neblina' => 2,
        'sono' => 8.0,
        'recado' => 'Primeiro registro pela manhã'
    ];
    $res1 = $this->request('POST', '/', json_encode($primeiro));
    expect($res1['status'])->toBe(201);

    // Segundo envio no mesmo ciclo (22:30 da noite) -> Deve atualizar com sucesso!
    $atualizado = [
        'ts' => '2026-10-27T22:30:00-03:00',
        'neblina' => 5,
        'aceleracao' => 7,
        'sono' => 8.0,
        'recado' => 'Completando telemetria à noite'
    ];
    $res2 = $this->request('POST', '/', json_encode($atualizado));
    expect(in_array($res2['status'], [200, 201]))->toBeTrue();
    $data2 = json_decode($res2['body'], true);
    expect($data2['ack'])->toBe('BAQUARA_TELEMETRY_OK');

    // Valida no arquivo .jsonl que não há duplicação e sim atualização
    $jsonlPath = self::$tempVault . '/telemetria-2026-10.jsonl';
    $lines = file($jsonlPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    expect(count($lines))->toBe(1);
    expect($lines[0])->toContain('"aceleracao":7')
        ->and($lines[0])->toContain('Completando telemetria à noite');

    // Valida no arquivo Markdown que o registro foi atualizado
    $mdPath = self::$tempVault . '/Telemetria-2026-10.md';
    $mdContent = file_get_contents($mdPath);
    expect($mdContent)->toContain('[aceleracao:: 7]')
        ->and($mdContent)->toContain('Completando telemetria à noite')
        ->and($mdContent)->not->toContain('Primeiro registro pela manhã');
});

it('permite envio em novo ciclo apos as 06h00', function () {
    // Envio no ciclo 2026-10-27
    $ciclo1 = [
        'ts' => '2026-10-27T20:00:00-03:00',
        'neblina' => 1,
        'recado' => 'Dia anterior'
    ];
    $res1 = $this->request('POST', '/', json_encode($ciclo1));
    expect($res1['status'])->toBe(201);

    // Envio no novo ciclo 2026-10-28 (após as 06:00:00)
    $ciclo2 = [
        'ts' => '2026-10-28T06:05:00-03:00',
        'neblina' => 2,
        'recado' => 'Novo dia após as 6h'
    ];
    $res2 = $this->request('POST', '/', json_encode($ciclo2));
    expect($res2['status'])->toBe(201);

    $data = json_decode($res2['body'], true);
    expect($data['ack'])->toBe('BAQUARA_TELEMETRY_OK');
});

it('reflete na interface web quando o ciclo ativo ja possui registro permitindo edicao', function () {
    // Grava entrada para o ciclo atual
    $nowIso = date('c');
    $payload = [
        'ts' => $nowIso,
        'neblina' => 4,
        'recado' => 'Registro ativo do ciclo'
    ];
    $resPost = $this->request('POST', '/', json_encode($payload));
    expect($resPost['status'])->toBe(201);

    // Consulta GET /
    $resGet = $this->request('GET', '/');
    expect($resGet['status'])->toBe(200)
        ->and($resGet['body'])->not->toContain(' disabled')
        ->and($resGet['body'])->toContain('ATUALIZAR TELEMETRIA')
        ->and($resGet['body'])->toContain('Editando telemetria de hoje');
});

it('permite atualizar ciclo que cruza a virada do mes e criar novo ciclo apos as 06h', function () {
    // Primeiro envio na noite do último dia do mês (ciclo 2026-10-31)
    $fimDeMes = [
        'ts' => '2026-10-31T23:30:00-03:00',
        'neblina' => 3,
        'recado' => 'Fim de outubro'
    ];
    $res1 = $this->request('POST', '/', json_encode($fimDeMes));
    expect($res1['status'])->toBe(201);

    // Segundo envio na madrugada do dia 1 do mês seguinte (04:15 antes das 06:00 -> atualiza o ciclo 2026-10-31)
    $madrugadaNovoMes = [
        'ts' => '2026-11-01T04:15:00-03:00',
        'neblina' => 4,
        'recado' => 'Madrugada de novembro atualizando ciclo de 31/10'
    ];
    $res2 = $this->request('POST', '/', json_encode($madrugadaNovoMes));
    expect(in_array($res2['status'], [200, 201]))->toBeTrue();
    $data2 = json_decode($res2['body'], true);
    expect($data2['ack'])->toBe('BAQUARA_TELEMETRY_OK');

    // Terceiro envio após as 06:00 do dia 1 do mês seguinte (novo ciclo 2026-11-01)
    $novoMesAposSeis = [
        'ts' => '2026-11-01T06:30:00-03:00',
        'neblina' => 2,
        'recado' => 'Manhã de novembro novo ciclo'
    ];
    $res3 = $this->request('POST', '/', json_encode($novoMesAposSeis));
    expect($res3['status'])->toBe(201);
});

it('renderiza os controles da aba de analise na interface web', function () {
    $res = $this->request('GET', '/');
    expect($res['status'])->toBe(200)
        ->and($res['body'])->toContain('id="tab-btn-registro"')
        ->and($res['body'])->toContain('id="tab-btn-analise"')
        ->and($res['body'])->toContain('id="tab-registro"')
        ->and($res['body'])->toContain('id="tab-analise"')
        ->and($res['body'])->toContain('data-days="90"')
        ->and($res['body'])->toContain('data-days="180"')
        ->and($res['body'])->toContain('id="chart-dissociacao"')
        ->and($res['body'])->toContain('id="chart-motor"')
        ->and($res['body'])->toContain('id="chart-ruido"')
        ->and($res['body'])->toContain('id="chart-bio"')
        ->and($res['body'])->toContain('id="chart-lisi"');
});

it('expoe endpoint GET /?data=1 com historico de telemetria do vault em JSON', function () {
    // Insere registros no vault
    $item1 = [
        'ts' => '2026-10-25T12:00:00-03:00',
        'neblina' => 5,
        'aceleracao' => 8,
        'sono' => 6.0,
        'recado' => 'Primeiro dia'
    ];
    $item2 = [
        'ts' => '2026-10-26T12:00:00-03:00',
        'neblina' => 2,
        'aceleracao' => 4,
        'sono' => 8.0,
        'recado' => 'Segundo dia'
    ];

    $this->request('POST', '/', json_encode($item1));
    $this->request('POST', '/', json_encode($item2));

    $res = $this->request('GET', '/?data=1');
    expect($res['status'])->toBe(200);

    $json = json_decode($res['body'], true);
    expect($json)->toBeArray()
        ->and(count($json))->toBeGreaterThanOrEqual(2);

    $entry = $json[0];
    expect($entry)->toHaveKey('ts')
        ->and($entry)->toHaveKey('neblina');
});

it('permite filtrar endpoint de telemetria por mes especifico', function () {
    $outubro = [
        'ts' => '2026-10-15T10:00:00-03:00',
        'neblina' => 3
    ];
    $novembro = [
        'ts' => '2026-11-05T10:00:00-03:00',
        'neblina' => 7
    ];
    $this->request('POST', '/', json_encode($outubro));
    $this->request('POST', '/', json_encode($novembro));

    $res = $this->request('GET', '/?data=1&month=2026-10');
    expect($res['status'])->toBe(200);
    $json = json_decode($res['body'], true);

    foreach ($json as $item) {
        expect(str_starts_with($item['ts'], '2026-10'))->toBeTrue();
    }
});

it('permite registrar ciclo com FC zerada indicando medicao ausente', function () {
    $payload = [
        'ts' => '2026-10-27T14:00:00-03:00',
        'neblina' => 3,
        'fc' => 0,
        'sono' => 7.0
    ];
    $res = $this->request('POST', '/', json_encode($payload));
    expect(in_array($res['status'], [200, 201]))->toBeTrue();

    $resData = $this->request('GET', '/?data=1');
    $json = json_decode($resData['body'], true);
    expect($json)->toBeArray();

    $found = false;
    foreach ($json as $item) {
        if ($item['ts'] === $payload['ts']) {
            expect($item['fc'])->toBe(0);
            $found = true;
            break;
        }
    }
    expect($found)->toBeTrue();
});
