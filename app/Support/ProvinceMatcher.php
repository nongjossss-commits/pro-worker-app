<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Recognises a Thai province in what someone typed ("นนทบุรี", "จ.นนทบุรี",
 * "จังหวัด นนทบุรี", "Nonthaburi", "กทม", "นนท" …) and gives the words that
 * show an appointment place is in that province — for the combined
 * appointment calendar's search (2026-11-30). The place of an appointment is
 * free text, so it is searched for these words: the province's Thai and
 * English names, common short names, and its district names that can only
 * mean this province (a district name that is also a place name elsewhere —
 * e.g. "บางใหญ่" — or is part of one, is left out so it does not pull in
 * appointments from another province).
 *
 * Source: storage/app/public/data/thai-address-data.json (the same list the
 * address filters use).
 */
class ProvinceMatcher
{
    /** common names people write instead of the official one (Thai name => extra words) */
    private const ALIASES = [
        'กรุงเทพมหานคร' => ['กรุงเทพ', 'กทม', 'bangkok', 'bkk'],
        'พระนครศรีอยุธยา' => ['อยุธยา', 'ayutthaya'],
        'นครราชสีมา' => ['โคราช', 'korat'],
        'ฉะเชิงเทรา' => ['แปดริ้ว'],
        'นครศรีธรรมราช' => ['นครศรีฯ'],
    ];

    /** words written in front of a province name */
    private const PREFIXES = ['จังหวัด', 'จ.', 'จว.', 'province'];

    /**
     * @return array{name: string, name_en: string, terms: string[]}|null  null = not a province
     */
    public static function detect(string $typed): ?array
    {
        $q = self::normalise($typed);
        if (mb_strlen($q) < 2) {
            return null;
        }
        $index = self::index();

        // whole name / short name (Thai or English)
        foreach ($index as $p) {
            if (in_array($q, $p['names'], true)) {
                return self::result($p);
            }
        }
        // the start of exactly one province's name: "นนท" → นนทบุรี (not "สมุทร" — three of them)
        if (mb_strlen($q) >= 3) {
            $hits = array_values(array_filter($index, function ($p) use ($q) {
                foreach ($p['names'] as $n) {
                    if (mb_strlen($n) > mb_strlen($q) && str_starts_with($n, $q) && (preg_match('/\p{Thai}/u', $q) || mb_strlen($q) >= 5)) {
                        return true;
                    }
                }

                return false;
            }));
            if (count($hits) === 1) {
                return self::result($hits[0]);
            }
        }

        return null;
    }

    /** lower case, no spaces / dots / ฯ, without "จังหวัด" / "จ." in front */
    public static function normalise(string $s): string
    {
        $s = mb_strtolower(trim($s));
        foreach (self::PREFIXES as $p) {
            if (str_starts_with($s, $p)) {
                $s = mb_substr($s, mb_strlen($p));
                break;
            }
        }
        if (str_ends_with($s, ' province')) {
            $s = mb_substr($s, 0, -9);
        }

        return preg_replace('/[\s.ฯ]+/u', '', $s);
    }

    private static function result(array $p): array
    {
        return ['name' => $p['th'], 'name_en' => $p['en'], 'terms' => $p['terms']];
    }

    /** [['th', 'en', 'names' => [...normalised], 'terms' => [...words to look for in a place]], …] */
    private static function index(): array
    {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $file = storage_path('app/public/data/thai-address-data.json');
        if (! is_file($file)) {
            return $memo = [];
        }

        return $memo = Cache::remember('province-matcher:v1:' . filemtime($file), now()->addDays(30), function () use ($file) {
            $rows = json_decode((string) file_get_contents($file), true) ?: [];
            $prov = [];
            foreach ($rows as $r) {
                $th = trim((string) ($r['province_th'] ?? ''));
                if ($th === '') {
                    continue;
                }
                $prov[$th]['en'] = trim((string) ($r['province_en'] ?? ''));
                $prov[$th]['districts'][trim((string) ($r['district_th'] ?? ''))] = true;
                $prov[$th]['places'][trim((string) ($r['district_th'] ?? ''))] = true;
                $prov[$th]['places'][trim((string) ($r['subdistrict_th'] ?? ''))] = true;
            }
            // every place name, with the provinces it is in
            $where = [];
            foreach ($prov as $th => $p) {
                $where[$th][$th] = true;
                foreach (array_keys($p['places']) as $n) {
                    if ($n !== '') {
                        $where[$n][$th] = true;
                    }
                }
            }
            $allNames = array_keys($where);

            $index = [];
            foreach ($prov as $th => $p) {
                $en = $p['en'];
                $names = array_values(array_unique(array_filter(array_merge(
                    [self::normalise($th), self::normalise($en)],
                    array_map([self::class, 'normalise'], self::ALIASES[$th] ?? [])
                ))));
                $terms = array_values(array_unique(array_filter(array_merge([$th, $en], self::ALIASES[$th] ?? []))));
                foreach (array_keys($p['districts']) as $d) {
                    $d = preg_replace('/^(เขต|อำเภอ|อ\.)/u', '', $d);
                    if (mb_strlen($d) < 4 || str_starts_with($d, 'เมือง')) {
                        continue; // too short to be sure / "เมือง…" already carries the province name
                    }
                    $elsewhere = false;
                    foreach ($allNames as $n) {
                        // a place (also) in another province with this name, or containing it
                        if (str_contains($n, $d) && array_diff(array_keys($where[$n]), [$th])) {
                            $elsewhere = true;
                            break;
                        }
                    }
                    if (! $elsewhere) {
                        $terms[] = $d;
                    }
                }
                $index[] = ['th' => $th, 'en' => $en, 'names' => $names, 'terms' => array_values(array_unique($terms))];
            }

            return $index;
        });
    }
}
