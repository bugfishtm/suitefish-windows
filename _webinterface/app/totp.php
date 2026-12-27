<?php
/** Time-based one-time passwords (RFC 6238: SHA-1, 6 digits, 30 seconds). */
declare(strict_types=1);

const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function totp_new_secret(): string
{
    $secret = '';
    foreach (str_split(random_bytes(32)) as $byte) {
        $secret .= B32[ord($byte) & 31];
    }
    return $secret;
}

function totp_code(string $secret, int $step): string
{
    $bits = '';
    foreach (str_split($secret) as $c) {
        $bits .= str_pad(decbin((int) strpos(B32, $c)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $key .= chr(bindec($byte));
        }
    }
    $hash = hash_hmac('sha1', pack('J', $step), $key, true);
    $value = unpack('N', substr($hash, ord($hash[19]) & 15, 4))[1] & 0x7fffffff;
    return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Returns the time step a code belongs to, or 0. One step of clock drift is fine. */
function totp_match(string $secret, string $code): int
{
    $now = intdiv(time(), 30);
    foreach ([0, -1, 1] as $drift) {
        if (hash_equals(totp_code($secret, $now + $drift), $code)) {
            return $now + $drift;
        }
    }
    return 0;
}

function totp_uri(string $secret, string $username): string
{
    $issuer = cut(setting('site_name'), 24);
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . cut($username, 24)) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
}

// Secrets are stored encrypted; the key is a file next to, not inside, the database.
function app_key(): string
{
    $file = SF_DATA . '/secret.key';
    if (!is_file($file)) {
        $tmp = SF_DATA . '/secret.' . bin2hex(random_bytes(6));
        file_put_contents($tmp, random_bytes(32));
        chmod($tmp, 0600);
        // link() fails if another request was faster, so a key is never replaced.
        if (!@link($tmp, $file) && !is_file($file)) {
            rename($tmp, $file);
        }
        @unlink($tmp);
    }
    $key = (string) file_get_contents($file);
    if (strlen($key) !== 32) {
        throw new RuntimeException('data/secret.key is damaged');
    }
    return $key;
}

function encrypt(string $plain): string
{
    $iv = random_bytes(12);
    $data = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $data);
}

function decrypt(string $stored): string
{
    $raw = (string) base64_decode($stored);
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) {
        throw new RuntimeException('A stored secret cannot be decrypted. Was data/secret.key replaced?');
    }
    return $plain;
}
