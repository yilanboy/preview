<?php

declare(strict_types=1);

namespace Yilanboy\Preview\Text;

use CurlMultiHandle;
use Throwable;
use Yilanboy\Preview\Text\Enums\Font;

/**
 * @internal
 */
final readonly class FontDownloader
{
    public static function download(Font $font, string $baseUrl, string $targetPath): string
    {
        self::transfer(
            [$targetPath => $font],
            $baseUrl,
            static function (FontTransfer $transfer, ?string $error): void {
                $transfer->commit($error);
            },
        );

        return $targetPath;
    }

    /**
     * @param  list<Font>  $fonts
     */
    public static function downloadMany(array $fonts, string $baseUrl, string $dir): void
    {
        $targets = array_combine(
            array_map(static fn (Font $font): string => $dir.'/'.$font->value, $fonts),
            $fonts,
        );

        self::transfer(
            $targets,
            $baseUrl,
            static function (FontTransfer $transfer, ?string $error): void {
                FileLock::run($transfer->targetPath.'.lock', static function () use ($transfer, $error): void {
                    $transfer->commit($error);
                });
            },
        );
    }

    /**
     * @param  array<string, Font>  $targets
     * @param  callable(FontTransfer, ?string): void  $commit
     */
    private static function transfer(array $targets, string $baseUrl, callable $commit): void
    {
        $multi = curl_multi_init();
        $transfers = [];

        try {
            foreach ($targets as $targetPath => $font) {
                $transfer = new FontTransfer($font, $baseUrl.'/'.$font->value, $targetPath);
                curl_multi_add_handle($multi, $transfer->handle);
                $transfers[] = $transfer;
            }

            $errors = self::executeMulti($multi, $transfers);

            foreach ($transfers as $transfer) {
                $transfer->closeStream();
                $commit($transfer, $errors[spl_object_id($transfer->handle)] ?? null);
            }
        } catch (Throwable $e) {
            foreach ($transfers as $transfer) {
                curl_multi_remove_handle($multi, $transfer->handle);
                $transfer->discard();
            }

            throw $e;
        }
    }

    /**
     * @param  list<FontTransfer>  $transfers
     * @return array<int, string>
     */
    private static function executeMulti(CurlMultiHandle $multi, array $transfers): array
    {
        $errors = [];
        $active = null;

        do {
            $status = curl_multi_exec($multi, $active);

            while (is_array($info = curl_multi_info_read($multi))) {
                $transfer = array_find($transfers, static fn (FontTransfer $t): bool => $t->handle === $info['handle']);

                if ($transfer !== null) {
                    curl_multi_remove_handle($multi, $transfer->handle);

                    if ($info['result'] !== CURLE_OK) {
                        $message = curl_error($transfer->handle);
                        $errors[spl_object_id($transfer->handle)] = $message !== ''
                            ? $message
                            : curl_strerror($info['result']) ?? 'Unknown cURL error';
                    }
                }
            }

            if ($active > 0) {
                curl_multi_select($multi);
            }
        } while ($active > 0 && $status === CURLM_OK);

        return $errors;
    }
}
