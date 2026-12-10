<?php
declare(strict_types=1);

/**
 * Stundenplan der Schule (Etappe 2, 9. 12. 2026).
 * Der Admin liest den EduPage-„Gesamtstundenplan der Lehrkräfte“ im Browser ein; am Server liegt nur das Ergebnis
 * als Einstellung "stundenplan" (JSON): plaene [{id, ab, bis, e: ["tag|std|klasse|fach|kürzel"], zeit, von}],
 * lk {kürzel: konto-id|""}, fach {code: fachname|""}, ign {kurs-id: signatur}.
 * zeiten {"0".."10": ["HH:MM","HH:MM"]} (nur abweichende Stundenzeiten, 10. 12. 2026).
 * Lesen: alle Lehrkräfte (Schulteam). Kinder bekommen als "spk" nur die Einheiten ihrer Klasse (ohne 0. Stunde),
 * bei Essen, Lernstunde und UÜ ohne Lehrkraft, dazu Stundenzeiten und die Namen ihrer Lehrkräfte. Schreiben: nur Admins.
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
    if ($b['rolle'] === 's') return stundenplan_kind($b);
    if ($b['rolle'] !== 'l') return [];
    $d = stundenplan_lesen();
    return ($d ? ['stundenplan' => $d] : []) + (function_exists('cokv_laden') ? cokv_laden($b) : []);
}

/** Kinder: nur die eigene Klasse (Christian 10. 12. 2026) */
function stundenplan_kind(array $b): array
{
    $d = stundenplan_lesen();
    if (!$d) return [];
    $kl = q_wert('SELECT k.name FROM benutzer b JOIN klassen k ON k.id = b.klasse_id WHERE b.id = ?', [$b['id']]);
    if ($kl === null || $kl === '') return [];
    $kl = (string)$kl;
    $allg = ['Ess', 'LS', 'UÜ'];
    $kzs = [];
    $plaene = [];
    foreach (is_array($d['plaene'] ?? null) ? $d['plaene'] : [] as $p) {
        $e = [];
        $uue = [];
        $belegt = [];
        foreach (is_array($p['e'] ?? null) ? $p['e'] : [] as $x) {
            $t = explode('|', (string)$x);
            if (count($t) !== 5 || (int)$t[1] < 1) continue;
            preg_match_all('/[1-4][A-E]|FMS/', $t[2], $m);
            if ($t[3] === 'UÜ') $uue[$t[0] . '|' . $t[1]] = true;
            if (!in_array($kl, $m[0], true)) continue;
            $belegt[$t[0] . '|' . $t[1]] = true;
            if (in_array($t[3], $allg, true)) $t[4] = '';
            else $kzs[$t[4]] = true;
            $e[] = implode('|', $t);
        }
        // UÜ für alle Kinder allgemein, wo die Klasse sonst nichts hat (wer hingeht, kommt später mit der Freizeitleitung)
        foreach (array_keys($uue) as $s) if (!isset($belegt[$s])) $e[] = $s . '|' . $kl . '|UÜ|';
        $plaene[] = ['id' => $p['id'] ?? '', 'ab' => $p['ab'] ?? '', 'bis' => $p['bis'] ?? '', 'e' => array_values(array_unique($e))];
    }
    $lkn = [];
    $lk = is_array($d['lk'] ?? null) ? $d['lk'] : [];
    foreach (array_keys($kzs) as $kz) {
        $u = $lk[$kz] ?? '';
        $r = $u !== '' ? q_alle('SELECT vorname, nachname FROM benutzer WHERE id = ?', [$u]) : [];
        if ($r) $lkn[$kz] = $r[0]['vorname'] . ' ' . $r[0]['nachname'];
    }
    $fach = [];
    foreach (is_array($d['fach'] ?? null) ? $d['fach'] : [] as $c => $n) if (is_string($n) && $n !== '') $fach[$c] = $n;
    return ['spk' => ['plaene' => $plaene, 'fach' => (object)$fach, 'lkn' => (object)$lkn, 'zeiten' => (object)($d['zeiten'] ?? [])]];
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

    $zeiten = [];
    foreach (is_array($d['zeiten'] ?? null) ? $d['zeiten'] : [] as $h => $z) {
        if (!preg_match('/^(10|[0-9])$/', (string)$h) || !is_array($z) || count($z) !== 2) continue;
        [$a, $e] = array_values($z);
        if (is_string($a) && is_string($e) && preg_match('/^\d{2}:\d{2}$/', $a) && preg_match('/^\d{2}:\d{2}$/', $e) && $a < $e) $zeiten[(string)$h] = [$a, $e];
    }
    $neu = ['plaene' => $plaene, 'lk' => (object)$lk, 'fach' => (object)$fach, 'ign' => (object)$ign, 'zeiten' => (object)$zeiten];
    $json = j_enc($neu);
    if (strlen($json) > STUNDENPLAN_MAX_BYTES) fehler(400, 'Der Stundenplan ist zu groß. Bitte einen älteren Stundenplan entfernen.');
    q("DELETE FROM einstellungen WHERE schluessel = 'stundenplan'");
    einfuegen('einstellungen', ['schluessel' => 'stundenplan', 'wert' => $json]);
    $n = array_map(fn($p) => $p['ab'] . ':' . count($p['e']), $plaene);
    protokoll('stundenplan', null, 'Pläne ' . implode(', ', $n) . ', Kürzel ' . count($lk), $b['id']);
}
