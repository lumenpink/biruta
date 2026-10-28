<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected static int $port;
    /** @var resource|null */
    protected static $serverProcess = null;
    /** @var array<int, resource> */
    protected static array $serverPipes = [];
    public static string $tempVault;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$port = rand(19000, 25000);
        self::$tempVault = sys_get_temp_dir() . '/biruta_vault_' . uniqid();
        mkdir(self::$tempVault, 0755, true);

        $birutaDir = dirname(__DIR__);
        $cmd = [
            PHP_BINARY,
            '-S',
            '127.0.0.1:' . self::$port,
            '-t',
            $birutaDir,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = array_merge($_ENV, [
            'VAULT_DIR' => self::$tempVault,
        ]);

        self::$serverProcess = proc_open($cmd, $descriptors, self::$serverPipes, $birutaDir, $env);
        usleep(150000);
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::cleanDir(self::$tempVault);
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
        }
        self::deleteDir(self::$tempVault);
        parent::tearDownAfterClass();
    }

    public function request(string $method, string $path, ?string $body = null): array
    {
        $url = 'http://127.0.0.1:' . self::$port . $path;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_PROXY, '');
        curl_setopt($ch, CURLOPT_NOPROXY, '*');
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($body),
            ]);
        }

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return [
            'status' => $status,
            'body' => $response !== false ? $response : '',
        ];
    }

    public static function cleanDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                self::deleteDir($path);
            } else {
                @unlink($path);
            }
        }
    }

    public static function deleteDir(string $dir): void
    {
        self::cleanDir($dir);
        @rmdir($dir);
    }
}
