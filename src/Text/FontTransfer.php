<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use CurlHandle;
use Yilanboy\Preview\Exceptions\RenderFailure;
use Yilanboy\Preview\Text\Enums\Font;

/**
 * Owns a single font download's temp file, open stream, cURL handle, validation,
 * and atomic commit or cleanup.
 *
 * @internal
 */
final class FontTransfer
{
    public readonly string $tempPath;

    public readonly CurlHandle $handle;

    /** @var resource|null */
    private mixed $stream;

    public function __construct(
        public readonly Font $font,
        public readonly string $url,
        public readonly string $targetPath,
    ) {
        $this->tempPath = $targetPath.'.tmp.'.bin2hex(random_bytes(4)).'.ttf';
        $stream = self::quiet(fn () => fopen($this->tempPath, 'wb'));

        if ($stream === false) {
            throw new RenderFailure("Failed to open temporary file for writing: {$this->tempPath}");
        }

        $this->stream = $stream;
        $curlUrl = preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) === 1 ? $url : 'file://'.$url;
        $ch = curl_init($curlUrl);

        if ($ch === false) {
            $this->discard();

            throw new RenderFailure('Failed to initialize cURL');
        }

        curl_setopt_array($ch, [
            CURLOPT_FILE => $this->stream,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https',
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'yilanboy-preview',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $this->handle = $ch;
    }

    public function closeStream(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
    }

    public function commit(?string $transferError): void
    {
        if ($transferError !== null) {
            throw new RenderFailure("Failed to download font [{$this->font->value}] from {$this->url}: {$transferError}");
        }

        if (hash_file('sha256', $this->tempPath) !== $this->font->sha256()) {
            throw new RenderFailure("Downloaded file for [{$this->font->value}] from {$this->url} does not match the expected checksum");
        }

        if (! self::quiet(fn (): bool => rename($this->tempPath, $this->targetPath))) {
            throw new RenderFailure("Failed to save font to: {$this->targetPath}");
        }
    }

    public function discard(): void
    {
        $this->closeStream();
        self::quiet(fn (): bool => is_file($this->tempPath) && unlink($this->tempPath));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private static function quiet(callable $callback): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}
