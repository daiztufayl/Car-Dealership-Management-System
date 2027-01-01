<?php
declare(strict_types=1);

/**
 * AES-256-GCM. $context (for example "Customers.phone") is authenticated with the
 * data, so ciphertext that is edited or moved to another column fails to decrypt.
 */
function encrypt_field(?string $plain, string $context): ?string
{
    if ($plain === null || $plain === '') {
        return null;
    }
    $key   = base64_decode(config()['data_key'], true);
    $nonce = random_bytes(12);
    $data  = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);
    return base64_encode($nonce . $tag . $data);
}

function decrypt_field(?string $stored, string $context): string
{
    if ($stored === null) {
        return '';
    }
    $raw   = base64_decode($stored, true);
    $key   = base64_decode(config()['data_key'], true);
    $plain = $raw === false ? false : openssl_decrypt(
        substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
        substr($raw, 0, 12), substr($raw, 12, 16), $context
    );
    if ($plain === false) {
        throw new RuntimeException("Integrity check failed for $context");
    }
    return $plain;
}

/** Keyed hash used to find a customer by exact phone or email without decrypting the table. */
function search_index(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $normal = str_contains($value, '@') ? mb_strtolower(trim($value)) : preg_replace('/\D/', '', $value);
    return hash_hmac('sha256', $normal, base64_decode(config()['index_key'], true));
}

function mask_phone(string $phone): string
{
    return strlen($phone) <= 4 ? $phone : str_repeat('•', strlen($phone) - 4) . substr($phone, -4);
}
