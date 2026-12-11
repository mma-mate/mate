<?php
declare(strict_types=1);

/*
 * Sicherung der Datenraum-Dateien (storage/datenraum), aufgerufen von public/cron.php nach der DB-Sicherung.
 * Die Dateien ändern sich nie (jede Version ist eine eigene Datei), daher:
 *  - einmal pro Woche eine Vollsicherung   storage/backups/datenraum_voll_<Datum>.tar  (die 4 neuesten bleiben)
 *  - an den anderen Tagen nur die Dateien, die seit der letzten Vollsicherung dazugekommen sind:
 *                                          storage/backups/datenraum_neu_<Datum>.tar   (die 14 neuesten bleiben)
 * Wiederherstellen: DB-Sicherung einspielen, dann die neueste Vollsicherung und danach die neueste
 * „neu“-Sicherung (gleicher oder späterer Tag) nach storage/datenraum entpacken.
 * Ohne Kompression: die Unterlagen (PDF, Office, Bilder) sind schon komprimiert, so bleibt es schnell.
 */

function datenraum_sichern(): ?array
{
    $quelle = rtrim((string)cfg('storage_dir'), '/') . '/datenraum';
    if (!is_dir($quelle) || !class_exists('PharData')) return null;
    $ziel = storage('backups');
    @chmod($ziel, 0700);
    $stamp = date('Y-m-d_Hi');

    $volle = glob("$ziel/datenraum_voll_*.tar") ?: [];
    rsort($volle);
    $letzte = $volle[0] ?? null;
    $voll = !$letzte || filemtime($letzte) < time() - 7 * 86400 + 3600;
    $seit = $voll ? 0 : filemtime($letzte) - 3600; // eine Stunde Überlappung, falls während der Sicherung hochgeladen wurde

    $dateien = [];
    foreach (scandir($quelle) ?: [] as $f) {
        if ($f === '.' || $f === '..' || $f[0] === '.') continue;
        $voll_pfad = "$quelle/$f";
        if (is_file($voll_pfad) && filemtime($voll_pfad) >= $seit) $dateien[] = $f;
    }
    if (!$voll && !$dateien) return ['art' => 'neu', 'dateien' => 0];

    $tar = "$ziel/datenraum_" . ($voll ? 'voll' : 'neu') . "_$stamp.tar";
    for ($i = 2; is_file($tar); $i++) $tar = "$ziel/datenraum_" . ($voll ? 'voll' : 'neu') . "_{$stamp}_$i.tar";
    $p = new PharData($tar);
    foreach ($dateien as $f) $p->addFile("$quelle/$f", $f);
    unset($p);
    @chmod($tar, 0600);

    foreach (['datenraum_voll_*.tar' => 4, 'datenraum_neu_*.tar' => 14] as $muster => $behalten) {
        $liste = glob("$ziel/$muster") ?: [];
        rsort($liste);
        foreach (array_slice($liste, $behalten) as $alt) @unlink($alt);
    }
    return ['art' => $voll ? 'voll' : 'neu', 'datei' => basename($tar), 'dateien' => count($dateien), 'kb' => (int)ceil(filesize($tar) / 1024)];
}
