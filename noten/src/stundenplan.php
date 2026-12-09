<?php
declare(strict_types=1);

/**
 * Stundenplan der Schule (Etappe 2, 9. 12. 2026).
 * Der Admin liest den EduPage-„Gesamtstundenplan der Lehrkräfte“ im Browser ein; am Server liegt nur das Ergebnis
 * als Einstellung "stundenplan" (JSON): plaene [{id, ab, bis, e: ["tag|std|klasse|fach|kürzel"], zeit, von}],
 * lk {kürzel: konto-id|""}, fach {code: fachname|""}, ign {kurs-id: signatur}.
 * Lesen: alle Lehrkräfte (Schulteam), nie Kinder. Schreiben: nur Admins.
 */

const STUNDENPLAN_MAX_PLAENE = 3;
const STUNDENPLAN_MAX_BYTES = 60000;

function stundenplan_lesen(): ?array
{
    $roh = q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'stundenplan'");
    $d = $roh !== null ? json_decode((string)$roh, true) : null;
    return is_array($d) ? $d : null;
}

/** GET /api/sync: nur für Lehrkräfte */
function stundenplan_laden(array $b): array
{
    if ($b['rolle'] !== 'l') return [];
    $d = stundenplan_lesen();
    return ($d ? ['stundenplan' => $d] : []) + (function_exists('cokv_laden') ? cokv_laden($b) : []);
}

function stundenplan_text($v, int $max): string
{
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function stundenplan_datum($v): string
{
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
}

/** POST /api/sync x:stundenplan (nur Admin) */
function stundenplan_setzen($wert, array $b): void
{
    if (!ist_admin($b)) fehler(403, 'Nur der Admin liest den Stundenplan ein.');
    $d = json_decode(json_encode($wert), true);
    if (!is_array($d)) fehler(400, 'Ungültiger Stundenplan.');

    $plaene = [];
    foreach (is_array($d['plaene'] ?? null) ? $d['plaene'] : [] as $p) {
        if (!is_array($p)) continue;
        $ab = stundenplan_datum($p['ab'] ?? null);
        if ($ab === '') continue;
        $e = [];
        foreach (is_array($p['e'] ?? null) ? $p['e'] : [] as $x) {
            if (is_string($x) && preg_match('/^[0-4]\|[0-9]\|[^|]{0,40}\|[^|]{0,30}\|[^|]{1,10}$/u', $x)) $e[] = $x;
        }
        $plaene[] = [
            'id'   => preg_match('/^[0-9a-z_-]{1,30}$/i', (string)($p['id'] ?? '')) ? (string)$p['id'] : 'sp' . $ab,
            'ab'   => $ab,
            'bis'  => stundenplan_datum($p['bis'] ?? null),
            'e'    => array_slice(array_values(array_unique($e)), 0, 3000),
            'zeit' => is_numeric($p['zeit'] ?? null) ? (int)$p['zeit'] : 0,
            'von'  => stundenplan_text($p['von'] ?? '', 20),
        ];
    }
    usort($plaene, fn($x, $y) => strcmp($x['ab'], $y['ab']));
    $plaene = array_slice($plaene, -STUNDENPLAN_MAX_PLAENE);

    $lk = [];
    foreach (is_array($d['lk'] ?? null) ? $d['lk'] : [] as $kz => $u) {
        $kz = stundenplan_text((string)$kz, 10);
        if ($kz === '' || str_contains($kz, '|')) continue;
        $lk[$kz] = is_string($u) && preg_match('/^u[0-9a-z]{5,14}$/', $u) ? $u : '';
    }
    $fach = [];
    foreach (is_array($d['fach'] ?? null) ? $d['fach'] : [] as $c => $n) {
        $c = stundenplan_text((string)$c, 30);
        if ($c !== '' && !str_contains($c, '|')) $fach[$c] = stundenplan_text($n, 60);
    }
    $ign = [];
    foreach (is_array($d['ign'] ?? null) ? $d['ign'] : [] as $k => $s) {
        if (preg_match('/^[0-9a-z_-]{1,30}$/i', (string)$k)) $ign[(string)$k] = stundenplan_text(is_scalar($s) ? (string)$s : '', 400);
    }

    $neu = ['plaene' => $plaene, 'lk' => (object)$lk, 'fach' => (object)$fach, 'ign' => (object)$ign];
    $json = j_enc($neu);
    if (strlen($json) > STUNDENPLAN_MAX_BYTES) fehler(400, 'Der Stundenplan ist zu groß. Bitte einen älteren Stundenplan entfernen.');
    q("DELETE FROM einstellungen WHERE schluessel = 'stundenplan'");
    einfuegen('einstellungen', ['schluessel' => 'stundenplan', 'wert' => $json]);
    $n = array_map(fn($p) => $p['ab'] . ':' . count($p['e']), $plaene);
    protokoll('stundenplan', null, 'Pläne ' . implode(', ', $n) . ', Kürzel ' . count($lk), $b['id']);
}
