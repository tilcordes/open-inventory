<?php

declare(strict_types=1);

namespace OpenInventory\Support;

final class IpUtils
{
    /** @param list<string> $ranges IP addresses, CIDR ranges or "*" */
    public static function matches(string $ip, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if ($range === '*' || self::inRange($ip, $range)) {
                return true;
            }
        }

        return false;
    }

    public static function inRange(string $ip, string $range): bool
    {
        $ipBin = @inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        if (!str_contains($range, '/')) {
            $rangeBin = @inet_pton($range);

            return $rangeBin !== false && $rangeBin === $ipBin;
        }

        [$subnet, $bits] = explode('/', $range, 2);
        $subnetBin = @inet_pton($subnet);
        if ($subnetBin === false || strlen($subnetBin) !== strlen($ipBin) || !ctype_digit($bits)) {
            return false;
        }
        $bits = (int) $bits;
        $maxBits = strlen($ipBin) * 8;
        if ($bits > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($bits, 8);
        if (substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }
        $remaining = $bits % 8;
        if ($remaining === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remaining)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }
}
