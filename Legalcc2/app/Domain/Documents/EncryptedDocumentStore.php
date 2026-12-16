<?php

namespace App\Domain\Documents;

use App\Models\DocumentVersion;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Guarda el archivo cifrado en el disco configurado (local o S3) y lo entrega en trozos. */
final class EncryptedDocumentStore
{
    public function diskName(): string
    {
        $disk = (string) config('legalcloud.documents.disk', 'private');

        return $disk !== '' ? $disk : 'private';
    }

    public function store(string $path, string $plaintext): string
    {
        $disk = $this->diskName();
        $written = Storage::disk($disk)->put($path, Crypt::encryptString($plaintext));
        if ($written !== true) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }

        return $disk;
    }

    public function delete(?string $disk, ?string $path): void
    {
        if ($disk === null || $disk === '' || $path === null || $path === '') {
            return;
        }

        Storage::disk($disk)->delete($path);
    }

    public function plaintext(DocumentVersion $version): string
    {
        $disk = $version->disk !== null && $version->disk !== '' ? $version->disk : $this->diskName();
        $stored = $this->pull($disk, $version->path);

        return (int) $version->file_encryption_version >= 1
            ? Crypt::decryptString($stored)
            : $stored;
    }

    public function download(DocumentVersion $version): StreamedResponse
    {
        $plaintext = $this->plaintext($version);
        $filename = basename((string) $version->file_name);
        if ($filename === '' || $filename === '.' || $filename === '..') {
            $filename = 'documento';
        }

        return response()->stream(function () use ($plaintext): void {
            $length = strlen($plaintext);
            for ($offset = 0; $offset < $length; $offset += 8192) {
                echo substr($plaintext, $offset, 8192);
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, 200, [
            'Content-Type' => $version->mime_type ?: 'application/octet-stream',
            'Content-Length' => (string) strlen($plaintext),
            'Content-Disposition' => "attachment; filename*=UTF-8''".rawurlencode($filename),
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function pull(string $disk, string $path): string
    {
        $stream = Storage::disk($disk)->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException('No se pudo abrir el archivo almacenado.');
        }

        try {
            $contents = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        if (! is_string($contents)) {
            throw new RuntimeException('No se pudo leer el archivo almacenado.');
        }

        return $contents;
    }
}
