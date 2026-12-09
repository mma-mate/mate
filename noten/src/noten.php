<?php
declare(strict_types=1);

/*
 * Bereich „Noten“ (Arbeitsname MARK, Christian 8. 12. 2026).
 *
 * Drei Arten von Objekten, je als JSON in der Tabelle "noten":
 *   nb:<id>     Stunde eines Kurses (Inhalt, mögliche Punkte, Einträge je Kind in Feldern e_<Kind>)
 *   nl:<id>     Schularbeit/Test oder LZK/Projekt (Ergebnisse je Kind in Feldern e_<Kind>)
 *   nk:<Kurs>   Einstellungen für Noten im Kurs (Notizen, Noteninfo, Noten je Kind in Feldern s_<Kind>)
 *
 * Rechte: nur Lehrkräfte des Kurses, und nur wenn der Bereich für sie freigeschaltet ist
 * (bereiche.php: für alle, für Rollen oder einzelne Konten; ohne Einstellung nur Admins).
 * Auch ein Admin sieht nur Noten seiner eigenen Kurse. Kinder bekommen nichts.
 * Jede Änderung wird in "noten_protokoll" mit altem und neuem Wert festgehalten.
 */

require_once __DIR__ . '/bereiche.php';
require_once __DIR__ . '/stundenplan.php';
require_once __DIR__ . '/kvteam.php';

const NOTEN_FELD = '/^(e_|s_)u[0-9a-z]{5,14}$/';
const NOTEN_FELDER = ['id', 'kurs', 'datum', 'nr0', 'imp', 'max', 'inhalt', 'hue', 'aus', 'zeit', 'von',
    'art', 'nr', 'titel', 'reflg', 'fach', 'w', 'std', 'abzug', 'hueNach', 'fehl', 'schl', 'fak',
    'hn', 'aufg', 'termin', 'sp', 'spWeg', 'ue', 'krit', 'aarten', 'azu'];

/** Tabellen anlegen (einmalig). Nie innerhalb einer Transaktion aufrufen (DDL beendet sie bei MariaDB). */
function noten_tabelle(): void
{
    static $ok = false;
    if ($ok) return;
    if (noten_tabelle_da()) { $ok = true; return; }
    $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $engine = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $text = $sqlite ? 'TEXT' : 'MEDIUMTEXT';
    db()->exec("CREATE TABLE IF NOT EXISTS noten (
        schluessel VARCHAR(60) NOT NULL PRIMARY KEY,
        typ VARCHAR(4) NOT NULL,
        kurs_id VARCHAR(40) NOT NULL,
        extra $text NOT NULL,
        geaendert_von VARCHAR(20) NULL,
        geaendert DATETIME NULL
    )$engine");
    db()->exec('CREATE INDEX IF NOT EXISTS noten_kurs ON noten (kurs_id)');
    db()->exec("CREATE TABLE IF NOT EXISTS noten_protokoll (
        id " . ($sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY') . ",
        schluessel VARCHAR(60) NOT NULL,
        kurs_id VARCHAR(40) NOT NULL,
        feld VARCHAR(40) NOT NULL,
        alt $text NULL,
        neu $text NULL,
        benutzer_id VARCHAR(20) NOT NULL,
        zeit DATETIME NOT NULL
    )$engine");
    db()->exec('CREATE INDEX IF NOT EXISTS noten_protokoll_kurs ON noten_protokoll (kurs_id)');
    q("DELETE FROM einstellungen WHERE schluessel = 'noten_schema'");
    einfuegen('einstellungen', ['schluessel' => 'noten_schema', 'wert' => '1']);
    $ok = true;
}

function noten_tabelle_da(): bool
{
    return q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'noten_schema'") !== null;
}

/** "alle" oder "admin" (= nur Freigeschaltete), für ältere App-Versionen */
function noten_frei(): string
{
    return bereiche_lesen()['noten']['alle'] ? 'alle' : 'admin';
}

function noten_zugang(array $b): bool
{
    return bereich_zugang('noten', $b);
}

/** GET /api/sync: Notendaten der eigenen Kurse, dazu für KV/Co-KV die Klassenübersicht */
function noten_laden(array $b, array $eigeneKurse): array
{
    $out = ['nstunden' => [], 'nleist' => [], 'nkurse' => [], 'notenZugang' => noten_zugang($b), 'nFrei' => noten_frei()];
    if ($out['notenZugang']) $out += kvteam_laden($b);
    if (!$out['notenZugang'] || !$eigeneKurse) return $out;
    noten_tabelle();
    foreach (zeilen_in('SELECT * FROM noten WHERE kurs_id IN (%s)', $eigeneKurse) as $r) {
        $o = j_obj($r['extra']);
        $liste = ['nb' => 'nstunden', 'nl' => 'nleist', 'nk' => 'nkurse'][$r['typ']] ?? null;
        if ($liste) $out[$liste][] = $o;
    }
    return $out;
}

/** POST /api/sync: nb:<id>, nl:<id>, nk:<Kurs> */
function s_noten(string $typ, string $id, string $op, stdClass $set, array $unset, array $b, SyncErgebnis $e): void
{
    id_pruefen($id);
    if (!noten_zugang($b)) fehler(403, 'Den Bereich „Noten“ hat der Admin für dich noch nicht freigeschaltet.');
    if (!noten_tabelle_da()) fehler(503, 'Der Bereich „Noten“ wird gerade eingerichtet. Bitte lade die Seite neu.');
    $key = $typ . ':' . $id;
    $row = q_eins('SELECT * FROM noten WHERE schluessel = ?', [$key]);
    $alt = $row ? j_obj($row['extra']) : null;
    $kursId = $typ === 'nk' ? $id : ($row ? $row['kurs_id'] : (is_string($set->kurs ?? null) ? $set->kurs : ''));
    if ($kursId === '' || !ist_kurs_lehrer($kursId, $b)) fehler(403, 'Noten bearbeiten nur Lehrkräfte des Kurses.');
    if ($op === 'weg') {
        if ($row) {
            q('DELETE FROM noten WHERE schluessel = ?', [$key]);
            noten_protokollieren($key, $kursId, '*', $alt, null, $b);
        }
        return;
    }
    foreach ($set as $f => $v) {
        if (!in_array($f, NOTEN_FELDER, true) && !preg_match(NOTEN_FELD, (string)$f)) fehler(400, 'Unbekanntes Feld „' . mb_substr((string)$f, 0, 20) . '“.');
    }
    $neu = patch_anwenden($alt, $set, $unset);
    $neu->id = $id;
    if ($typ !== 'nk') $neu->kurs = $kursId;
    if ($typ === 'nb' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($neu->datum ?? ''))) fehler(400, 'Die Stunde braucht ein Datum.');
    if ($typ === 'nl' && !in_array($neu->art ?? '', ['sa', 'lzk'], true)) fehler(400, 'Unbekannte Art der Arbeit.');
    $neu->von = $b['id'];
    $neu->zeit = jetzt_ms();
    $json = groesse_pruefen(j_enc($neu));
    // Protokoll: je geändertes Feld alter und neuer Wert
    $altFelder = $alt ? get_object_vars($alt) : [];
    foreach (array_unique(array_merge(array_keys(get_object_vars($set)), $unset)) as $f) {
        if (!is_string($f) || in_array($f, ['zeit', 'von', 'ue'], true)) continue; // ue = berechneter Stand für KV, kein Protokoll
        $va = $altFelder[$f] ?? null; $vn = $neu->$f ?? null;
        if (j_enc($va) === j_enc($vn)) continue;
        noten_protokollieren($key, $kursId, $f, $va, $vn, $b);
    }
    $daten = ['typ' => $typ, 'kurs_id' => $kursId, 'extra' => $json, 'geaendert_von' => $b['id'], 'geaendert' => jetzt()];
    if ($row) aendern('noten', $daten, 'schluessel = ?', [$key]);
    else einfuegen('noten', $daten + ['schluessel' => $key]);
}

function noten_protokollieren(string $key, string $kursId, string $feld, $alt, $neu, array $b): void
{
    $kurz = fn($v) => $v === null ? null : mb_substr(j_enc($v), 0, 4000);
    einfuegen('noten_protokoll', ['schluessel' => $key, 'kurs_id' => $kursId, 'feld' => mb_substr($feld, 0, 40),
        'alt' => $kurz($alt), 'neu' => $kurz($neu), 'benutzer_id' => $b['id'], 'zeit' => jetzt()]);
}

/** Admin, ältere App-Versionen (x:noten): nur „alle“ ein- oder ausschalten, Rollen und Konten bleiben */
function noten_frei_setzen($wert, array $b): void
{
    if (!ist_admin($b)) fehler(403, 'Nur der Admin schaltet Bereiche frei.');
    $x = bereiche_lesen()['noten'];
    $x['alle'] = $wert === 'alle';
    bereiche_setzen(['noten' => $x], $b);
}

/** Beim endgültigen Löschen eines Kurses (auch Löschkonzept) */
function noten_kurs_loeschen(string $kursId): void
{
    if (!noten_tabelle_da()) return;
    q('DELETE FROM noten WHERE kurs_id = ?', [$kursId]);
    q('DELETE FROM noten_protokoll WHERE kurs_id = ?', [$kursId]);
}
