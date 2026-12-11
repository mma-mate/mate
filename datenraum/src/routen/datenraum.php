<?php
declare(strict_types=1);

/*
 * Schnittstelle Bereich „Datenraum“ (Logik in src/datenraum.php).
 * Eigene Adressen statt /api/sync, weil der Datenraum für das ganze Schulteam gemeinsam ist und Dateien groß sein können.
 */

require_once dirname(__DIR__) . '/datenraum.php';

route('GET', '/datenraum', function () {
    $b = dr_benutzer();
    return dr_laden($b);
});

route('POST', '/datenraum/raum', function () {
    $b = dr_benutzer();
    return dr_raum_anlegen(eingabe(), $b);
});

route('POST', '/datenraum/raum/{id}', function ($p) {
    $b = dr_benutzer();
    return dr_raum_aendern($p['id'], eingabe(), $b);
});

route('POST', '/datenraum/raum/{id}/loeschen', function ($p) {
    $b = dr_benutzer();
    return dr_raum_loeschen($p['id'], $b);
});

route('POST', '/datenraum/raum/{id}/mitglieder', function ($p) {
    $b = dr_benutzer();
    return dr_mitglieder_aendern($p['id'], eingabe(), $b);
});

/** multipart: raum (oder eintrag für eine neue Version), dateien[], optional suchtext[], ocr[], notiz */
route('POST', '/datenraum/hochladen', function () {
    $b = dr_benutzer();
    return dr_hochladen($_POST, normalisiere_files($_FILES['dateien'] ?? null), $b);
});

route('GET', '/datenraum/eintrag/{id}', function ($p) {
    $b = dr_benutzer();
    return dr_versionen($p['id'], $b);
});

route('POST', '/datenraum/eintrag/{id}', function ($p) {
    $b = dr_benutzer();
    return dr_eintrag_aendern($p['id'], eingabe(), $b);
});

route('POST', '/datenraum/eintrag/{id}/endgueltig', function ($p) {
    $b = dr_benutzer();
    return dr_eintrag_endgueltig($p['id'], $b);
});

route('POST', '/datenraum/eintrag/{id}/gelesen', function ($p) {
    $b = dr_benutzer();
    return dr_gelesen($p['id'], eingabe(), $b);
});

route('GET', '/datenraum/datei/{id}', function ($p) {
    $b = dr_benutzer();
    dr_datei_senden($p['id'], $b);
});

route('POST', '/datenraum/uebernahme', function () {
    $b = dr_benutzer();
    return dr_uebernahme_setzen(eingabe(), $b);
});
