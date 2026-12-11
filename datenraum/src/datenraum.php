<?php
declare(strict_types=1);

/*
 * Bereich „Datenraum“ (Christian, 11. 12. 2026; Konzept claude/konzept_datenraum.md, Modell claude/datenraum_datenmodell.md).
 *
 * Allgemeine Unterlagen der Schule für das Schulteam: nie Daten einzelner Kinder, keine Personalunterlagen.
 * Bereich › Raum › Unterraum (höchstens drei Ebenen). Mitglieder und Hauptverantwortliche schreiben, alle mit Zugang lesen.
 * Dateien liegen in storage/datenraum/<zufälliger Name>, nie direkt aus dem Web erreichbar (nur über /api/datenraum/datei/<Version>).
 * Nichts verschwindet still: jede Änderung steht in dr_protokoll.
 * Zugang über bereiche.php (Bereich "datenraum"; ohne Einstellung nur Direktion, Verwaltung, Admins). Kinder nie.
 */

require_once __DIR__ . '/bereiche.php';
require_once __DIR__ . '/dateien.php';

const DR_PAPIERKORB_TAGE = 30;
const DR_MAX_MB = 20;
const DR_ARTEN_MITGLIED = ['auto', 'hand', 'ausnahme_dazu', 'ausnahme_weg'];

/** Tabellen anlegen (einmalig). Nie innerhalb einer Transaktion aufrufen (DDL beendet sie bei MariaDB). */
function dr_tabellen(): void
{
    static $ok = false;
    if ($ok) return;
    if (q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'datenraum_schema'") !== null) { $ok = true; return; }
    $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $e = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $text = $sqlite ? 'TEXT' : 'MEDIUMTEXT';
    $auto = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $befehle = [
        "CREATE TABLE IF NOT EXISTS dr_raeume (
            id VARCHAR(20) NOT NULL PRIMARY KEY,
            eltern_id VARCHAR(20) NULL,
            ebene INT NOT NULL,
            name VARCHAR(120) NOT NULL,
            haupt VARCHAR(20) NULL,
            quelle VARCHAR(80) NOT NULL DEFAULT 'hand',
            auch_in TEXT NULL,
            reihenfolge INT NOT NULL DEFAULT 0,
            status VARCHAR(10) NOT NULL DEFAULT 'aktiv',
            angelegt_von VARCHAR(20) NULL,
            angelegt DATETIME NOT NULL,
            geaendert DATETIME NOT NULL
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_raeume_eltern ON dr_raeume (eltern_id)',
        "CREATE TABLE IF NOT EXISTS dr_mitglieder (
            raum_id VARCHAR(20) NOT NULL,
            konto_id VARCHAR(20) NOT NULL,
            art VARCHAR(16) NOT NULL,
            seit DATETIME NOT NULL,
            von VARCHAR(20) NULL,
            PRIMARY KEY (raum_id, konto_id)
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_mitglieder_konto ON dr_mitglieder (konto_id)',
        "CREATE TABLE IF NOT EXISTS dr_eintraege (
            id VARCHAR(20) NOT NULL PRIMARY KEY,
            raum_id VARCHAR(20) NOT NULL,
            art VARCHAR(10) NOT NULL,
            titel VARCHAR(200) NOT NULL,
            version INT NOT NULL DEFAULT 1,
            status VARCHAR(12) NOT NULL DEFAULT 'aktiv',
            papierkorb_seit DATETIME NULL,
            uebernommen INT NOT NULL DEFAULT 0,
            angelegt_von VARCHAR(20) NULL,
            angelegt DATETIME NOT NULL,
            geaendert_von VARCHAR(20) NULL,
            geaendert DATETIME NOT NULL
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_eintraege_raum ON dr_eintraege (raum_id)',
        "CREATE TABLE IF NOT EXISTS dr_verknuepfungen (
            eintrag_id VARCHAR(20) NOT NULL,
            raum_id VARCHAR(20) NOT NULL,
            PRIMARY KEY (eintrag_id, raum_id)
        )$e",
        "CREATE TABLE IF NOT EXISTS dr_versionen (
            id VARCHAR(20) NOT NULL PRIMARY KEY,
            eintrag_id VARCHAR(20) NOT NULL,
            nr INT NOT NULL,
            name VARCHAR(200) NULL,
            mime VARCHAR(120) NULL,
            groesse BIGINT NULL,
            pfad VARCHAR(120) NULL,
            sha256 VARCHAR(64) NULL,
            inhalt $text NULL,
            suchtext $text NULL,
            ocr_offen INT NOT NULL DEFAULT 0,
            von VARCHAR(20) NULL,
            zeit DATETIME NOT NULL,
            notiz VARCHAR(300) NULL
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_versionen_eintrag ON dr_versionen (eintrag_id)',
        "CREATE TABLE IF NOT EXISTS dr_kenntnis (
            id VARCHAR(20) NOT NULL PRIMARY KEY,
            eintrag_id VARCHAR(20) NOT NULL,
            version INT NOT NULL,
            von VARCHAR(20) NOT NULL,
            frist DATE NULL,
            erinnert_am DATETIME NULL,
            angelegt DATETIME NOT NULL
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_kenntnis_eintrag ON dr_kenntnis (eintrag_id)',
        "CREATE TABLE IF NOT EXISTS dr_kenntnis_personen (
            kenntnis_id VARCHAR(20) NOT NULL,
            konto_id VARCHAR(20) NOT NULL,
            bestaetigt DATETIME NULL,
            PRIMARY KEY (kenntnis_id, konto_id)
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_kenntnis_personen_konto ON dr_kenntnis_personen (konto_id)',
        "CREATE TABLE IF NOT EXISTS dr_gelesen (
            konto_id VARCHAR(20) NOT NULL,
            eintrag_id VARCHAR(20) NOT NULL,
            version INT NOT NULL DEFAULT 0,
            spaeter INT NOT NULL DEFAULT 0,
            zeit DATETIME NOT NULL,
            PRIMARY KEY (konto_id, eintrag_id)
        )$e",
        "CREATE TABLE IF NOT EXISTS dr_protokoll (
            id $auto,
            raum_id VARCHAR(20) NULL,
            eintrag_id VARCHAR(20) NULL,
            konto_id VARCHAR(20) NULL,
            aktion VARCHAR(40) NOT NULL,
            alt $text NULL,
            neu $text NULL,
            zeit DATETIME NOT NULL
        )$e",
        'CREATE INDEX IF NOT EXISTS dr_protokoll_raum ON dr_protokoll (raum_id)',
    ];
    foreach ($befehle as $sql) {
        // MariaDB kennt CREATE INDEX IF NOT EXISTS erst ab 10.1.4; Fehler bei schon vorhandenem Index ignorieren
        try { db()->exec($sql); } catch (PDOException $ex) { if (!str_starts_with($sql, 'CREATE INDEX')) throw $ex; }
    }
    q("DELETE FROM einstellungen WHERE schluessel = 'datenraum_schema'");
    einfuegen('einstellungen', ['schluessel' => 'datenraum_schema', 'wert' => '1']);
    if (q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'datenraum_uebernahme'") === null) {
        // Bis zum Go-Live gilt alles Hochgeladene als übernommen (kein „Neu für dich“)
        einfuegen('einstellungen', ['schluessel' => 'datenraum_uebernahme', 'wert' => '1']);
    }
    $ok = true;
}

// ------------------------------------------------------------------
// Rechte
// ------------------------------------------------------------------

function dr_zugang(array $b): bool { return bereich_zugang('datenraum', $b); }

/** Bereich nutzen dürfen, sonst 403 */
function dr_benutzer(): array
{
    $b = nur_lehrkraft();
    if (!dr_zugang($b)) fehler(403, 'Der Bereich „Datenraum“ ist für dich nicht freigeschaltet.');
    dr_tabellen();
    return $b;
}

/** Direktion, Verwaltung und Admins verwalten den ganzen Datenraum */
function dr_ist_direktion(array $b): bool { return ist_admin($b) || in_array('dir', funktionen_von($b), true); }
function dr_ist_verwaltung(array $b): bool { return dr_ist_direktion($b) || in_array('verw', funktionen_von($b), true); }

function dr_raum(string $id): array
{
    $r = q_eins('SELECT * FROM dr_raeume WHERE id = ?', [$id]);
    if (!$r) fehler(404, 'Raum nicht gefunden.');
    return $r;
}

/** Konten mit Schreibrecht in einem Raum (Unterräume erben die Mitglieder ihres Raums) */
function dr_schreibende(array $raum): array
{
    $ids = [];
    $kette = [$raum];
    if ($raum['eltern_id'] && (int)$raum['ebene'] === 3) $kette[] = dr_raum($raum['eltern_id']);
    foreach ($kette as $r) {
        if ($r['haupt']) $ids[] = $r['haupt'];
        foreach (q_alle("SELECT konto_id FROM dr_mitglieder WHERE raum_id = ? AND art <> 'ausnahme_weg'", [$r['id']]) as $m) $ids[] = $m['konto_id'];
    }
    return array_values(array_unique($ids));
}

function dr_darf_schreiben(array $raum, array $b): bool
{
    if ((int)$raum['ebene'] === 1) return dr_ist_direktion($b);
    return dr_ist_verwaltung($b) || in_array($b['id'], dr_schreibende($raum), true);
}

/** Raumleitung = hauptverantwortlich in diesem Raum (bei Unterräumen auch im übergeordneten Raum) */
function dr_ist_leitung(array $raum, array $b): bool
{
    if ($raum['haupt'] === $b['id']) return true;
    return (int)$raum['ebene'] === 3 && $raum['eltern_id'] && dr_raum($raum['eltern_id'])['haupt'] === $b['id'];
}

function dr_protokoll(?string $raum, ?string $eintrag, string $aktion, $alt, $neu, array $b): void
{
    einfuegen('dr_protokoll', [
        'raum_id' => $raum, 'eintrag_id' => $eintrag, 'konto_id' => $b['id'], 'aktion' => $aktion,
        'alt' => $alt === null ? null : (is_string($alt) ? $alt : j_enc($alt)),
        'neu' => $neu === null ? null : (is_string($neu) ? $neu : j_enc($neu)),
        'zeit' => jetzt(),
    ]);
}

function dr_name(array $d, string $k = 'name', int $max = 120): string
{
    $v = trim(preg_replace('~[\x00-\x1F\x7F]~u', ' ', (string)($d[$k] ?? '')));
    if ($v === '') fehler(400, 'Bitte einen Namen eingeben.');
    return mb_substr($v, 0, $max);
}

function dr_konto_pruefen($id): ?string
{
    if ($id === null || $id === '') return null;
    if (!is_string($id) || !q_wert("SELECT 1 FROM benutzer WHERE id = ? AND rolle = 'l' AND aktiv = 1", [$id])) fehler(400, 'Unbekanntes Konto.');
    return $id;
}

// ------------------------------------------------------------------
// Laden
// ------------------------------------------------------------------

/** Der ganze Datenraum für die App (ohne Seiteninhalte und Suchtexte) */
function dr_laden(array $b): array
{
    dr_papierkorb_leeren();
    $raeume = q_alle('SELECT * FROM dr_raeume ORDER BY ebene, reihenfolge, name');
    $mitgl = [];
    foreach (q_alle('SELECT raum_id, konto_id, art FROM dr_mitglieder') as $m) $mitgl[$m['raum_id']][] = ['k' => $m['konto_id'], 'art' => $m['art']];
    $verw = dr_ist_verwaltung($b);
    $rOut = [];
    foreach ($raeume as $r) {
        $rOut[] = [
            'id' => $r['id'], 'eltern' => $r['eltern_id'], 'ebene' => (int)$r['ebene'], 'name' => $r['name'], 'haupt' => $r['haupt'],
            'quelle' => $r['quelle'], 'auchIn' => json_decode((string)($r['auch_in'] ?? '[]'), true) ?: [], 'status' => $r['status'],
            'mitglieder' => $mitgl[$r['id']] ?? [], 'schreiben' => dr_darf_schreiben($r, $b), 'leitung' => dr_ist_leitung($r, $b),
        ];
    }
    $schreibRaeume = array_column(array_filter($rOut, fn($r) => $r['schreiben']), 'id');
    $eintraege = [];
    foreach (q_alle('SELECT e.*, v.id AS vid, v.name AS vname, v.mime, v.groesse, v.ocr_offen FROM dr_eintraege e LEFT JOIN dr_versionen v ON v.eintrag_id = e.id AND v.nr = e.version ORDER BY e.titel') as $e) {
        // Papierkorb sehen nur, wer im Raum schreibt
        if ($e['status'] === 'papierkorb' && !in_array($e['raum_id'], $schreibRaeume, true)) continue;
        $eintraege[] = [
            'id' => $e['id'], 'raum' => $e['raum_id'], 'art' => $e['art'], 'titel' => $e['titel'], 'version' => (int)$e['version'],
            'status' => $e['status'], 'papierkorbSeit' => ms($e['papierkorb_seit']), 'uebernommen' => (bool)(int)$e['uebernommen'],
            'von' => $e['geaendert_von'], 'geaendert' => ms($e['geaendert']), 'angelegt' => ms($e['angelegt']),
            'datei' => $e['vid'] && $e['art'] === 'datei' ? ['v' => $e['vid'], 'n' => $e['vname'], 'mime' => $e['mime'], 'kb' => (int)max(1, ceil((int)$e['groesse'] / 1024)), 'ocr' => (bool)(int)$e['ocr_offen']] : null,
        ];
    }
    $verkn = [];
    foreach (q_alle('SELECT * FROM dr_verknuepfungen') as $v) $verkn[$v['eintrag_id']][] = $v['raum_id'];
    $gelesen = [];
    foreach (q_alle('SELECT eintrag_id, version, spaeter FROM dr_gelesen WHERE konto_id = ?', [$b['id']]) as $g) $gelesen[$g['eintrag_id']] = ['v' => (int)$g['version'], 'spaeter' => (bool)(int)$g['spaeter']];
    $konten = [];
    foreach (q_alle("SELECT id, vorname, nachname FROM benutzer WHERE rolle = 'l' AND aktiv = 1 ORDER BY nachname, vorname") as $k) $konten[] = ['id' => $k['id'], 'vn' => $k['vorname'], 'nn' => $k['nachname']];
    return [
        'raeume' => $rOut, 'eintraege' => $eintraege, 'verknuepfungen' => $verkn, 'gelesen' => $gelesen, 'konten' => $konten,
        'uebernahme' => q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'datenraum_uebernahme'") === '1',
        'ich' => ['direktion' => dr_ist_direktion($b), 'verwaltung' => $verw, 'admin' => ist_admin($b)],
        'maxMb' => DR_MAX_MB,
    ];
}

/** Einträge, die länger als 30 Tage im Papierkorb liegen, endgültig entfernen (beim Laden, kein eigener Cronjob nötig) */
function dr_papierkorb_leeren(): void
{
    $grenze = date('Y-m-d H:i:s', time() - DR_PAPIERKORB_TAGE * 86400);
    foreach (q_spalte("SELECT id FROM dr_eintraege WHERE status = 'papierkorb' AND papierkorb_seit < ?", [$grenze]) as $id) {
        dr_eintrag_entfernen($id, null);
    }
}

// ------------------------------------------------------------------
// Räume
// ------------------------------------------------------------------

function dr_raum_anlegen(array $d, array $b): array
{
    $eltern = isset($d['eltern']) && $d['eltern'] !== '' && $d['eltern'] !== null ? dr_raum((string)$d['eltern']) : null;
    $ebene = $eltern ? (int)$eltern['ebene'] + 1 : 1;
    if ($ebene > 3) fehler(400, 'Unterräume können keine weiteren Unterräume haben.');
    if ($eltern && $eltern['status'] !== 'aktiv') fehler(400, 'In einem archivierten Raum kann nichts angelegt werden.');
    $darf = match ($ebene) {
        1 => dr_ist_direktion($b),
        2 => dr_ist_verwaltung($b),
        3 => dr_ist_verwaltung($b) || dr_ist_leitung($eltern, $b),
    };
    if (!$darf) fehler(403, $ebene === 1 ? 'Bereiche legen nur Direktion und Admins an.' : 'Du darfst hier keinen Raum anlegen.');
    $name = dr_name($d);
    $haupt = $ebene === 1 ? null : dr_konto_pruefen($d['haupt'] ?? null);
    $quelle = (string)($d['quelle'] ?? 'hand');
    if ($quelle !== 'hand' && !preg_match('~^(jahrgang:[1-4]|fach:[^:]{1,60}|modul:[^:]{1,60})$~u', $quelle)) fehler(400, 'Ungültige Quelle.');
    if ($quelle !== 'hand' && !dr_ist_verwaltung($b)) fehler(403, 'Räume aus dem Stundenplan legen Direktion, Verwaltung und Admins an.');
    $id = neue_id('r');
    $jetzt = jetzt();
    $reihe = (int)q_wert('SELECT COALESCE(MAX(reihenfolge), 0) + 1 FROM dr_raeume WHERE ' . ($eltern ? 'eltern_id = ?' : 'eltern_id IS NULL'), $eltern ? [$eltern['id']] : []);
    transaktion(function () use ($id, $eltern, $ebene, $name, $haupt, $quelle, $reihe, $jetzt, $b, $d) {
        einfuegen('dr_raeume', ['id' => $id, 'eltern_id' => $eltern['id'] ?? null, 'ebene' => $ebene, 'name' => $name, 'haupt' => $haupt,
            'quelle' => $quelle, 'auch_in' => '[]', 'reihenfolge' => $reihe, 'status' => 'aktiv', 'angelegt_von' => $b['id'], 'angelegt' => $jetzt, 'geaendert' => $jetzt]);
        dr_protokoll($id, null, 'raum_angelegt', null, ['name' => $name, 'haupt' => $haupt, 'quelle' => $quelle], $b);
        if ($ebene > 1 && is_array($d['mitglieder'] ?? null)) {
            foreach (array_unique($d['mitglieder']) as $k) dr_mitglied_setzen($id, (string)$k, true, $quelle === 'hand' ? 'hand' : 'ausnahme_dazu', $b);
        }
    });
    return ['id' => $id];
}

/** Umbenennen, Hauptverantwortliche, Anzeigen in weiteren Bereichen, Archivieren/Wiederherstellen */
function dr_raum_aendern(string $id, array $d, array $b): array
{
    $r = dr_raum($id);
    $ebene = (int)$r['ebene'];
    $verwalten = $ebene === 1 ? dr_ist_direktion($b) : ($ebene === 2 ? dr_ist_verwaltung($b) : dr_ist_verwaltung($b) || dr_ist_leitung($r, $b));
    if (!$verwalten) fehler(403, 'Diesen Raum verwalten Direktion, Verwaltung und Admins.');
    $neu = [];
    if (array_key_exists('name', $d)) $neu['name'] = dr_name($d);
    if (array_key_exists('haupt', $d) && $ebene > 1) $neu['haupt'] = dr_konto_pruefen($d['haupt']);
    if (array_key_exists('auchIn', $d) && $ebene === 2) {
        $ids = array_values(array_filter(is_array($d['auchIn']) ? $d['auchIn'] : [], fn($x) => is_string($x) && $x !== $r['eltern_id']
            && q_wert('SELECT 1 FROM dr_raeume WHERE id = ? AND ebene = 1', [$x])));
        $neu['auch_in'] = j_enc(array_values(array_unique($ids)));
    }
    if (array_key_exists('status', $d)) {
        $s = (string)$d['status'];
        if (!in_array($s, ['aktiv', 'archiv'], true)) fehler(400, 'Ungültiger Status.');
        $neu['status'] = $s;
    }
    if (!$neu) return ['ok' => true];
    $alt = array_intersect_key($r, $neu);
    $neu['geaendert'] = jetzt();
    transaktion(function () use ($id, $neu, $alt, $b) {
        aendern('dr_raeume', $neu, 'id = ?', [$id]);
        unset($neu['geaendert']);
        dr_protokoll($id, null, isset($neu['status']) ? ($neu['status'] === 'archiv' ? 'raum_archiviert' : 'raum_wiederhergestellt') : 'raum_geaendert', $alt, $neu, $b);
    });
    return ['ok' => true];
}

/** Räume nur löschen, wenn sie ganz leer sind (keine Unterräume, keine Unterlagen, auch nicht im Papierkorb oder Archiv) */
function dr_raum_loeschen(string $id, array $b): array
{
    $r = dr_raum($id);
    $ebene = (int)$r['ebene'];
    $darf = $ebene === 1 ? dr_ist_direktion($b) : ($ebene === 2 ? dr_ist_verwaltung($b) : dr_ist_verwaltung($b) || dr_ist_leitung($r, $b));
    if (!$darf) fehler(403, 'Diesen Raum löschen Direktion, Verwaltung und Admins.');
    if (q_wert('SELECT 1 FROM dr_raeume WHERE eltern_id = ?', [$id])) fehler(409, 'Der Raum hat noch Unterräume. Archiviere ihn stattdessen.');
    if (q_wert('SELECT 1 FROM dr_eintraege WHERE raum_id = ?', [$id])) fehler(409, 'Im Raum liegen noch Unterlagen. Archiviere ihn stattdessen.');
    transaktion(function () use ($r, $id, $b) {
        q('DELETE FROM dr_mitglieder WHERE raum_id = ?', [$id]);
        q('DELETE FROM dr_verknuepfungen WHERE raum_id = ?', [$id]);
        q('DELETE FROM dr_raeume WHERE id = ?', [$id]);
        dr_protokoll($id, null, 'raum_geloescht', ['name' => $r['name']], null, $b);
    });
    return ['ok' => true];
}

/** Mitglied hinzufügen/entfernen. Raumleitung nur in Räumen ohne Stundenplan; dort ändern nur Direktion/Verwaltung/Admins als Ausnahme. */
function dr_mitglieder_aendern(string $id, array $d, array $b): array
{
    $r = dr_raum($id);
    if ((int)$r['ebene'] === 1) fehler(400, 'Bereiche haben keine Mitglieder.');
    $verw = dr_ist_verwaltung($b);
    $stundenplan = $r['quelle'] !== 'hand';
    if (!$verw && !(dr_ist_leitung($r, $b) && !$stundenplan)) {
        fehler(403, $stundenplan ? 'Die Mitglieder kommen aus dem Stundenplan. Ausnahmen tragen Direktion, Verwaltung oder Admins ein.' : 'Mitglieder ändern die Raumleitung, Direktion, Verwaltung und Admins.');
    }
    transaktion(function () use ($id, $d, $b, $stundenplan) {
        foreach ((array)($d['dazu'] ?? []) as $k) dr_mitglied_setzen($id, (string)$k, true, $stundenplan ? 'ausnahme_dazu' : 'hand', $b);
        foreach ((array)($d['weg'] ?? []) as $k) dr_mitglied_setzen($id, (string)$k, false, $stundenplan ? 'ausnahme_weg' : 'hand', $b);
    });
    return ['ok' => true];
}

function dr_mitglied_setzen(string $raum, string $konto, bool $dazu, string $art, array $b): void
{
    dr_konto_pruefen($konto);
    $alt = q_eins('SELECT * FROM dr_mitglieder WHERE raum_id = ? AND konto_id = ?', [$raum, $konto]);
    if ($dazu) {
        if ($alt && $alt['art'] !== 'ausnahme_weg') return;
        q('DELETE FROM dr_mitglieder WHERE raum_id = ? AND konto_id = ?', [$raum, $konto]);
        // War die Person aus dem Stundenplan nur ausgenommen, gilt sie wieder automatisch
        $neuArt = $alt && $alt['art'] === 'ausnahme_weg' ? 'auto' : $art;
        einfuegen('dr_mitglieder', ['raum_id' => $raum, 'konto_id' => $konto, 'art' => $neuArt, 'seit' => jetzt(), 'von' => $b['id']]);
        dr_protokoll($raum, null, $art === 'ausnahme_dazu' ? 'ausnahme_dazu' : 'mitglied_dazu', null, $konto, $b);
    } else {
        if (!$alt || $alt['art'] === 'ausnahme_weg') return;
        q('DELETE FROM dr_mitglieder WHERE raum_id = ? AND konto_id = ?', [$raum, $konto]);
        if ($alt['art'] === 'auto') {
            // Aus dem Stundenplan: als Ausnahme merken, damit der September-Abgleich die Person nicht wieder einträgt
            einfuegen('dr_mitglieder', ['raum_id' => $raum, 'konto_id' => $konto, 'art' => 'ausnahme_weg', 'seit' => jetzt(), 'von' => $b['id']]);
        }
        dr_protokoll($raum, null, $art === 'ausnahme_weg' ? 'ausnahme_weg' : 'mitglied_weg', $konto, null, $b);
    }
}

// ------------------------------------------------------------------
// Unterlagen (Dokumente; Seiten folgen)
// ------------------------------------------------------------------

function dr_eintrag(string $id): array
{
    $e = q_eins('SELECT * FROM dr_eintraege WHERE id = ?', [$id]);
    if (!$e) fehler(404, 'Unterlage nicht gefunden.');
    return $e;
}

/** Datei prüfen und im Datenraum-Ordner speichern; gibt die Felder für dr_versionen zurück */
function dr_datei_speichern(array $f): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fehler(400, match ($f['error'] ?? 0) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die Datei ist zu groß.',
            UPLOAD_ERR_NO_FILE => 'Keine Datei ausgewählt.',
            default => 'Hochladen fehlgeschlagen.',
        });
    }
    if (!is_uploaded_file($f['tmp_name']) && !defined('MATE_TEST')) fehler(400, 'Ungültiger Upload.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: 'application/octet-stream';
    $endung = mb_strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if (in_array($mime, ['application/zip', 'application/octet-stream', 'application/x-zip-compressed', 'application/CDFV2', 'application/x-ole-storage'], true)) {
        $nachEndung = array_search($endung, ERLAUBTE_TYPEN, true);
        if ($nachEndung !== false && in_array($endung, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'doc', 'xls', 'ppt', 'heic', 'heif'], true)) $mime = $nachEndung;
    }
    if (!isset(ERLAUBTE_TYPEN[$mime])) fehler(415, 'Dieser Dateityp ist im Datenraum nicht erlaubt.');
    $tmp = $f['tmp_name'];
    if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) $tmp = bild_verkleinern($tmp, $mime);
    // Grenze gilt nach dem Verkleinern (große PDFs verkleinert die App vor dem Hochladen)
    if (filesize($tmp) > DR_MAX_MB * 1024 * 1024) fehler(413, 'Die Datei ist auch verkleinert größer als ' . DR_MAX_MB . ' MB. Tipp: als PDF mit geringerer Bildqualität speichern oder aufteilen.');
    $datei = bin2hex(random_bytes(16)) . '.' . ERLAUBTE_TYPEN[$mime];
    $ziel = storage('datenraum') . '/' . $datei;
    if (!@rename($tmp, $ziel) && !@copy($tmp, $ziel)) fehler(500, 'Datei konnte nicht gespeichert werden.');
    @chmod($ziel, 0640);
    $name = trim(preg_replace('~[\x00-\x1F\x7F/\\\\]~u', '_', (string)$f['name'])) ?: 'datei.' . ERLAUBTE_TYPEN[$mime];
    return ['name' => mb_substr($name, 0, 200), 'mime' => $mime, 'groesse' => filesize($ziel), 'pfad' => $datei, 'sha256' => hash_file('sha256', $ziel)];
}

/** Hochladen: neue Dokumente in einen Raum oder eine neue Version eines Dokuments */
function dr_hochladen(array $post, array $files, array $b): array
{
    if (!$files) fehler(400, 'Keine Datei ausgewählt.');
    if (count($files) > 20) fehler(400, 'Höchstens 20 Dateien auf einmal.');
    $eintrag = isset($post['eintrag']) && $post['eintrag'] !== '' ? dr_eintrag((string)$post['eintrag']) : null;
    $raum = dr_raum($eintrag ? $eintrag['raum_id'] : (string)($post['raum'] ?? ''));
    if (!dr_darf_schreiben($raum, $b)) fehler(403, 'In diesem Raum dürfen nur Mitglieder etwas hochladen.');
    if ($raum['status'] !== 'aktiv') fehler(400, 'Der Raum ist archiviert.');
    if ((int)$raum['ebene'] === 1) fehler(400, 'Unterlagen gehören in einen Raum, nicht direkt in den Bereich.');
    if ($eintrag && ($eintrag['art'] !== 'datei' || $eintrag['status'] !== 'aktiv')) fehler(400, 'Neue Versionen nur für aktive Dokumente.');
    if ($eintrag && count($files) !== 1) fehler(400, 'Für eine neue Version genau eine Datei wählen.');
    $uebernahme = q_wert("SELECT wert FROM einstellungen WHERE schluessel = 'datenraum_uebernahme'") === '1';
    $such = is_array($post['suchtext'] ?? null) ? $post['suchtext'] : [];
    $out = [];
    foreach ($files as $i => $f) {
        $v = dr_datei_speichern($f);
        $suchtext = isset($such[$i]) && is_string($such[$i]) ? mb_substr($such[$i], 0, 500000) : null;
        $ocrOffen = !empty(((array)($post['ocr'] ?? []))[$i]) ? 1 : 0;
        $jetzt = jetzt();
        transaktion(function () use ($eintrag, $raum, $v, $b, $jetzt, $uebernahme, $suchtext, $ocrOffen, &$out, $post) {
            if ($eintrag) {
                $nr = (int)$eintrag['version'] + 1;
                $eid = $eintrag['id'];
                aendern('dr_eintraege', ['version' => $nr, 'geaendert_von' => $b['id'], 'geaendert' => $jetzt], 'id = ?', [$eid]);
                dr_protokoll($raum['id'], $eid, 'neue_version', (string)$eintrag['version'], (string)$nr, $b);
            } else {
                $nr = 1;
                $eid = neue_id('e');
                $titel = mb_substr(preg_replace('~\.[A-Za-z0-9]{1,5}$~', '', $v['name']) ?: $v['name'], 0, 200);
                einfuegen('dr_eintraege', ['id' => $eid, 'raum_id' => $raum['id'], 'art' => 'datei', 'titel' => $titel, 'version' => 1,
                    'status' => 'aktiv', 'papierkorb_seit' => null, 'uebernommen' => $uebernahme ? 1 : 0,
                    'angelegt_von' => $b['id'], 'angelegt' => $jetzt, 'geaendert_von' => $b['id'], 'geaendert' => $jetzt]);
                dr_protokoll($raum['id'], $eid, 'hochgeladen', null, $titel, $b);
            }
            $vid = neue_id('v');
            einfuegen('dr_versionen', $v + ['id' => $vid, 'eintrag_id' => $eid, 'nr' => $nr, 'inhalt' => null, 'suchtext' => $suchtext,
                'ocr_offen' => $ocrOffen, 'von' => $b['id'], 'zeit' => $jetzt, 'notiz' => isset($post['notiz']) ? mb_substr((string)$post['notiz'], 0, 300) : null]);
            // Wer hochlädt, hat es schon gelesen
            dr_gelesen_setzen($b['id'], $eid, $nr, false);
            $out[] = ['id' => $eid, 'version' => $nr, 'v' => $vid];
        });
    }
    return ['eintraege' => $out];
}

/** Titel ändern, archivieren, in den Papierkorb, wiederherstellen */
function dr_eintrag_aendern(string $id, array $d, array $b): array
{
    $e = dr_eintrag($id);
    $raum = dr_raum($e['raum_id']);
    if (!dr_darf_schreiben($raum, $b)) fehler(403, 'Ändern dürfen nur Mitglieder des Raums.');
    $neu = [];
    if (array_key_exists('titel', $d)) {
        if ($e['status'] !== 'aktiv') fehler(409, 'Archivierte Unterlagen und Unterlagen im Papierkorb kann man nicht umbenennen.');
        $neu['titel'] = dr_name($d, 'titel', 200);
    }
    if (array_key_exists('status', $d)) {
        $s = (string)$d['status'];
        if (!in_array($s, ['aktiv', 'archiv', 'papierkorb'], true)) fehler(400, 'Ungültiger Status.');
        if ($s === 'papierkorb' && q_wert('SELECT 1 FROM dr_kenntnis WHERE eintrag_id = ?', [$id])) {
            fehler(409, 'Zu dieser Unterlage gibt es eine Kenntnisnahme. Sie kann nur archiviert werden.');
        }
        $neu['status'] = $s;
        $neu['papierkorb_seit'] = $s === 'papierkorb' ? jetzt() : null;
    }
    if (array_key_exists('raum', $d)) {
        $ziel = dr_raum((string)$d['raum']);
        if ((int)$ziel['ebene'] === 1 || !dr_darf_schreiben($ziel, $b)) fehler(403, 'Verschieben nur in Räume, in denen du schreiben darfst.');
        $neu['raum_id'] = $ziel['id'];
    }
    if (!$neu) return ['ok' => true];
    $alt = array_intersect_key($e, $neu);
    transaktion(function () use ($id, $e, $neu, $alt, $b) {
        aendern('dr_eintraege', $neu + ['geaendert_von' => $b['id'], 'geaendert' => jetzt()], 'id = ?', [$id]);
        $aktion = isset($neu['titel']) ? 'umbenannt' : (isset($neu['raum_id']) ? 'verschoben' : match ($neu['status']) {
            'archiv' => 'archiviert', 'papierkorb' => 'papierkorb', default => 'wiederhergestellt' });
        dr_protokoll($neu['raum_id'] ?? $e['raum_id'], $id, $aktion, $alt, array_diff_key($neu, ['papierkorb_seit' => 1]), $b);
    });
    return ['ok' => true];
}

/** Endgültig löschen: nur Admins (oder automatisch nach 30 Tagen im Papierkorb) */
function dr_eintrag_endgueltig(string $id, array $b): array
{
    if (!ist_admin($b)) fehler(403, 'Endgültig löschen dürfen nur Admins.');
    $e = dr_eintrag($id);
    if ($e['status'] !== 'papierkorb') fehler(409, 'Nur Unterlagen im Papierkorb können endgültig gelöscht werden.');
    dr_eintrag_entfernen($id, $b);
    return ['ok' => true];
}

function dr_eintrag_entfernen(string $id, ?array $b): void
{
    $e = q_eins('SELECT * FROM dr_eintraege WHERE id = ?', [$id]);
    if (!$e) return;
    $pfade = q_spalte('SELECT pfad FROM dr_versionen WHERE eintrag_id = ? AND pfad IS NOT NULL', [$id]);
    transaktion(function () use ($id, $e, $b) {
        foreach (['dr_versionen', 'dr_verknuepfungen', 'dr_gelesen'] as $t) q("DELETE FROM $t WHERE eintrag_id = ?", [$id]);
        q('DELETE FROM dr_eintraege WHERE id = ?', [$id]);
        einfuegen('dr_protokoll', ['raum_id' => $e['raum_id'], 'eintrag_id' => $id, 'konto_id' => $b['id'] ?? null,
            'aktion' => $b ? 'endgueltig_geloescht' : 'papierkorb_abgelaufen', 'alt' => $e['titel'], 'neu' => null, 'zeit' => jetzt()]);
    });
    foreach ($pfade as $p) { $voll = storage('datenraum') . '/' . basename($p); if (is_file($voll)) @unlink($voll); }
}

function dr_versionen(string $id, array $b): array
{
    $e = dr_eintrag($id);
    $raum = dr_raum($e['raum_id']);
    if ($e['status'] === 'papierkorb' && !dr_darf_schreiben($raum, $b)) fehler(404, 'Unterlage nicht gefunden.');
    $out = [];
    foreach (q_alle('SELECT id, nr, name, mime, groesse, von, zeit, notiz FROM dr_versionen WHERE eintrag_id = ? ORDER BY nr DESC', [$id]) as $v) {
        $out[] = ['v' => $v['id'], 'nr' => (int)$v['nr'], 'n' => $v['name'], 'mime' => $v['mime'], 'kb' => (int)max(1, ceil((int)$v['groesse'] / 1024)),
            'von' => $v['von'], 'zeit' => ms($v['zeit']), 'notiz' => $v['notiz']];
    }
    $prot = [];
    foreach (q_alle('SELECT konto_id, aktion, alt, neu, zeit FROM dr_protokoll WHERE eintrag_id = ? ORDER BY id DESC LIMIT 50', [$id]) as $p) {
        $prot[] = ['k' => $p['konto_id'], 'aktion' => $p['aktion'], 'alt' => $p['alt'], 'neu' => $p['neu'], 'zeit' => ms($p['zeit'])];
    }
    return ['versionen' => $out, 'verlauf' => $prot];
}

/** Datei einer Version ausliefern (nur mit Zugang zum Datenraum) */
function dr_datei_senden(string $vid, array $b): never
{
    $v = q_eins('SELECT * FROM dr_versionen WHERE id = ?', [$vid]);
    if (!$v || !$v['pfad']) fehler(404, 'Datei nicht gefunden.');
    $e = dr_eintrag($v['eintrag_id']);
    if ($e['status'] === 'papierkorb' && !dr_darf_schreiben(dr_raum($e['raum_id']), $b)) fehler(404, 'Datei nicht gefunden.');
    $voll = storage('datenraum') . '/' . basename($v['pfad']);
    if (!is_file($voll)) fehler(404, 'Datei fehlt auf dem Server.');
    $inline = (str_starts_with((string)$v['mime'], 'image/') || $v['mime'] === 'application/pdf') && empty($_GET['download']);
    $name = $e['titel'] . '.' . (ERLAUBTE_TYPEN[$v['mime']] ?? 'bin');
    header('Content-Type: ' . $v['mime']);
    header('Content-Length: ' . filesize($voll));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'");
    header('Cache-Control: private, max-age=86400');
    readfile($voll);
    exit;
}

// ------------------------------------------------------------------
// Neu für dich / Später lesen
// ------------------------------------------------------------------

function dr_gelesen_setzen(string $konto, string $eintrag, int $version, bool $spaeter): void
{
    q('DELETE FROM dr_gelesen WHERE konto_id = ? AND eintrag_id = ?', [$konto, $eintrag]);
    einfuegen('dr_gelesen', ['konto_id' => $konto, 'eintrag_id' => $eintrag, 'version' => $version, 'spaeter' => $spaeter ? 1 : 0, 'zeit' => jetzt()]);
}

function dr_gelesen(string $id, array $d, array $b): array
{
    $e = dr_eintrag($id);
    $spaeter = !empty($d['spaeter']);
    // „Später lesen“ hält die Unterlage in der Liste (Version 0 = noch nicht gelesen)
    dr_gelesen_setzen($b['id'], $id, $spaeter ? 0 : (int)$e['version'], $spaeter);
    return ['ok' => true];
}

/** Übernahme-Modus ein/aus (Go-Live): nur Direktion und Admins */
function dr_uebernahme_setzen(array $d, array $b): array
{
    if (!dr_ist_direktion($b)) fehler(403, 'Den Übernahme-Modus schalten Direktion und Admins.');
    $an = !empty($d['an']);
    q("DELETE FROM einstellungen WHERE schluessel = 'datenraum_uebernahme'");
    einfuegen('einstellungen', ['schluessel' => 'datenraum_uebernahme', 'wert' => $an ? '1' : '0']);
    dr_protokoll(null, null, $an ? 'uebernahme_an' : 'uebernahme_aus', null, null, $b);
    return ['ok' => true];
}
