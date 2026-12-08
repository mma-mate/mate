<?php
declare(strict_types=1);

/**
 * Bereiche stufenweise freischalten (Christian, 8. 12. 2026).
 * Je Bereich (Aufgaben, Termine, Noten): für das ganze Schulteam, für ganze Rollen
 * (lk/dir/verw = Rollen im Schulteam je Konto, Feld "fn"; admin = Admins; kadmin = Klassenvorstände/Klassenadmins)
 * und/oder für einzelne Konten.
 * Einstellung "bereiche" (JSON). Ohne Eintrag gilt: Aufgaben und Termine für alle, Noten nur für Admins
 * (bei „noten“ zählt noch die alte Einstellung "noten_frei" = "alle").
 * Kinder sind davon nicht betroffen. Admins verwalten Kurse auch ohne den Bereich Aufgaben.
 */

const BEREICHE = ['aufgaben', 'termine', 'noten'];
const BEREICH_NAMEN = ['aufgaben' => 'Aufgaben', 'termine' => 'Termine', 'noten' => 'Noten'];
const BEREICH_ROLLEN = ['lk', 'dir', 'verw', 'admin', 'kadmin'];
const FUNKTIONEN = ['lk', 'dir', 'verw'];

/** Rollen im Schulteam eines Kontos (ohne Eintrag: Lehrkraft) */
function funktionen_von(array $b): array
{
    $x = json_decode((string)($b['extra'] ?? ''), true);
    $fn = is_array($x) ? ($x['fn'] ?? null) : null;
    return is_array($fn) ? array_values(array_intersect(FUNKTIONEN, $fn)) : ['lk'];
}

/** Admin setzt Rollen: nur bekannte Werte; für Kinder keine */
function funktionen_bereinigen($fn): ?array
{
    if ($fn === null) return null;
    return array_values(array_intersect(FUNKTIONEN, is_array($fn) ? $fn : []));
}

function bereiche_lesen(bool $neu = false): array
{
    static $cache = null;
    if ($cache !== null && !$neu) return $cache;
    $roh = q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'bereiche'");
    $d = $roh !== null ? json_decode((string)$roh, true) : null;
    if (!is_array($d)) $d = [];
    $out = [];
    foreach (BEREICHE as $n) {
        $x = $d[$n] ?? null;
        if (!is_array($x)) {
            $alle = $n !== 'noten' || q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'noten_frei'") === 'alle';
            $x = ['alle' => $alle, 'rollen' => $n === 'noten' ? ['admin'] : ['lk'], 'konten' => []];
        }
        $out[$n] = bereich_bereinigen($x);
    }
    return $cache = $out;
}

function bereich_bereinigen($x): array
{
    $x = is_array($x) ? $x : (is_object($x) ? get_object_vars($x) : []);
    $rollen = array_values(array_intersect(BEREICH_ROLLEN, is_array($x['rollen'] ?? null) ? $x['rollen'] : []));
    $konten = array_values(array_unique(array_filter(is_array($x['konten'] ?? null) ? $x['konten'] : [],
        fn($k) => is_string($k) && preg_match('/^u[0-9a-z]{5,14}$/', $k))));
    return ['alle' => !empty($x['alle']), 'rollen' => $rollen, 'konten' => array_slice($konten, 0, 500)];
}

/** Sieht dieses Konto den Bereich? Nur Lehrkräfte, nie Kinder. */
function bereich_zugang(string $name, array $b): bool
{
    if ($b['rolle'] !== 'l') return false;
    $x = bereiche_lesen()[$name] ?? null;
    if (!$x) return false;
    if ($x['alle'] || in_array($b['id'], $x['konten'], true)) return true;
    if (in_array('admin', $x['rollen'], true) && ist_admin($b)) return true;
    if (in_array('kadmin', $x['rollen'], true) && klassen_als_klassenadmin($b)) return true;
    return (bool)array_intersect($x['rollen'], funktionen_von($b));
}

/** GET /api/sync: eigener Zugang je Bereich; Admins bekommen die ganze Einstellung */
function bereiche_laden(array $b): array
{
    $zugang = []; $alle = [];
    foreach (bereiche_lesen() as $n => $x) { $zugang[$n] = bereich_zugang($n, $b); $alle[$n] = $x['alle']; }
    return ['bereichZugang' => $zugang, 'bereichAlle' => $alle] + (ist_admin($b) ? ['bereiche' => bereiche_lesen()] : []);
}

/** POST /api/sync x:bereiche (nur Admin) */
function bereiche_setzen($wert, array $b): void
{
    if (!ist_admin($b)) fehler(403, 'Nur der Admin schaltet Bereiche frei.');
    if (!is_object($wert) && !is_array($wert)) fehler(400, 'Ungültige Freigabe.');
    $wert = is_object($wert) ? get_object_vars($wert) : $wert;
    $neu = [];
    foreach (BEREICHE as $n) $neu[$n] = array_key_exists($n, $wert) ? bereich_bereinigen($wert[$n]) : bereiche_lesen()[$n];
    $json = j_enc($neu);
    q("DELETE FROM einstellungen WHERE schluessel = 'bereiche'");
    einfuegen('einstellungen', ['schluessel' => 'bereiche', 'wert' => $json]);
    protokoll('bereiche', null, mb_substr($json, 0, 4000), $b['id']);
    bereiche_lesen(true);
}

/** POST /api/sync: Änderung nur im freigeschalteten Bereich */
function bereich_pruefen(string $typ, array $b): void
{
    if ($b['rolle'] !== 'l') return;
    $n = match ($typ) {
        'a', 's', 'm' => 'aufgaben',
        'k', 'n' => ist_admin($b) ? null : 'aufgaben',
        't' => 'termine',
        default => null,
    };
    if ($n !== null && !bereich_zugang($n, $b)) fehler(403, 'Der Bereich „' . BEREICH_NAMEN[$n] . '“ ist für dich nicht freigeschaltet.');
}
