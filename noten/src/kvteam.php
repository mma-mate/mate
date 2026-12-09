<?php
declare(strict_types=1);

/**
 * Klassenvorstand und Co-Klassenvorstand (KV-Team) lesen die Klassenübersicht (G4, Christian 9. 12. 2026).
 * KV-Team: Schularbeiten/Tests aller Fächer und Klassentermine; Jahrgangs-IT: nur Passwörter.
 *
 * KV:     klassenadmins.ist_kv = 1 (wie bisher, setzt der Admin).
 * Co-KV:  eigene Markierung, nicht dasselbe wie Klassenadmin. Einstellung "cokv" (JSON) {Klassenname: Konto-ID}.
 * Beide sehen in „Unterricht & Noten“ für ihre Klasse je Kind und Fach den Stand (Prozent, Note), den die
 * Fachlehrkraft zuletzt in MATE berechnet hat (nk:<Kurs>.ue). Nur lesen, nur wenn „Unterricht & Noten“
 * für sie freigeschaltet ist. Einzelne Stunden, Punkte und Anmerkungen bekommen sie nicht.
 */

function cokv_lesen(): array
{
    $roh = q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'cokv'");
    $d = $roh !== null ? json_decode((string)$roh, true) : null;
    return is_array($d) ? $d : [];
}

/** GET /api/sync: Co-KV und Jahrgangs-IT für das Schulteam (nur Konto-IDs) */
function cokv_laden(array $b): array
{
    if ($b['rolle'] !== 'l') return [];
    return ['cokv' => (object)cokv_lesen(), 'jit' => (object)jit_lesen()];
}

/**
 * Jahrgangs-IT (Christian 9. 12. 2026): je Jahrgang ("1"–"4", "FMS") Lehrkräfte mit IT-Rechten
 * (Passwörter, Zugangskärtchen, Anmeldestand) für alle Klassen des Jahrgangs. Einstellung "jit" (JSON)
 * {Jahrgang: [Konto-IDs]}. Das Passwort-Recht selbst kommt über klassenadmins (ist_kv = 0), die die App
 * aus Co-KV und Jahrgangs-IT ableitet.
 */
function jit_lesen(): array
{
    $roh = q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'jit'");
    $d = $roh !== null ? json_decode((string)$roh, true) : null;
    return is_array($d) ? $d : [];
}

/** POST /api/sync x:jit (nur Admin) */
function jit_setzen($wert, array $b): void
{
    if (!ist_admin($b)) fehler(403, 'Nur der Admin legt die Jahrgangs-IT fest.');
    $d = json_decode(json_encode($wert), true);
    if (!is_array($d)) fehler(400, 'Ungültige Angabe.');
    $neu = [];
    foreach ($d as $jg => $ids) {
        $jg = (string)$jg;
        if (!in_array($jg, ['1', '2', '3', '4', 'FMS'], true) || !is_array($ids)) continue;
        $ok = [];
        foreach ($ids as $u) {
            if (!is_string($u) || !preg_match('/^u[0-9a-z]{5,14}$/', $u)) continue;
            if (q_wert("SELECT id FROM benutzer WHERE id = ? AND rolle = 'l'", [$u]) === null) continue;
            $ok[] = $u;
        }
        if ($ok) $neu[$jg] = array_values(array_unique($ok));
    }
    $alt = jit_lesen();
    q("DELETE FROM einstellungen WHERE schluessel = 'jit'");
    einfuegen('einstellungen', ['schluessel' => 'jit', 'wert' => j_enc((object)$neu)]);
    $teile = [];
    foreach (array_unique(array_merge(array_keys($alt), array_keys($neu))) as $jg) {
        if (($alt[$jg] ?? []) !== ($neu[$jg] ?? [])) $teile[] = $jg . ': ' . (implode(' ', $neu[$jg] ?? []) ?: '–');
    }
    if ($teile) protokoll('jit', null, 'Jahrgangs-IT ' . implode(', ', $teile), $b['id']);
}

/** Schularbeiten/Tests in fremden Kursen: nur KV-Team (KV, Co-KV) einer Klasse des Kurses */
function kvteam_des_kurses(string $kursId, array $b): bool
{
    $kl = kvteam_klassen($b);
    if (!$kl) return false;
    $ids = array_map('strval', q_spalte('SELECT klasse_id FROM kurs_klassen WHERE kurs_id = ?', [$kursId]));
    return (bool)array_intersect($ids, $kl);
}

/** Klassentermine: nur KV-Team einer der Klassen */
function kvteam_einer_klasse(array $namen, array $b): bool
{
    $kl = kvteam_klassen($b);
    if (!$kl) return false;
    foreach ($namen as $n) {
        $id = q_wert('SELECT id FROM klassen WHERE name = ?', [(string)$n]);
        if ($id !== null && in_array((string)$id, $kl, true)) return true;
    }
    return false;
}

/** POST /api/sync x:cokv (nur Admin) */
function cokv_setzen($wert, array $b): void
{
    if (!ist_admin($b)) fehler(403, 'Nur der Admin legt den Co-Klassenvorstand fest.');
    $d = json_decode(json_encode($wert), true);
    if (!is_array($d)) fehler(400, 'Ungültige Angabe.');
    $namen = q_spalte('SELECT name FROM klassen');
    $neu = [];
    foreach ($d as $kl => $u) {
        $kl = (string)$kl;
        if (!in_array($kl, $namen, true)) continue;
        if (!is_string($u) || !preg_match('/^u[0-9a-z]{5,14}$/', $u)) continue;
        if (q_wert("SELECT id FROM benutzer WHERE id = ? AND rolle = 'l'", [$u]) === null) continue;
        $neu[$kl] = $u;
    }
    $alt = cokv_lesen();
    q("DELETE FROM einstellungen WHERE schluessel = 'cokv'");
    einfuegen('einstellungen', ['schluessel' => 'cokv', 'wert' => j_enc((object)$neu)]);
    $teile = [];
    foreach (array_unique(array_merge(array_keys($alt), array_keys($neu))) as $kl) {
        if (($alt[$kl] ?? '') !== ($neu[$kl] ?? '')) $teile[] = $kl . ': ' . ($neu[$kl] ?? '–');
    }
    if ($teile) protokoll('cokv', null, 'Co-KV ' . implode(', ', $teile), $b['id']);
}

/** Klassen-IDs, in denen das Konto KV oder Co-KV ist */
function kvteam_klassen(array $b): array
{
    $ids = q_spalte('SELECT klasse_id FROM klassenadmins WHERE benutzer_id = ? AND ist_kv = 1', [$b['id']]);
    $co = array_keys(array_filter(cokv_lesen(), fn($u) => $u === $b['id']));
    foreach ($co as $name) {
        $id = q_wert('SELECT id FROM klassen WHERE name = ?', [(string)$name]);
        if ($id !== null) $ids[] = $id;
    }
    return array_values(array_unique(array_map('strval', $ids)));
}

/** GET /api/sync: Klassenübersicht für KV und Co-KV (nur mit Zugang zu „Unterricht & Noten“) */
function kvteam_laden(array $b): array
{
    if ($b['rolle'] !== 'l' || !noten_zugang($b)) return [];
    $kl = kvteam_klassen($b);
    if (!$kl) return [];
    noten_tabelle();
    $out = [];
    foreach ($kl as $klId) {
        $name = q_wert('SELECT name FROM klassen WHERE id = ?', [$klId]);
        if ($name === null) continue;
        $kinder = array_map(fn($r) => ['id' => $r['id'], 'vn' => $r['vorname'], 'nn' => $r['nachname']],
            q_alle("SELECT id, vorname, nachname FROM benutzer WHERE klasse_id = ? AND rolle = 's' AND aktiv = 1 ORDER BY nachname, vorname", [$klId]));
        $kurse = [];
        foreach (q_alle('SELECT k.id, k.art, k.fach, k.sj, k.extra FROM kurse k JOIN kurs_klassen kk ON kk.kurs_id = k.id WHERE kk.klasse_id = ? AND k.archiv = 0', [$klId]) as $k) {
            $ex = json_decode((string)$k['extra'], true);
            $lk = array_map(fn($r) => $r['vorname'] . ' ' . $r['nachname'],
                q_alle('SELECT b.vorname, b.nachname FROM kurs_lehrer kl JOIN benutzer b ON b.id = kl.benutzer_id WHERE kl.kurs_id = ? ORDER BY b.nachname', [$k['id']]));
            $nk = q_wert("SELECT extra FROM noten WHERE schluessel = ?", ['nk:' . $k['id']]);
            $ue = $nk !== null ? (json_decode((string)$nk, true)['ue'] ?? null) : null;
            $kl2 = q_spalte('SELECT c.name FROM kurs_klassen kk JOIN klassen c ON c.id = kk.klasse_id WHERE kk.kurs_id = ?', [$k['id']]);
            $kurse[] = ['id' => $k['id'], 'art' => $k['art'], 'fach' => $k['fach'], 'sj' => $k['sj'], 'klassen' => $kl2,
                'zusatz' => is_array($ex) && is_string($ex['zusatz'] ?? null) ? $ex['zusatz'] : '',
                'lk' => $lk, 'ue' => is_array($ue) ? $ue : null];
        }
        $out[] = ['kl' => $name, 'kinder' => $kinder, 'kurse' => $kurse];
    }
    return $out ? ['nklasse' => $out] : [];
}
