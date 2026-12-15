<?php

namespace Iam;

/** Cifra nombre y correo. El token y el correo de búsqueda solo se guardan como digest. */
final class Vault
{
    private function __construct(private readonly string $key) {}

    public static function fromMaterial(string $material): self
    {
        $material = trim($material);
        if (str_starts_with($material, 'base64:')) {
            $decoded = base64_decode(substr($material, 7), true);
            if ($decoded === false || strlen($decoded) !== 32) {
                throw new \InvalidArgumentException('IAM_APP_KEY debe ser base64 de 32 bytes.');
            }

            return new self($decoded);
        }

        throw new \InvalidArgumentException('IAM_APP_KEY debe empezar por base64:.');
    }

    public function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new \RuntimeException('No se pudo cifrar el dato.');
        }

        return 'v1:'.base64_encode($iv.$tag.$cipher);
    }

    public function decrypt(string $payload): string
    {
        if (! str_starts_with($payload, 'v1:')) {
            throw new \RuntimeException('Dato cifrado ilegible.');
        }
        $raw = base64_decode(substr($payload, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            throw new \RuntimeException('Dato cifrado ilegible.');
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new \RuntimeException('Dato cifrado ilegible.');
        }

        return $plain;
    }

    public function emailHash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), $this->key);
    }

    public function hashPassword(string $password, int $cost): string
    {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => $cost]);
        if ($hash === false) {
            throw new \RuntimeException('No se pudo proteger la contraseña.');
        }

        return $hash;
    }

    public function verifyPassword(string $password, string $hash): bool
    {
        return $hash !== '' && password_verify($password, $hash);
    }
}
