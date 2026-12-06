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
function startMockHttpServer(array $responses): array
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
    expect(FontStorage::getBaseUrl())->toBe('https://cdn.jsdelivr.net/gh/yilanboy/preview@main/fonts');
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

    $fixtureFont = __DIR__.'/../Fixtures/fonts/inter-regular.ttf';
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
        ->toThrow(RenderFailure::class, 'is not a valid font')
        ->and(file_exists($storageDir.'/inter.ttf'))
        ->toBeFalse()
        ->and(glob($storageDir.'/*.tmp.*'))
        ->toBeEmpty();

    unlink($mockRemoteFont);
    rmdir($remoteDir);
    rmdir($storageDir);
});

it('throws RenderFailure and cleans up temporary file when downloaded font is truncated', function () {
    $remoteDir = sys_get_temp_dir().'/preview-remote-trunc-'.bin2hex(random_bytes(4));
    $storageDir = sys_get_temp_dir().'/preview-storage-trunc-'.bin2hex(random_bytes(4));
    mkdir($remoteDir, 0777, true);

    $mockRemoteFont = $remoteDir.'/inter.ttf';
    $partial = file_get_contents(__DIR__.'/../Fixtures/fonts/inter-regular.ttf', length: 512);
    file_put_contents($mockRemoteFont, $partial !== false ? $partial : '');

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($remoteDir);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'is not a valid font')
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
    $fixtureFont = __DIR__.'/../Fixtures/fonts/inter-regular.ttf';
    $fullBytes = file_get_contents($fixtureFont);
    expect($fullBytes)->toBeString();

    $truncated = substr((string) $fullBytes, 0, 2048);
    $expectedLength = strlen((string) $fullBytes);

    $response = "HTTP/1.1 200 OK\r\n"."Content-Length: {$expectedLength}\r\n"."Connection: close\r\n\r\n".$truncated;

    $server = startMockHttpServer([$response]);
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

    // No Content-Length header — relies on FontValidator rejecting zero-height glyf.
    $response = "HTTP/1.1 200 OK\r\n"."Connection: close\r\n\r\n".$truncated;

    $server = startMockHttpServer([$response]);
    $storageDir = sys_get_temp_dir().'/preview-storage-http-close-trunc-'.bin2hex(random_bytes(4));

    FontStorage::setStoragePath($storageDir);
    FontStorage::setBaseUrl($server['url']);

    try {
        expect(fn () => FontStorage::resolve(Font::Inter))
            ->toThrow(RenderFailure::class, 'is not a valid font')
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

    $server = startMockHttpServer([$response]);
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
    $fixtureFont = __DIR__.'/../Fixtures/fonts/inter-regular.ttf';
    $fontBytes = (string) file_get_contents($fixtureFont);
    $fontLength = strlen($fontBytes);

    $redirect =
        "HTTP/1.1 302 Found\r\n"."Location: /cdn/inter.ttf\r\n"."Content-Length: 0\r\n"."Connection: close\r\n\r\n";

    $ok = "HTTP/1.1 200 OK\r\n"."Content-Length: {$fontLength}\r\n"."Connection: close\r\n\r\n".$fontBytes;

    $server = startMockHttpServer([$redirect, $ok]);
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
