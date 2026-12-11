<?php

declare(strict_types=1);

use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Enums\Font;
use Yilanboy\Preview\Text\FontStorage;

afterEach(function () {
    FontStorage::reset();
});

/**
 * Start a tiny single-shot loopback HTTP server that serves a canned sequence
 * of raw HTTP responses and returns its base URL + process handle.
 *
 * @param  list<string>  $responses
 * @return array{url: string, process: resource}
 */
function start_mock_http_server(array $responses): array
{
    $script = <<<'PHP'
        $responses = json_decode(stream_get_contents(STDIN), true);
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($server === false) {
            exit(1);
        }
        $name = stream_socket_get_name($server, false);
        fwrite(STDOUT, "http://{$name}\n");
        fflush(STDOUT);

        foreach ($responses as $rawResponse) {
            $conn = stream_socket_accept($server, 5);
            if ($conn === false) {
                break;
            }
            fread($conn, 4096);
            fwrite($conn, base64_decode($rawResponse));
            fclose($conn);
        }
        fclose($server);
        PHP;

    $encoded = json_encode(array_map('base64_encode', $responses), JSON_THROW_ON_ERROR);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open([PHP_BINARY, '-r', $script], $descriptors, $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Failed to start mock HTTP server');
    }

    fwrite($pipes[0], $encoded);
    fclose($pipes[0]);

    $url = trim((string) fgets($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);

    if ($url === '') {
        proc_close($process);
        throw new RuntimeException('Mock HTTP server did not report a listening address');
    }

    return ['url' => $url, 'process' => $process];
}

/**
 * Start a loopback HTTP server that serves canned responses in sequence (repeating
 * the last response for subsequent requests) and reports the total request count
 * when stopped.
 *
 * @param  list<array{response: string, delayMs?: int}>  $responses
 * @return array{url: string, stop: Closure(): int}
 */
function start_counting_http_server(array $responses): array
{
    $script = <<<'PHP'
        $config = json_decode((string) fgets(STDIN), true);
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($server === false) {
            exit(1);
        }
        stream_set_blocking($server, false);
        stream_set_blocking(STDIN, false);

        $name = stream_socket_get_name($server, false);
        fwrite(STDOUT, "http://{$name}\n");
        fflush(STDOUT);

        $count = 0;
        $lastIndex = count($config) - 1;

        while (true) {
            $read = [$server, STDIN];
            $write = null;
            $except = null;
            $ready = stream_select($read, $write, $except, 10);
            if ($ready === false || $ready === 0) {
                break;
            }

            if (in_array($server, $read, true)) {
                $conn = stream_socket_accept($server, 0);
                if ($conn !== false) {
                    stream_set_blocking($conn, true);
                    stream_set_timeout($conn, 2);
                    fread($conn, 4096);
                    $entry = $config[min($count, $lastIndex)];
                    $count++;
                    if (($entry['delayMs'] ?? 0) > 0) {
                        usleep($entry['delayMs'] * 1000);
                    }
                    fwrite($conn, base64_decode($entry['response']));
                    fclose($conn);
                }
            }

            if (in_array(STDIN, $read, true)) {
                $chunk = fread(STDIN, 1024);
                if ($chunk === '' || $chunk === false || feof(STDIN)) {
                    break;
                }
            }
        }

        fclose($server);
        fwrite(STDOUT, "{$count}\n");
        fflush(STDOUT);
        PHP;

    $payload = array_map(
        static fn (array $entry): array => [
            'response' => base64_encode($entry['response']),
            'delayMs' => $entry['delayMs'] ?? 0,
        ],
        $responses,
    );

    $encoded = json_encode($payload, JSON_THROW_ON_ERROR)."\n";
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open([PHP_BINARY, '-r', $script], $descriptors, $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Failed to start counting HTTP server');
    }

    fwrite($pipes[0], $encoded);
    fflush($pipes[0]);

    $url = trim((string) fgets($pipes[1]));
    if ($url === '') {
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        throw new RuntimeException('Counting HTTP server did not report a listening address');
    }

    $stopped = false;
    $requestCount = 0;

    return [
        'url' => $url,
        'stop' => static function () use (&$stopped, &$requestCount, $process, $pipes): int {
            if ($stopped) {
                return $requestCount;
            }
            $stopped = true;
            fclose($pipes[0]);
            $requestCount = (int) trim((string) fgets($pipes[1]));
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);

            return $requestCount;
        },
    ];
}

/**
 * Spawn a child PHP process that calls FontStorage::resolve(Font::Inter).
 *
 * @return array{process: resource, pipes: array<int, resource>}
 */
function spawnFontResolverWorker(string $storageDir, string $baseUrl, bool $signalReady = false): array
{
    $autoload = realpath(__DIR__.'/../../vendor/autoload.php');
    if ($autoload === false) {
        throw new RuntimeException('Unable to locate vendor/autoload.php');
    }

    $readyLine = $signalReady ? "fwrite(STDOUT, \"READY\\n\");\nfflush(STDOUT);\n" : '';
    $workerScript = <<<PHP
        require \$argv[1];
        Yilanboy\\Preview\\Text\\FontStorage::setStoragePath(\$argv[2]);
        Yilanboy\\Preview\\Text\\FontStorage::setBaseUrl(\$argv[3]);
        {$readyLine}try {
            \$path = Yilanboy\\Preview\\Text\\FontStorage::resolve(Yilanboy\\Preview\\Text\\Enums\\Font::Inter);
            fwrite(STDOUT, \$path."\\n");
        } catch (Throwable \$e) {
            fwrite(STDERR, \$e::class.': '.\$e->getMessage());
            exit(1);
        }
        PHP;

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open(
        [PHP_BINARY, '-r', $workerScript, '--', $autoload, $storageDir, $baseUrl],
        $descriptors,
        $pipes,
    );

    if (! is_resource($process)) {
        throw new RuntimeException('Failed to spawn font resolver worker');
    }

    fclose($pipes[0]);

    return ['process' => $process, 'pipes' => $pipes];
}

it('defaults to system temp directory for storage path', function () {
    expect(FontStorage::getStoragePath())->toBe(sys_get_temp_dir().'/yilanboy-preview/fonts');
});

it('allows setting a custom storage path', function () {
    FontStorage::setStoragePath('/tmp/custom-font-storage');
    expect(FontStorage::getStoragePath())->toBe('/tmp/custom-font-storage');

    // Strips trailing slashes
    FontStorage::setStoragePath('/tmp/custom-font-storage/');
    expect(FontStorage::getStoragePath())->toBe('/tmp/custom-font-storage');
});

it('defaults to jsdelivr CDN for base URL', function () {
    expect(FontStorage::getBaseUrl())->toBe('https://cdn.jsdelivr.net/gh/yilanboy/preview@2.5.0/fonts');
});

it('allows setting a custom base URL', function () {
    FontStorage::setBaseUrl('https://my-cdn.example.com/fonts');
    expect(FontStorage::getBaseUrl())->toBe('https://my-cdn.example.com/fonts');

    // Strips trailing slashes
    FontStorage::setBaseUrl('https://my-cdn.example.com/fonts/');
    expect(FontStorage::getBaseUrl())->toBe('https://my-cdn.example.com/fonts');
});

it('returns cached font without downloading when file exists', function () {
    $tempDir = sys_get_temp_dir().'/preview-cache-test-'.bin2hex(random_bytes(4));
    mkdir($tempDir, 0777, true);

    $fontFile = $tempDir.'/inter.ttf';
    file_put_contents($fontFile, 'cached-font');

    FontStorage::setStoragePath($tempDir);
    // Point base url to invalid host to prove it doesn't try to download
    FontStorage::setBaseUrl('http://invalid.nonexistent.domain');

    expect(FontStorage::resolve(Font::Inter))->toBe($fontFile);

    unlink($fontFile);
    rmdir($tempDir);
});

it('downloads and caches a font successfully', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-mock-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-mock-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0777, true);

    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $mockRemoteFont = $remoteDir.'/inter.ttf';
    copy($fixtureFont, $mockRemoteFont);

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    try {
        $resolved = FontStorage::resolve(Font::Inter);

        expect($resolved)
            ->toBe($storageDir.'/inter.ttf')
            ->and(file_exists($resolved))
            ->toBeTrue()
            ->and(hash_file('sha256', $resolved))
            ->toBe(hash_file('sha256', $fixtureFont));
    } finally {
        @unlink($mockRemoteFont);
        @rmdir($remoteDir);
        @unlink($storageDir.'/inter.ttf');
        @rmdir($storageDir);
    }
});

it('throws RenderFailure when download source fails', function () {
    $storageDir = sys_get_temp_dir().'/preview-storage-fail-'.bin2hex(random_bytes(4));
    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl('/nonexistent/path');

    expect(fn () => FontStorage::resolve(Font::Inter))
        ->toThrow(RenderFailure::class, 'Failed to download font [inter.ttf]');

    if (is_dir($storageDir)) {
        rmdir($storageDir);
    }
});

it('throws RenderFailure and cleans up temporary file when downloaded file is not a valid font', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-invalid-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-invalid-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0777, true);

    // Not a valid TTF header (e.g. 404 HTML body)
    $mockRemoteFont = $remoteDir.'/inter.ttf';
    file_put_contents($mockRemoteFont, '<html>404 Not Found</html>');

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    expect(fn () => FontStorage::resolve(Font::Inter))
        ->toThrow(RenderFailure::class, 'does not match the expected checksum')
        ->and(file_exists($storageDir.'/inter.ttf'))
        ->toBeFalse()
        ->and(glob($storageDir.'/*.tmp.*'))
        ->toBeEmpty();

    unlink($mockRemoteFont);
    rmdir($remoteDir);
    rmdir($storageDir);
});

it('rejects a valid font whose checksum does not match and keeps no file', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-checksum-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-checksum-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0o777, true);

    // A perfectly loadable font, just not the pinned one.
    copy(__DIR__.'/../Fixtures/fonts/inter-regular.ttf', $remoteDir.'/inter.ttf');

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'does not match the expected checksum')
            ->and(file_exists($storageDir.'/inter.ttf'))
            ->toBeFalse()
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty();
    } finally {
        @unlink($remoteDir.'/inter.ttf');
        @rmdir($remoteDir);
        @rmdir($storageDir);
    }
});

it('throws RenderFailure and cleans up temporary file when downloaded font is truncated', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-trunc-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-trunc-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0777, true);

    $mockRemoteFont = $remoteDir.'/inter.ttf';
    $partial = file_get_contents(__DIR__.'/../../fonts/inter.ttf', length: 512);
    file_put_contents($mockRemoteFont, $partial !== false ? $partial : '');

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'does not match the expected checksum')
            ->and(file_exists($storageDir.'/inter.ttf'))
            ->toBeFalse()
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty();
    } finally {
        @unlink($mockRemoteFont);
        @rmdir($remoteDir);
        @rmdir($storageDir);
    }
});

it('throws RenderFailure and cleans up when HTTP response body is shorter than Content-Length', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $fullBytes = file_get_contents($fixtureFont);
    expect($fullBytes)->toBeString();

    $truncated = substr((string) $fullBytes, 0, 2048);
    $expectedLength = strlen((string) $fullBytes);

    $response = "HTTP/1.1 200 OK\r\n"."Content-Length: {$expectedLength}\r\n"."Connection: close\r\n\r\n".$truncated;

    $server = start_mock_http_server([$response]);
    $storageDir = sys_get_temp_dir().'/preview-storage-http-trunc-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($server['url']);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'Failed to download font [inter.ttf]')
            ->and(file_exists($storageDir.'/inter.ttf'))
            ->toBeFalse()
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty();
    } finally {
        proc_close($server['process']);
        @rmdir($storageDir);
    }
});

it('throws RenderFailure and cleans up when close-delimited HTTP response is truncated halfway', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $fullBytes = (string) file_get_contents($fixtureFont);
    $truncated = substr($fullBytes, 0, intdiv(strlen($fullBytes), 2));

    // No Content-Length header — relies on the checksum rejecting the partial body.
    $response = "HTTP/1.1 200 OK\r\n"."Connection: close\r\n\r\n".$truncated;

    $server = start_mock_http_server([$response]);
    $storageDir = sys_get_temp_dir().'/preview-storage-http-close-trunc-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($server['url']);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'does not match the expected checksum')
            ->and(file_exists($storageDir.'/inter.ttf'))
            ->toBeFalse()
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty();
    } finally {
        proc_close($server['process']);
        @rmdir($storageDir);
    }
});

it('throws RenderFailure and cleans up when HTTP server returns an error status', function () {
    $response = "HTTP/1.1 404 Not Found\r\n"."Content-Length: 9\r\n"."Connection: close\r\n\r\n".'Not Found';

    $server = start_mock_http_server([$response]);
    $storageDir = sys_get_temp_dir().'/preview-storage-http-404-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($server['url']);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'Failed to download font [inter.ttf]')
            ->and(file_exists($storageDir.'/inter.ttf'))
            ->toBeFalse()
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty();
    } finally {
        proc_close($server['process']);
        @rmdir($storageDir);
    }
});

it('follows HTTP redirects and caches the downloaded font', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $fontBytes = (string) file_get_contents($fixtureFont);
    $fontLength = strlen($fontBytes);

    $redirect =
        "HTTP/1.1 302 Found\r\n"."Location: /cdn/inter.ttf\r\n"."Content-Length: 0\r\n"."Connection: close\r\n\r\n";

    $ok = "HTTP/1.1 200 OK\r\n"."Content-Length: {$fontLength}\r\n"."Connection: close\r\n\r\n".$fontBytes;

    $server = start_mock_http_server([$redirect, $ok]);
    $storageDir = sys_get_temp_dir().'/preview-storage-http-redir-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($server['url']);

    try {
        $resolved = FontStorage::resolve(Font::Inter);

        expect($resolved)
            ->toBe($storageDir.'/inter.ttf')
            ->and(file_exists($resolved))
            ->toBeTrue()
            ->and(hash_file('sha256', $resolved))
            ->toBe(hash_file('sha256', $fixtureFont));
    } finally {
        proc_close($server['process']);
        @unlink($storageDir.'/inter.ttf');
        @rmdir($storageDir);
    }
});

it('prevents concurrent processes from downloading the same font more than once on a cold cache', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $fontBytes = (string) file_get_contents($fixtureFont);
    $fontLength = strlen($fontBytes);

    $ok = "HTTP/1.1 200 OK\r\n"."Content-Length: {$fontLength}\r\n"."Connection: close\r\n\r\n".$fontBytes;

    // Delay response slightly so all concurrent workers overlap on the cold cache.
    $server = start_counting_http_server([
        ['response' => $ok, 'delayMs' => 150],
    ]);
    $storageDir = sys_get_temp_dir().'/preview-storage-concurrent-'.bin2hex(random_bytes(4));
    $workers = [];

    try {
        for ($i = 0; $i < 8; $i++) {
            $workers[] = spawnFontResolverWorker($storageDir, $server['url']);
        }

        foreach ($workers as $worker) {
            $stdout = trim((string) stream_get_contents($worker['pipes'][1]));
            $stderr = trim((string) stream_get_contents($worker['pipes'][2]));
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exitCode = proc_close($worker['process']);

            expect($exitCode)
                ->toBe(0, "Worker failed: {$stderr}")
                ->and($stdout)
                ->toBe($storageDir.'/inter.ttf');
        }

        $requestCount = $server['stop']();

        expect($requestCount)
            ->toBe(1)
            ->and(hash_file('sha256', $storageDir.'/inter.ttf'))
            ->toBe(hash_file('sha256', $fixtureFont))
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty()
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        $server['stop']();
        if (is_file($storageDir.'/inter.ttf')) {
            unlink($storageDir.'/inter.ttf');
        }
        if (is_file($storageDir.'/inter.ttf.lock')) {
            unlink($storageDir.'/inter.ttf.lock');
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});

it('allows a waiting process to download the font if the first process fails', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $fontBytes = (string) file_get_contents($fixtureFont);
    $fontLength = strlen($fontBytes);

    $error = "HTTP/1.1 500 Internal Server Error\r\n"."Content-Length: 5\r\n"."Connection: close\r\n\r\n".'Error';
    $ok = "HTTP/1.1 200 OK\r\n"."Content-Length: {$fontLength}\r\n"."Connection: close\r\n\r\n".$fontBytes;

    $server = start_counting_http_server([
        ['response' => $error, 'delayMs' => 150],
        ['response' => $ok],
    ]);
    $storageDir = sys_get_temp_dir().'/preview-storage-retry-'.bin2hex(random_bytes(4));
    $workers = [];

    try {
        for ($i = 0; $i < 2; $i++) {
            $workers[] = spawnFontResolverWorker($storageDir, $server['url']);
        }

        $succeeded = 0;
        $failed = 0;

        foreach ($workers as $worker) {
            $stdout = trim((string) stream_get_contents($worker['pipes'][1]));
            $stderr = trim((string) stream_get_contents($worker['pipes'][2]));
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exitCode = proc_close($worker['process']);

            if ($exitCode === 0) {
                $succeeded++;
                expect($stdout)->toBe($storageDir.'/inter.ttf');

                continue;
            }

            $failed++;
            expect($stderr)->toContain(RenderFailure::class);
        }

        $requestCount = $server['stop']();

        expect($succeeded)
            ->toBe(1)
            ->and($failed)
            ->toBe(1)
            ->and($requestCount)
            ->toBe(2)
            ->and(hash_file('sha256', $storageDir.'/inter.ttf'))
            ->toBe(hash_file('sha256', $fixtureFont))
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty()
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        $server['stop']();
        if (is_file($storageDir.'/inter.ttf')) {
            unlink($storageDir.'/inter.ttf');
        }
        if (is_file($storageDir.'/inter.ttf.lock')) {
            unlink($storageDir.'/inter.ttf.lock');
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});

it('returns cached font without downloading if another process finishes while waiting for the lock', function () {
    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $storageDir = sys_get_temp_dir().'/preview-storage-double-check-'.bin2hex(random_bytes(4));
    mkdir($storageDir, 0o777, true);

    $lockPath = $storageDir.'/inter.ttf.lock';
    $lock = fopen($lockPath, 'c');
    if ($lock === false) {
        throw new RuntimeException('Failed to open test lock file');
    }
    flock($lock, LOCK_EX);

    // Point base URL at an unreachable port; the child must not attempt a download.
    $worker = spawnFontResolverWorker($storageDir, 'http://127.0.0.1:1', signalReady: true);

    try {
        expect(trim((string) fgets($worker['pipes'][1])))->toBe('READY');
        usleep(50_000);

        // Child is past the initial is_file() check and blocked waiting on the lock.
        expect(proc_get_status($worker['process'])['running'])->toBeTrue();

        copy($fixtureFont, $storageDir.'/inter.ttf');
        flock($lock, LOCK_UN);
        fclose($lock);
        $lock = null;

        $stdout = trim((string) stream_get_contents($worker['pipes'][1]));
        $stderr = trim((string) stream_get_contents($worker['pipes'][2]));
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $exitCode = proc_close($worker['process']);

        expect($exitCode)
            ->toBe(0, "Worker failed: {$stderr}")
            ->and($stdout)
            ->toBe($storageDir.'/inter.ttf')
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        if (is_file($storageDir.'/inter.ttf')) {
            unlink($storageDir.'/inter.ttf');
        }
        if (is_file($lockPath)) {
            unlink($lockPath);
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});

it('refreshes an existing cached font via download and cleans up the lock file', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-refresh-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-refresh-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0o777, true);
    mkdir($storageDir, 0o777, true);

    $fixtureFont = __DIR__.'/../../fonts/inter.ttf';
    $mockRemoteFont = $remoteDir.'/inter.ttf';
    copy($fixtureFont, $mockRemoteFont);
    file_put_contents($storageDir.'/inter.ttf', 'stale-font');

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    try {
        $downloaded = FontStorage::download(Font::Inter);

        expect($downloaded)
            ->toBe($storageDir.'/inter.ttf')
            ->and(hash_file('sha256', $downloaded))
            ->toBe(hash_file('sha256', $fixtureFont))
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        if (is_file($mockRemoteFont)) {
            unlink($mockRemoteFont);
        }
        if (is_dir($remoteDir)) {
            rmdir($remoteDir);
        }
        if (is_file($storageDir.'/inter.ttf')) {
            unlink($storageDir.'/inter.ttf');
        }
        if (is_file($storageDir.'/inter.ttf.lock')) {
            unlink($storageDir.'/inter.ttf.lock');
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});

it('downloads all fonts concurrently and leaves no temporary or lock files', function () {
    $sourceDir = __DIR__.'/../../fonts';
    $storageDir = sys_get_temp_dir().'/preview-storage-all-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($sourceDir);

    try {
        FontStorage::downloadAll();

        foreach (Font::cases() as $font) {
            $target = $storageDir.'/'.$font->value;
            expect(is_file($target))
                ->toBeTrue()
                ->and(hash_file('sha256', $target))
                ->toBe(hash_file('sha256', $sourceDir.'/'.$font->value));
        }

        expect(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty()
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        foreach (Font::cases() as $font) {
            if (is_file($storageDir.'/'.$font->value)) {
                unlink($storageDir.'/'.$font->value);
            }
            if (is_file($storageDir.'/'.$font->value.'.lock')) {
                unlink($storageDir.'/'.$font->value.'.lock');
            }
        }
        foreach (glob($storageDir.'/*.tmp.*') ?: [] as $tmp) {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});

it('throws RenderFailure and cleans up all temporary files when downloadAll fails', function () {
    $storageDir = sys_get_temp_dir().'/preview-storage-all-fail-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl('/nonexistent/fonts/source');

    try {
        expect(fn () => FontStorage::downloadAll())
            ->toThrow(RenderFailure::class, 'Failed to download font')
            ->and(glob($storageDir.'/*.tmp.*'))
            ->toBeEmpty()
            ->and(glob($storageDir.'/*.lock'))
            ->toBeEmpty();
    } finally {
        foreach (glob($storageDir.'/*') ?: [] as $leftover) {
            if (is_file($leftover)) {
                unlink($leftover);
            }
        }
        if (is_dir($storageDir)) {
            rmdir($storageDir);
        }
    }
});
