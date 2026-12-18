<?php

namespace App\Support;

use RuntimeException;

/**
 * Encrypted backup file format (NFR-10).
 *
 *   "ABSS1" | 12-byte nonce | 16-byte GCM tag | AES-256-GCM( gzip( manifestJson "\n" sql ) )
 *
 * GCM authenticates the content, so a corrupted or tampered file fails to decrypt
 * instead of restoring garbage. The manifest records per-table row counts used to
 * verify a restore.
 *
 * shortcut: the whole dump is held in memory; fine for this project's size
 * (a few MB), switch to streaming encryption if the database grows past ~100 MB.
 */
final class BackupArchive
{
    private const MAGIC = 'ABSS1';

    public static function seal(array $manifest, string $sql, string $base64Key): string
    {
        $key = self::key($base64Key);
        $nonce = random_bytes(12);
        $plain = gzencode(json_encode($manifest)."\n".$sql, 6);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return self::MAGIC.$nonce.$tag.$cipher;
    }

    /** @return array{0: array, 1: string} [manifest, sql] */
    public static function open(string $archive, string $base64Key): array
    {
        if (! str_starts_with($archive, self::MAGIC)) {
            throw new RuntimeException('Not an ABSS backup file.');
        }

        $offset = strlen(self::MAGIC);
        $nonce = substr($archive, $offset, 12);
        $tag = substr($archive, $offset + 12, 16);
        $plain = openssl_decrypt(substr($archive, $offset + 28), 'aes-256-gcm', self::key($base64Key), OPENSSL_RAW_DATA, $nonce, $tag);

        if ($plain === false) {
            throw new RuntimeException('Decryption failed: wrong BACKUP_KEY or damaged file.');
        }

        [$manifest, $sql] = explode("\n", gzdecode($plain), 2);

        return [json_decode($manifest, true), $sql];
    }

    private static function key(?string $base64Key): string
    {
        $key = base64_decode((string) $base64Key, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('BACKUP_KEY must be base64 of exactly 32 bytes.');
        }

        return $key;
    }
}
