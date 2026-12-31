#!/usr/bin/env python3
"""Prüft index.html gegen BAUSTEINE.md. Vor jedem Commit laufen lassen:
    python3 werkzeuge/bausteine-pruefen.py
Endet mit Fehler, sobald eine Stelle ohne Baustein dazukommt."""
import re, sys, pathlib

hier = pathlib.Path(__file__).resolve().parent.parent
haupt = hier / "index.html"
# ohne Angabe: die App und, falls daneben ausgecheckt, das Skript vom Server
dateien = [pathlib.Path(x) for x in sys.argv[1:]] or [d for d in (haupt, hier.parent / "mate-server/public/mate-server.js") if d.exists()]


def ohne_kommentare(t):
    """Kommentare zählen nicht (Länge bleibt, damit die Zeilennummern stimmen)"""
    return re.sub(r"(?<![\w\"'=/])/\*.*?\*/", lambda m: re.sub(r"[^\n]", " ", m[0]), t, flags=re.S)


# (Name, Muster, erlaubte Anzahl = der Baustein selbst oder eine begründete Ausnahme, was stattdessen)
REGELN = [
    ("Feste Formatierung style=\"…\"", r"style=\\?[\"'][^\"'$]*[\"']", 0, "Hilfsklasse u-… oder Baustein"),
    ("Berechnete Formatierung style=\"${…}\"", r"style=[\"'][^\"']*\$", 13, "nur für berechnete Werte wie Balkenlänge oder Kursfarbe"),
    ("Fester Teil in berechneter Formatierung", r"style=\\?[\"'](?=(?:[^\"'$]|\$\{[^}]*\})*\$\{)(?:(?:[^\"'$;]|\$\{[^}]*\})*;)*\s*[a-z-]+\s*:[^\"'$;]+[;\"']", 0, "feste Eigenschaften in eine Klasse, nur Berechnetes in style"),
    ("Feste Formatierung im Skript", r"\.style\.(?:margin|padding|color|background|font|gap|border)\w*\s*=\s*[\"'`][^\"'`$]+[\"'`]", 0, "Hilfsklasse u-…"),
    ("Formatierung im Skript über cssText oder setAttribute", r"\.style\.cssText|setAttribute\(\s*[\"'`]style|\.style\.setProperty\(\s*[\"'`](?!--)", 1, "Hilfsklasse u-…"),
    ("Feste Formatierung ohne Anführungszeichen", r"<[a-z][^<>]*\sstyle=[a-z-]+:", 0, "Hilfsklasse u-…"),
    ("Überschrift über Kästen von Hand", r'<h2 class="gruppe"', 1, "gruppe()"),
    ("Kastenkopf von Hand", r"<header[^>`]*><h2", 1, "kastenKopf()"),
    ("Kastenkopf zum Aufklappen von Hand", r"<summary[^>`]*><h2", 3, "klappKopf()"),
    ("Seitenkopf von Hand", r'<div class="head[ "$]', 1, "seitenKopf()"),
    ("„Weitere Einstellungen“ von Hand", r"<b>Weitere (?:Einstellungen|Angaben)</b>", 1, "weitere()"),
    ("Abschnitt im Formular von Hand", r'<h2 class="zwischen"', 1, "zwischen()"),
    ("Umschalter von Hand", r'<div class="umsch[ "$]', 1, "umschalter()"),
    ("Abbrechen im Fenster von Hand", r"data-close-btn>Abbrechen<", 1, "ABBRECHEN"),
    ("Schließen im Fenster von Hand", r'class="btn ghost"[^>]*data-close-btn>Schließen<', 1, "SCHLIESSEN"),
    ("Feld „Sichtbar ab“ von Hand", r">Sichtbar ab<", 1, "sichtbarFeld()"),
    ("Feld „Sichtbar bis“ von Hand", r">Sichtbar bis<", 1, "sichtbarBis()"),
    ("„(optional)“ am Feld", r"\((?:optional|freiwillig)\)[^<\n]{0,20}</label>|\((?:optional|freiwillig)\)<", 0, "nur Pflichtfelder bekommen den Stern"),
    ("„Zurück“ ohne Ziel", r"← Zurück<", 0, "← und Name der Seite"),
    ("„Änderungen speichern“", r">Änderungen speichern<", 0, "Speichern"),
    ("SuS im Text", r"\bSuS\b(?!-Doku)", 0, "Kinder oder Schüler·innen"),
    ("Co-KV im Text", r"\bCo-KV\b", 3, "Co-Klassenvorstand"),
]
# Aktionsnamen (data-act), die nur so aussehen wie Hilfsklassen
ERLAUBTE_NAMEN = {"u-edit", "u-import", "u-kopie", "u-runter", "u-weg", "u-weg-ok"}

fehler = 0
for datei in dateien:
    o = ohne_kommentare(datei.read_text(encoding="utf8"))
    app = datei.name == "index.html"
    for name, muster, erlaubt, statt in REGELN:
        if not app:
            erlaubt = 0  # die Bausteine selbst stehen nur in index.html
        z = [o.count("\n", 0, m.start()) + 1 for m in re.finditer(muster, o)]
        if len(z) > erlaubt:
            fehler += 1
            print(f"FEHLT  {datei.name}, {name}: {len(z)} statt höchstens {erlaubt}. Verwende: {statt}. Zeilen: {', '.join(map(str, z[:60]))}")
        elif len(z) < erlaubt:
            print(f"Hinweis  {name}: nur noch {len(z)}, erlaubte Anzahl von {erlaubt} auf {len(z)} senken.")
    # Jede verwendete Hilfsklasse muss es geben
    stil = haupt.read_text(encoding="utf8").split("</style>")
    da = set(re.findall(r"\.(u-[a-z0-9-]+)", "".join(stil[:-1])))
    benutzt = {k for m in re.finditer(r"class=[\"'][^<>]*?[\"']|[\"' ](?:u-[a-z0-9-]+ ?)+[\"']", o) for k in re.findall(r"(?<![\w-])u-[a-z0-9-]*[a-z0-9]", m[0])}
    unbekannt = sorted(k for k in benutzt - da if k not in ERLAUBTE_NAMEN)
    if unbekannt:
        fehler += 1
        print(f"FEHLT  {datei.name}, Hilfsklassen ohne Regel im CSS: {', '.join(unbekannt)}")
print(f"Alles aus Bausteinen gebaut ({', '.join(d.name for d in dateien)})." if not fehler else f"{fehler} Regeln verletzt.")
sys.exit(1 if fehler else 0)
