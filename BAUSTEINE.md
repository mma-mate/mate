# Bausteine für Seiten, Kästen und Formulare

Jede Seite wird aus diesen Bausteinen gebaut, nie frei im Code der Seite. Eine Abweichung gibt es nur, wenn kein Baustein passt; dann zuerst überlegen, ob der Baustein erweitert werden soll. Alle stehen in `index.html` vor `function render()`, wenn nichts anderes dabeisteht.

Vor jedem Commit: `python3 werkzeuge/bausteine-pruefen.py`. Meldet jede Stelle, die ohne Baustein dazugekommen ist. Die erlaubten Anzahlen dort nur senken, nie ohne Grund erhöhen.
Danach: `node werkzeuge/abstaende-pruefen.js`. Misst auf allen Seiten (Kinder, Schulteam, Admin; Handy und Computer) die Abstände zwischen den Blöcken. Es muss „Alle Abstände passen“ kommen. Neue Seiten dort in `ansichten()` eintragen.

## Seite
| Baustein | Wofür | Regel |
|---|---|---|
| `seitenKopf(titel, satz, {zur, knoepfe, bild, mehr})` | Kopf jeder Seite | Zurück-Link nennt das Ziel („← Termine“), Titel, ein Satz, Knöpfe (Handy darunter, Computer rechts). Mehr als drei Knöpfe: eigene Zeile darunter |
| `umschalter(name, [[Text, gewählt, Attribut]])` | zwischen Unterseiten wechseln | grauer Balken. Oberste Ebene einer Seite sind Reiter |
| `filterPille(...)` nach „Zeigen:“ | Liste filtern | Pillen mit „Zeigen:“ nur für Filter |
| `hSort()`, `thS()` | sortieren | immer eigenes Menü bzw. Tabellenkopf, nie Pillen |
| `nInfo(titel, text)`, `warum()`, `chint()` | aufklappbare Erklärung | Titel sagt, worum es geht |
| `SOFORT` | Einstellungen ohne Speichern-Knopf | graue Zeile oben, jede Änderung meldet „Gespeichert.“ |

## Abstände zwischen den Blöcken einer Seite
Stehen nur an einer Stelle im CSS („Abstände zwischen den Blöcken“ in `index.html`). Eigene Außenabstände eines Blocks (`u-mb…`, `margin`) gelten auf dieser Ebene nicht.

| Abstand | Wann |
|---|---|
| 24 | zwischen zwei Blöcken, auch nach Kopf und Reitern und zwischen Kästen in Spalten (`.grid2`) und Formularen |
| 16 | von Text, Filter, Umschalter, Suche oder Überschrift zum Block, zu dem sie gehören |
| 8 | zwischen zwei Texten (auch „Änderungen werden sofort gespeichert.“), nach dem Zurück-Link |
| 32 | vor einer Überschrift über mehreren Kästen |

Im Kasten beginnen Titel, Text, Zeilen, Tabellen und Knöpfe an derselben Kante: immer `var(--innen)` (Computer 18, Handy 14), nie eine eigene Zahl. Knöpfe und Felder haben zu jeder Linie mindestens 8 Abstand. Auch das misst `abstaende-pruefen.js`.

Im Fenster stehen alle Teile 16 auseinander (`.modal` macht das selbst), 8 nur zwischen Titel und Text (`u-mt-eng`). Knöpfe, Pillen und Felder stehen überall mindestens 8 auseinander, nur die Leisten zum Formatieren (Text und Datenraum-Seite) und das Klassenraster sind enger. Das misst `node werkzeuge/fenster-pruefen.js`: Es klickt auf allen Seiten die Knöpfe an und prüft jedes Fenster, auch Fenster in Fenstern, am Handy und am Computer (etwa eine Minute, auch vor jedem Commit).

## Kasten
| Baustein | Wofür | Regel |
|---|---|---|
| `kastenKopf(titel, rechts, {zahl})` | Kopf eines Kastens | Titel ohne Zahl, graue Zahl rechts, Farbe nur bei „zu tun“ oder „neu“, Knöpfe klein |
| `klappKopf(titel, rechts, {zahl})` | aufklappbarer Kasten | wie oben |
| `gruppe(titel)` | Überschrift über mehreren Kästen | nur wenn Kästen zusammengehören |
| `ul.kz-liste` | Liste aus Kürzel und Name | immer ein Eintrag pro Zeile, nie als Fließtext mit „·“; am Computer mehrere Spalten |
| `zaehler(n, farbe)`, `kopfZahl(n)` | Zahlen | 0 wird nicht gezeigt |

## Formular
| Baustein | Wofür | Regel |
|---|---|---|
| `zwischen(titel)` | Abschnitt | Reihenfolge: Für wen, Was und wann, Für die Kinder |
| `weitere(kurz, inhalt, {auf})` | Seltenes | zugeklappt am Ende, „kurz“ sagt, was eingestellt ist |
| `sichtbarFeld(kürzel, {...})`, `sichtbarBis(...)` | Sichtbarkeit für Kinder | überall dieselbe Frage: Sofort / (Später, manuell) / Ab … |
| `lkWahl()`, `kvFeld(klasse, co)` | Lehrkraft, Klassenvorstand wählen | Bezeichnung über dem Feld |
| `PFLICHT`, `pflichtMarken()`, `fehlt(feld, text)` | Pflichtfelder | Stern beim Pflichtfeld, kein „(optional)“; Fehler direkt beim Feld |
| `ABBRECHEN`, `SCHLIESSEN` | Fenster | Abschließen gefüllt, daneben Abbrechen ohne Rahmen |

Auswahl: bis etwa sechs Werte als Pillen oder Punkte, mehr als Auswahlliste. Ausnahme: mehrere gleichzeitig wählbar (z. B. Klassen).

## Knöpfe
Gefüllt ist nur der Knopf, der etwas abschließt (Speichern, Senden, Anlegen im Formular), höchstens einer je Formular. Alles andere ist weiß mit Rand. Löschen ist rot, gefüllt rot nur zum Bestätigen („Endgültig löschen“). Symbole nur Plus beim Anlegen und im Seitenkopf. Keine Pfeile in Zeilen und Knöpfen.

## Wörter
- anlegen = etwas Neues entsteht, hinzufügen = etwas Vorhandenes kommt dazu, bearbeiten → „Speichern“
- entfernen = aus einer Gruppe nehmen, die Sache bleibt
- ausblenden / wieder einblenden = bleibt gespeichert, zählt und zeigt sich nicht
- ins Archiv / wiederherstellen
- löschen = wirklich weg; deaktivieren nur bei Konten
- „Kinder“ im Fließtext, „Schüler·innen“ für Rolle, Listen und Anzahlen. Keine Abkürzungen im Text (SuS, LK, HÜ, SÜ). „Co-KV“ nur in kurzen Plaketten
- Nachname zuerst nur in Listen, die nach Namen sortiert sind

## Formatierung
Hilfsklassen `u-…` statt `style="…"`. Sie stehen am Ende des CSS in `index.html`. Abstände nur 4, 8, 12, 16 (`u-mt8`, `u-mb12`, `u-pt8`), häufig: `u-grau`, `u-klein`, `u-rot`, `u-fett`, `u-reihe`, `u-neben`, `u-stapel`, `u-linie`, `u-liste`, `u-bild`, `u-mini`, `u-blass`, `u-zahl`. `style="…"` nur für berechnete Werte (Balkenlänge, Kursfarbe, Seitenverhältnis). Größen, Farben und Ecken nur aus den Variablen in `:root`.

Die Regeln gelten auch für Code außerhalb von `index.html`, der Seiten ergänzt. Solcher Code sucht Stellen nie über Klassen oder `style`, sondern über Überschriften oder IDs. Die Prüfung nimmt weitere Dateien als Angabe an. Ändert sich `mate-server.js`, muss beim Einspielen auch die Nummer `?v=` dahinter hochgezählt werden.
