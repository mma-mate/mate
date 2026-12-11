# Datenraum – Server-Teil (Grundgerüst, 11. 12. 2026, noch NICHT am Dev)

- `src/datenraum.php` → am Server `src/datenraum.php` (neu)
- `src/routen/datenraum.php` → am Server `src/routen/datenraum.php` (neu, wird über glob geladen)
- `server-datenraum.json` → Ersetzungen in `src/bereiche.php` (Bereich „datenraum“, ohne Einstellung nur Direktion, Verwaltung, Admins)
- Tabellen `dr_*` legt der Server beim ersten Aufruf selbst an (Merker `datenraum_schema`), Dateien in `storage/datenraum/`.
- `cron/taeglich.php` geprüft (11. 12. 2026): räumt nur `storage/sessions` und `storage/logs` auf, `storage/datenraum` bleibt unberührt.
- Sicherung (11. 12. 2026): `src/datenraum_sicherung.php` (neu), Aufruf in `public/cron.php` nach der DB-Sicherung (`backup.php` bleibt unverändert). Wöchentlich `storage/backups/datenraum_voll_<Datum>.tar` (4 bleiben), sonst täglich `datenraum_neu_<Datum>.tar` mit den seit der Vollsicherung neuen Dateien (14 bleiben). Wiederherstellen: DB-Sicherung, dann neueste Voll- und danach neueste „neu“-Sicherung nach `storage/datenraum` entpacken. Test: `php test-sicherung.php`.
- Test lokal (SQLite, erfundene Konten): `php -S 127.0.0.1:8097 test-router.php`, dann `php test-lauf.php` → 51 Prüfungen.
