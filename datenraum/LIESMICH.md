# Datenraum – Server-Teil (Grundgerüst, 11. 12. 2026, noch NICHT am Dev)

- `src/datenraum.php` → am Server `src/datenraum.php` (neu)
- `src/routen/datenraum.php` → am Server `src/routen/datenraum.php` (neu, wird über glob geladen)
- `server-datenraum.json` → Ersetzungen in `src/bereiche.php` (Bereich „datenraum“, ohne Einstellung nur Direktion, Verwaltung, Admins)
- Tabellen `dr_*` legt der Server beim ersten Aufruf selbst an (Merker `datenraum_schema`), Dateien in `storage/datenraum/`.
- Vor dem Dev: `cron/taeglich.php` am Server prüfen (räumt es `storage/` auf?), Sicherung `backup.php` um `storage/datenraum` ergänzen.
- Test lokal (SQLite, erfundene Konten): `php -S 127.0.0.1:8097 test-router.php`, dann `php test-lauf.php` → 51 Prüfungen.
