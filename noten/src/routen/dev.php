<?php
declare(strict_types=1);

// ---------------------------------------------------------------
// Nur Testversion (Christian, 8. 12. 2026): Admins sehen MATE als ein anderes Konto, ohne Passwort.
// Im Echtsystem (env = prod) gibt es diese Routen nicht. Jeder Wechsel steht im Protokoll.
// ---------------------------------------------------------------

if (ist_dev()) {
    route('POST', '/dev/als', function () {
        $ich = anmeldung_noetig();
        $vonId = $_SESSION['als_von'] ?? $ich['id'];
        $von = q_eins('SELECT * FROM benutzer WHERE id = ? AND aktiv = 1', [$vonId]);
        if (!$von || !ist_admin($von)) fehler(403, 'Nur Admins können ein anderes Konto ansehen.');
        $ziel = q_eins('SELECT * FROM benutzer WHERE id = ? AND aktiv = 1', [(string)(eingabe()['id'] ?? '')]);
        if (!$ziel) fehler(404, 'Dieses Konto gibt es nicht oder es ist deaktiviert.');
        if ($ziel['id'] === $von['id']) { dev_als_beenden($von); return ['ok' => true]; }
        $_SESSION['als_von'] = $von['id'];
        $_SESSION['benutzer_id'] = $ziel['id'];
        $_SESSION['pw_stand'] = substr(hash('sha256', $ziel['pw_hash']), 0, 16);
        protokoll('dev_als', $ziel['id'], null, $von['id']);
        return ['ok' => true];
    });

    route('POST', '/dev/zurueck', function () {
        $von = isset($_SESSION['als_von']) ? q_eins('SELECT * FROM benutzer WHERE id = ? AND aktiv = 1', [$_SESSION['als_von']]) : null;
        if (!$von) fehler(400, 'Du siehst gerade kein anderes Konto an.');
        dev_als_beenden($von);
        return ['ok' => true];
    });
}

function dev_als_beenden(array $von): void
{
    unset($_SESSION['als_von']);
    $_SESSION['benutzer_id'] = $von['id'];
    $_SESSION['pw_stand'] = substr(hash('sha256', $von['pw_hash']), 0, 16);
    protokoll('dev_als_ende', null, null, $von['id']);
}

/** Für /api/sync: Hinweis „du siehst als …“ und ob der Knopf erscheint */
function dev_als_info(array $b): array
{
    if (!ist_dev()) return [];
    $von = $_SESSION['als_von'] ?? null;
    $out = ['devAls' => $von !== null || ist_admin($b)];
    if ($von !== null) {
        $v = q_eins('SELECT vorname, nachname FROM benutzer WHERE id = ?', [$von]);
        $out['alsVon'] = $v ? $v['vorname'] . ' ' . $v['nachname'] : '';
    }
    return $out;
}
