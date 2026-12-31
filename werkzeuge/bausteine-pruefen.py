#!/usr/bin/env python3
"""Prüft index.html gegen BAUSTEINE.md. Vor jedem Commit laufen lassen:
    python3 werkzeuge/bausteine-pruefen.py
Endet mit Fehler, sobald eine Stelle ohne Baustein dazukommt."""
import re, sys, pathlib

datei = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else pathlib.Path(__file__).parent.parent / "index.html"
s = datei.read_text(encoding="utf8")
# Kommentare zählen nicht (Länge bleibt, damit die Zeilennummern stimmen)
o = re.sub(r"(?m)/\*.*?\*/", lambda m: re.sub(r"[^\n]", " ", m[0]), s, flags=re.S)

# (Name, Muster, erlaubte Anzahl = der Baustein selbst oder eine begründete Ausnahme, was stattdessen)
REGELN = [
    ("Eigene Formatierung style=\"…\"", r'style="', 106, "Hilfsklasse u-… oder Baustein"),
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
fehler = 0
for name, muster, erlaubt, statt in REGELN:
    z = [o.count("\n", 0, m.start()) + 1 for m in re.finditer(muster, o)]
    if len(z) > erlaubt:
        fehler += 1
        print(f"FEHLT  {name}: {len(z)} statt höchstens {erlaubt}. Verwende: {statt}. Zeilen: {', '.join(map(str, z[:60]))}")
    elif len(z) < erlaubt:
        print(f"Hinweis  {name}: nur noch {len(z)}, erlaubte Anzahl von {erlaubt} auf {len(z)} senken.")
print("Alles aus Bausteinen gebaut." if not fehler else f"{fehler} Regeln verletzt.")
sys.exit(1 if fehler else 0)
