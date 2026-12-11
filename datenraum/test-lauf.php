<?php
// Integrationstest Datenraum gegen den echten Server-Code (lokal, SQLite)
const B = 'http://127.0.0.1:8097/api';
$f = 0; $o = 0;
function pr(bool $b, string $t): void { global $f, $o; if ($b) { $o++; echo "  ✓ $t\n"; } else { $f++; echo "  ✗ $t\n"; } }
function h(string $m, string $u, $body = null, ?string $wer = null, bool $multipart = false, bool $ohneCsrf = false): array {
    static $csrf = [];
    $jar = "/tmp/jar-$wer"; $c = curl_init(B . $u); $hd = [];
    if ($wer && $m !== 'GET' && !$ohneCsrf) $hd[] = 'X-CSRF-Token: ' . ($csrf[$wer] ?? '');
    if ($body !== null) { if ($multipart) curl_setopt($c, CURLOPT_POSTFIELDS, $body); else { $hd[] = 'Content-Type: application/json'; curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body)); } }
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $hd, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar]);
    $t = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
    $j = json_decode((string)$t, true);
    if (is_array($j) && isset($j['csrf'])) $csrf[$wer] = $j['csrf'];
    return ['c' => $code, 'j' => $j, 't' => $t];
}
function login(string $wer, string $mail): void { @unlink("/tmp/jar-$wer"); h('GET', '/ich', null, $wer); $r = h('POST', '/login', ['kennung' => $mail, 'passwort' => 'Test-Passwort-2026'], $wer); pr($r['c'] === 200, "Login $wer"); }
login('admin', 'anna.admin@demo.mate.test'); login('dir', 'doris.direktion@demo.mate.test'); login('verw', 'vera.verwaltung@demo.mate.test');
login('leit', 'lena.leitung@demo.mate.test'); login('mitg', 'max.mitglied@demo.mate.test'); login('lk', 'lukas.lehrer@demo.mate.test'); login('kind', 'mia.kind@demo.mate.test');

echo "Zugang\n";
pr(h('GET', '/datenraum', null, 'kind')['c'] === 403, 'Kind: kein Zugang');
pr(h('GET', '/datenraum', null, 'lk')['c'] === 403, 'Lehrkraft ohne Freischaltung: kein Zugang');
$r = h('GET', '/datenraum', null, 'admin'); pr($r['c'] === 200 && $r['j']['uebernahme'] === true, 'Admin: Zugang, Übernahme-Modus an');
pr(h('GET', '/datenraum', null, 'dir')['c'] === 200 && h('GET', '/datenraum', null, 'verw')['c'] === 200, 'Direktion und Verwaltung: Zugang');
pr(h('POST', '/datenraum/raum', ['name' => 'X'], 'admin', false, true)['c'] === 403, 'Ohne CSRF abgelehnt');

echo "Freischalten für alle\n";
$db = new PDO('sqlite:/home/user/srv/mate-dev/storage/test.sqlite');
$db->exec("INSERT INTO einstellungen VALUES ('bereiche', '" . json_encode(['datenraum' => ['alle' => true, 'rollen' => [], 'konten' => []]]) . "')");
pr(h('GET', '/datenraum', null, 'lk')['c'] === 200, 'Lehrkraft: jetzt Zugang');
pr(h('GET', '/datenraum', null, 'kind')['c'] === 403, 'Kind: weiter kein Zugang');

echo "Räume\n";
pr(h('POST', '/datenraum/raum', ['name' => 'Arbeitsgruppen'], 'verw')['c'] === 403, 'Verwaltung legt keinen Bereich an');
$ag = h('POST', '/datenraum/raum', ['name' => 'Arbeitsgruppen'], 'dir')['j']['id'] ?? null; pr((bool)$ag, 'Direktion legt Bereich an');
$fb = h('POST', '/datenraum/raum', ['name' => 'Fachbereiche'], 'admin')['j']['id'] ?? null;
$bo = h('POST', '/datenraum/raum', ['eltern' => $ag, 'name' => 'Berufsorientierung', 'haupt' => 'uleitung001', 'mitglieder' => ['umitglied01']], 'verw')['j']['id'] ?? null; pr((bool)$bo, 'Verwaltung legt Raum mit Leitung und Mitglied an');
pr(h('POST', '/datenraum/raum', ['eltern' => $ag, 'name' => 'Y'], 'leit')['c'] === 403, 'Lehrkraft legt keinen Raum an');
$rr = h('POST', '/datenraum/raum', ['eltern' => $bo, 'name' => 'Praktikum'], 'leit'); echo json_encode($rr), "\n"; $ur = $rr['j']['id'] ?? null; pr((bool)$ur, 'Raumleitung legt Unterraum an');
pr(h('POST', '/datenraum/raum', ['eltern' => $bo, 'name' => 'Z'], 'mitg')['c'] === 403, 'Mitglied legt keinen Unterraum an');
pr(h('POST', '/datenraum/raum', ['eltern' => $ur, 'name' => 'Ebene 4'], 'admin')['c'] === 400, 'Keine vierte Ebene');
$m = h('POST', '/datenraum/raum', ['eltern' => $fb, 'name' => 'Mathematik', 'quelle' => 'fach:Mathematik', 'haupt' => 'uleitung001'], 'verw')['j']['id'] ?? null; pr((bool)$m, 'Stundenplan-Raum angelegt');
pr(h('POST', "/datenraum/raum/$m/mitglieder", ['dazu' => ['ulehrer0001']], 'leit')['c'] === 403, 'Raumleitung ändert Stundenplan-Raum nicht');
pr(h('POST', "/datenraum/raum/$m/mitglieder", ['dazu' => ['ulehrer0001']], 'verw')['c'] === 200, 'Verwaltung trägt Ausnahme ein');
pr(h('POST', "/datenraum/raum/$bo/mitglieder", ['dazu' => ['ulehrer0001'], 'weg' => ['ulehrer0001']], 'leit')['c'] === 200, 'Raumleitung ändert Mitglieder im AG-Raum');
$d = h('GET', '/datenraum', null, 'admin')['j'];
$mr = array_values(array_filter($d['raeume'], fn($r) => $r['id'] === $m))[0];
pr($mr['mitglieder'][0]['art'] === 'ausnahme_dazu', 'Ausnahme ist markiert');

echo "Hochladen\n";
$pdf = '/tmp/dr-test.pdf'; file_put_contents($pdf, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");
$html = '/tmp/dr-test.html'; file_put_contents($html, '<html><script>alert(1)</script></html>');
pr(h('POST', '/datenraum/hochladen', ['raum' => $bo, 'dateien[0]' => new CURLFile($pdf, 'application/pdf', 'Ablauf Praktikum.pdf')], 'lk', true)['c'] === 403, 'Lehrkraft ohne Mitgliedschaft lädt nicht hoch');
pr(h('POST', '/datenraum/hochladen', ['raum' => $ag, 'dateien[0]' => new CURLFile($pdf, 'application/pdf', 'x.pdf')], 'dir', true)['c'] === 400, 'Nicht direkt in den Bereich');
pr(h('POST', '/datenraum/hochladen', ['raum' => $bo, 'dateien[0]' => new CURLFile($html, 'text/html', 'boese.html')], 'mitg', true)['c'] === 415, 'HTML wird abgelehnt');
$r = h('POST', '/datenraum/hochladen', ['raum' => $bo, 'dateien[0]' => new CURLFile($pdf, 'application/pdf', 'Ablauf Praktikum.pdf'), 'suchtext[0]' => 'Praktikum Ablauf Betrieb'], 'mitg', true);
$e = $r['j']['eintraege'][0]['id'] ?? null; pr($r['c'] === 200 && $e, 'Mitglied lädt PDF hoch');
pr(h('POST', '/datenraum/hochladen', ['raum' => $ur, 'dateien[0]' => new CURLFile($pdf, 'application/pdf', 'Liste.pdf')], 'mitg', true)['c'] === 200, 'Mitglied des Raums schreibt im Unterraum');
$d = h('GET', '/datenraum', null, 'lk')['j'];
$x = array_values(array_filter($d['eintraege'], fn($y) => $y['id'] === $e))[0];
pr($x['titel'] === 'Ablauf Praktikum' && $x['uebernommen'] === true, 'Titel ohne Endung, als übernommen markiert');
$dl = h('GET', '/datenraum/datei/' . $x['datei']['v'], null, 'lk'); pr($dl['c'] === 200 && $dl['t'] === file_get_contents($pdf), 'Lehrkraft lädt die Datei herunter');
pr(h('GET', '/datenraum/datei/' . $x['datei']['v'], null, 'kind')['c'] === 403, 'Kind bekommt die Datei nicht');
$r = h('POST', '/datenraum/hochladen', ['eintrag' => $e, 'dateien[0]' => new CURLFile($pdf, 'application/pdf', 'Ablauf neu.pdf')], 'leit', true);
pr(($r['j']['eintraege'][0]['version'] ?? 0) === 2, 'Raumleitung lädt Version 2 hoch');
$v = h('GET', "/datenraum/eintrag/$e", null, 'lk')['j']; pr(count($v['versionen']) === 2 && count($v['verlauf']) >= 2, 'Versionen und Verlauf sichtbar');

echo "Umbenennen, Archiv, Papierkorb\n";
pr(h('POST', "/datenraum/eintrag/$e", ['titel' => 'Praktikum: Ablauf'], 'lk')['c'] === 403, 'Lehrkraft benennt nicht um');
pr(h('POST', "/datenraum/eintrag/$e", ['titel' => 'Praktikum: Ablauf'], 'mitg')['c'] === 200, 'Mitglied benennt um');
pr(h('POST', "/datenraum/raum/$bo/loeschen", null, 'verw')['c'] === 409, 'Raum mit Unterlagen nicht löschbar');
pr(h('POST', "/datenraum/eintrag/$e", ['status' => 'papierkorb'], 'mitg')['c'] === 200, 'Mitglied legt in den Papierkorb');
$d = h('GET', '/datenraum', null, 'lk')['j']; pr(!in_array($e, array_column($d['eintraege'], 'id'), true), 'Lehrkraft sieht den Papierkorb nicht');
$d = h('GET', '/datenraum', null, 'mitg')['j']; pr(in_array($e, array_column($d['eintraege'], 'id'), true), 'Mitglied sieht den Papierkorb');
pr(h('POST', "/datenraum/eintrag/$e/endgueltig", null, 'mitg')['c'] === 403, 'Mitglied löscht nicht endgültig');
pr(h('POST', "/datenraum/eintrag/$e/endgueltig", null, 'admin')['c'] === 200, 'Admin löscht endgültig');
pr(count(glob('/home/user/srv/mate-dev/storage/datenraum/*')) === 1, 'Dateien der gelöschten Unterlage sind weg');
$db->exec("INSERT INTO dr_kenntnis VALUES ('kx', (SELECT id FROM dr_eintraege LIMIT 1), 1, 'udirekt0001', NULL, NULL, '2026-12-11')");
$e2 = $db->query('SELECT id FROM dr_eintraege LIMIT 1')->fetchColumn();
pr(h('POST', "/datenraum/eintrag/$e2", ['status' => 'papierkorb'], 'mitg')['c'] === 409, 'Mit Kenntnisnahme kein Papierkorb');
pr(h('POST', "/datenraum/eintrag/$e2", ['status' => 'archiv'], 'mitg')['c'] === 200, 'Mit Kenntnisnahme archivierbar');
$leer = h('POST', '/datenraum/raum', ['eltern' => $bo, 'name' => 'Leer'], 'leit')['j']['id'];
pr(h('POST', "/datenraum/raum/$leer/loeschen", null, 'leit')['c'] === 200, 'Leerer Unterraum löschbar');
pr(h('POST', "/datenraum/eintrag/$e2/gelesen", ['spaeter' => true], 'lk')['c'] === 200, 'Später lesen');
pr(h('POST', '/datenraum/uebernahme', ['an' => false], 'verw')['c'] === 403 && h('POST', '/datenraum/uebernahme', ['an' => false], 'dir')['c'] === 200, 'Übernahme-Modus nur Direktion');
$prot = (int)$db->query('SELECT COUNT(*) FROM dr_protokoll')->fetchColumn(); pr($prot >= 15, "Protokoll hat $prot Einträge");
echo "\n$o ok, $f Fehler\n"; exit($f ? 1 : 0);
