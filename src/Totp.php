<?php
declare(strict_types=1);

class Totp
{
    private const CHARS  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const WINDOW = 1; // ±30 s Uhrzeittoleranz

    public static function generateSecret(int $len = 20): string
    {
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= self::CHARS[random_int(0, 31)];
        }
        return $out;
    }

    private static function b32decode(string $s): string
    {
        $s    = strtoupper(str_replace([' ', '-'], '', $s));
        $buf  = 0;
        $bits = 0;
        $out  = '';
        foreach (str_split($s) as $c) {
            $p = strpos(self::CHARS, $c);
            if ($p === false) continue;
            $buf   = ($buf << 5) | $p;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $out .= chr(($buf >> $bits) & 0xFF);
            }
        }
        return $out;
    }

    private static function hotp(string $secret, int $counter): string
    {
        $key  = self::b32decode($secret);
        $msg  = pack('NN', 0, $counter);           // 8-byte big-endian counter
        $hmac = hash_hmac('sha1', $msg, $key, true);
        $off  = ord($hmac[19]) & 0x0F;
        $val  = (
            ((ord($hmac[$off])   & 0x7F) << 24) |
            ((ord($hmac[$off+1]) & 0xFF) << 16) |
            ((ord($hmac[$off+2]) & 0xFF) <<  8) |
             (ord($hmac[$off+3]) & 0xFF)
        ) % (10 ** self::DIGITS);
        return str_pad((string)$val, self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function verify(string $secret, string $userCode): bool
    {
        $userCode = preg_replace('/\D/', '', $userCode);
        if (strlen($userCode) !== self::DIGITS) return false;
        $t = (int)floor(time() / self::PERIOD);
        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            if (hash_equals(self::hotp($secret, $t + $i), $userCode)) {
                return true;
            }
        }
        return false;
    }

    public static function uri(string $secret, string $username, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $username)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS
            . '&period=' . self::PERIOD;
    }
}
