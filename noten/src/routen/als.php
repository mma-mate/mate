<?php
declare(strict_types=1);

// ---------------------------------------------------------------
// „Als Konto ansehen“ (Christian, 8. 12. 2026): MATE so sehen, wie ein anderes Konto es sieht, ohne Passwort.
// Testversion (env ≠ prod): alle Admins, Änderungen erlaubt (zum Testen).
// Echtsystem: nur Konten, die in der Server-Konfiguration unter "als_ansehen" stehen (Entwickler),
//   und nur ansehen – api.php blockiert jede Änderung, solange ein fremdes Konto aktiv ist.
//   Ohne diesen Eintrag gibt es die Funktion im Echtsystem nicht.
// Jeder Wechsel steht im Protokoll.
// ---------------------------------------------------------------

function als_darf(array $von): bool
{
    if (!(int)$von['aktiv']) return false;
    if (ist_dev()) return ist_admin($von);
    $liste = cfg('als_ansehen', []);
    return is_array($liste) && in_array($von['id'], $liste, true);
}

route('POST', '/als', function () {
    $ich = anmeldung_noetig();
    $von = q_eins('SELECT * FROM benutzer WHERE id = ?', [$_SESSION['als_von'] ?? $ich['id']]);
    if (!$von || !als_darf($von)) fehler(403, 'Diese Funktion ist für dich nicht freigeschaltet.');
    $ziel = q_eins('SELECT * FROM benutzer WHERE id = ? AND aktiv = 1', [(string)(eingabe()['id'] ?? '')]);
    if (!$ziel) fehler(404, 'Dieses Konto gibt es nicht oder es ist deaktiviert.');
    if ($ziel['id'] === $von['id']) { als_beenden($von); return ['ok' => true]; }
    $_SESSION['als_von'] = $von['id'];
    $_SESSION['benutzer_id'] = $ziel['id'];
    $_SESSION['pw_stand'] = substr(hash('sha256', $ziel['pw_hash']), 0, 16);
    protokoll('als_ansehen', $ziel['id'], ist_dev() ? 'testversion' : 'nur ansehen', $von['id']);
    return ['ok' => true];
});

route('POST', '/als/zurueck', function () {
    $von = isset($_SESSION['als_von']) ? q_eins('SELECT * FROM benutzer WHERE id = ? AND aktiv = 1', [$_SESSION['als_von']]) : null;
    if (!$von) fehler(400, 'Du siehst gerade kein anderes Konto an.');
    als_beenden($von);
    return ['ok' => true];
});

function als_beenden(array $von): void
{
    $ziel = $_SESSION['benutzer_id'] ?? null;
    unset($_SESSION['als_von']);
    $_SESSION['benutzer_id'] = $von['id'];
    $_SESSION['pw_stand'] = substr(hash('sha256', $von['pw_hash']), 0, 16);
    protokoll('als_ansehen_ende', $ziel, null, $von['id']);
}

/** Für /api/sync: Hinweis „du siehst als …“, ob der Knopf erscheint, ob nur angesehen wird */
function als_info(array $b): array
{
    $von = $_SESSION['als_von'] ?? null;
    if ($von === null) return als_darf($b) ? ['alsDarf' => true] : [];
    $v = q_eins('SELECT vorname, nachname FROM benutzer WHERE id = ?', [$von]);
    return ['alsDarf' => true, 'alsVon' => $v ? $v['vorname'] . ' ' . $v['nachname'] : '', 'alsNurAnsehen' => !ist_dev()];
}
