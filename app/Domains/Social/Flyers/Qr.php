<?php

namespace App\Domains\Social\Flyers;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Encodes a URL as a QR code and hands back the bare grid of modules; the
 * templates draw the squares themselves, so the code stays sharp at any size.
 */
final class Qr
{
    /** @var array<string, list<list<bool>>> */
    private static array $cache = [];

    /**
     * @return list<list<bool>> rows of modules, true for a dark one; no quiet zone
     */
    public static function matrix(string $data): array
    {
        if (! isset(self::$cache[$data])) {
            // Only the last few are kept: a long run makes one per job.
            self::$cache = array_slice(self::$cache, -4, null, true);
            self::$cache[$data] = self::encode($data);
        }

        return self::$cache[$data];
    }

    /** @return list<list<bool>> */
    private static function encode(string $data): array
    {
        $options = new QROptions([
            'eccLevel' => 'M',
            'addQuietzone' => false,
        ]);

        $matrix = (new QRCode($options))->addByteSegment($data)->getQRMatrix()->getBooleanMatrix();

        return array_values(array_map(fn (array $row): array => array_values($row), $matrix));
    }
}
