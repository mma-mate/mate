<?php
// Test der Datenraum-Sicherung ohne Server (erfundene Dateien in /tmp/drt)
$GLOBALS['cfg']=['storage_dir'=>'/tmp/drt/storage'];
function cfg($k,$d=null){return $GLOBALS['cfg'][$k]??$d;}
function storage(string $sub=''):string{$p=rtrim(cfg('storage_dir'),'/').($sub?'/'.$sub:'');if(!is_dir($p))@mkdir($p,0750,true);return $p;}
require '/home/user/mate-deploy/datenraum/src/datenraum_sicherung.php';
var_dump(datenraum_sichern()); // kein Ordner -> null
@mkdir('/tmp/drt/storage/datenraum',0750,true);
file_put_contents('/tmp/drt/storage/datenraum/a1',str_repeat('A',5000));file_put_contents('/tmp/drt/storage/datenraum/b2','BBB');
print_r(datenraum_sichern()); // voll
print_r(datenraum_sichern()); // neu mit Überlappung (2)
foreach(glob('/tmp/drt/storage/backups/datenraum_voll_*') as $f) touch($f,time()-5*86400);
touch('/tmp/drt/storage/datenraum/a1',time()-6*86400);touch('/tmp/drt/storage/datenraum/b2',time()-6*86400);
file_put_contents('/tmp/drt/storage/datenraum/c3','CCC');
print_r(datenraum_sichern()); // neu: nur c3
foreach(glob('/tmp/drt/storage/backups/datenraum_voll_*') as $f) touch($f,time()-8*86400);
print_r(datenraum_sichern()); // wieder voll
$p=new PharData(glob('/tmp/drt/storage/backups/datenraum_voll_*')[0]);foreach(new RecursiveIteratorIterator($p) as $f)echo $f->getFilename(),' ';echo "\n";
print_r(array_map('basename',glob('/tmp/drt/storage/backups/*')));
