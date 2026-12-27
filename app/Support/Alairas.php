<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** Az aláírópad PNG képei. Nem nyilvános helyen, a storage/app alatt tároljuk őket. */
class Alairas
{
    /** Validációs szabály az aláírópad mezőjéhez */
    public static function szabaly(): array
    {
        return ['bail', 'nullable', 'string', 'max:3000000', function ($mezo, $ertek, $hiba) {
            if (self::kep($ertek) === null) {
                $hiba('Az aláírás képe érvénytelen.');
            }
        }];
    }

    /** A PNG data URL-ből a kép bájtjai, vagy null, ha nem valódi PNG */
    public static function kep(string $dataUrl): ?string
    {
        $elotag = 'data:image/png;base64,';
        if (! str_starts_with($dataUrl, $elotag)) {
            return null;
        }

        $kep = base64_decode(substr($dataUrl, strlen($elotag)), true);
        $info = $kep ? @getimagesizefromstring($kep) : false;

        return $info && $info[2] === IMAGETYPE_PNG ? $kep : null;
    }

    /** A tárolt aláírás beágyazható formában, vagy null, ha nincs */
    public static function dataUrl(?string $utvonal): ?string
    {
        return $utvonal && Storage::exists($utvonal)
            ? 'data:image/png;base64,'.base64_encode(Storage::get($utvonal))
            : null;
    }
}
