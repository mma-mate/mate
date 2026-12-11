<?php
// Minimale Test-DB (nur die Tabellen, die der Datenraum braucht) mit erfundenen Konten
define('MATE_TEST', true);
require '/home/user/srv/mate-dev/src/bootstrap.php';
@mkdir(storage(), 0777, true);
foreach ([
 "CREATE TABLE einstellungen (schluessel VARCHAR(60) PRIMARY KEY, wert TEXT)",
 "CREATE TABLE benutzer (id VARCHAR(20) PRIMARY KEY, vorname TEXT, nachname TEXT, mail TEXT, rolle TEXT, ist_admin INT, klasse_id TEXT, aktiv INT, pw_hash TEXT, pw_status TEXT, pw_geaendert TEXT, erstellt TEXT, geaendert TEXT, letzter_login TEXT, abgang TEXT, extra TEXT)",
 "CREATE TABLE login_versuche (id INTEGER PRIMARY KEY AUTOINCREMENT, kennung TEXT, ip_hash TEXT, erfolg INT, zeit TEXT)",
 "CREATE TABLE protokoll (id INTEGER PRIMARY KEY AUTOINCREMENT, benutzer_id TEXT, aktion TEXT, ziel TEXT, details TEXT, zeit TEXT)",
 "CREATE TABLE klassenadmins (klasse_id TEXT, benutzer_id TEXT, ist_kv INT)",
 "CREATE TABLE klassen (id TEXT PRIMARY KEY, name TEXT, stufe TEXT, sortierung INT, aktiv INT)",
 "CREATE TABLE kurs_lehrer (kurs_id TEXT, benutzer_id TEXT)",
 "CREATE TABLE kurs_schueler (kurs_id TEXT, benutzer_id TEXT)",
] as $s) db()->exec($s);
$pw = password_hash('Test-Passwort-2026', PASSWORD_DEFAULT);
$k = [['uadmin00001','Anna','Admin',1,null],['udirekt0001','Doris','Direktion',0,['dir']],['uverwal0001','Vera','Verwaltung',0,['verw']],
      ['uleitung001','Lena','Leitung',0,['lk']],['umitglied01','Max','Mitglied',0,['lk']],['ulehrer0001','Lukas','Lehrer',0,['lk']]];
foreach ($k as [$id,$vn,$nn,$adm,$fn]) einfuegen('benutzer', ['id'=>$id,'vorname'=>$vn,'nachname'=>$nn,'mail'=>strtolower("$vn.$nn@demo.mate.test"),'rolle'=>'l','ist_admin'=>$adm,'klasse_id'=>null,'aktiv'=>1,'pw_hash'=>$pw,'pw_status'=>'eigen','pw_geaendert'=>jetzt(),'erstellt'=>jetzt(),'geaendert'=>jetzt(),'extra'=>$fn?json_encode(['fn'=>$fn]):null]);
einfuegen('benutzer', ['id'=>'ukind000001','vorname'=>'Mia','nachname'=>'Kind','mail'=>'mia.kind@demo.mate.test','rolle'=>'s','ist_admin'=>0,'klasse_id'=>null,'aktiv'=>1,'pw_hash'=>$pw,'pw_status'=>'eigen','pw_geaendert'=>jetzt(),'erstellt'=>jetzt(),'geaendert'=>jetzt(),'extra'=>null]);
echo "ok\n";
