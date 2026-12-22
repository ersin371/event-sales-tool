# Event-Angebot

WordPress-Plugin: Der Verkäufer stellt am iPad mit dem Kunden ein Event zusammen, der Preis wird sofort berechnet, und das Angebot lässt sich als PDF sichern.

**Netto = Grundpreis + Preise pro Person × Personenanzahl + Pauschalen. Brutto = Netto + MwSt. je Steuersatz.**

Steuersatz und Berechnung (pro Person oder pauschal) werden pro Kategorie eingestellt, alle Preise netto.

## Installieren

1. Unter „Releases“ die Datei `event-angebot.zip` herunterladen.
2. In WordPress: Plugins → Plugin hinzufügen → Plugin hochladen → aktivieren.
3. Event-Angebote → Preise: eigene Preise eintragen und speichern.
4. Event-Angebote → Einstellungen: Logo, Farbe, Firmendaten und Texte eintragen.
5. Benutzer → Benutzer hinzufügen: Verkäufer mit der Rolle „Event-Verkäufer“ anlegen.

## Am iPad

`https://deine-domain.de/event-angebot/` in Safari öffnen, anmelden, dann Teilen → Zum Home-Bildschirm.

## Google Kalender

Unter Einstellungen die „Privatadresse im iCal-Format“ des Event-Kalenders eintragen. Das Tool zeigt dann beim Datum, ob der Tag frei ist, und warnt bei belegten Tagen. Es liest nur und schreibt nichts in den Kalender.

## Test-Link

Unter Einstellungen, ganz unten: ein befristeter Link zum Ausprobieren ohne Anmeldung. Tester sehen die Preise, gespeichert wird nichts, und PDFs sind als ungültig gekennzeichnet.

## Neue Version veröffentlichen

1. Änderung machen und in `event-angebot/event-angebot.php` beide Versionsnummern erhöhen (`Version:` und `const VERSION`).
2. Auf `main` pushen. GitHub packt das Plugin und legt ein Release an.
3. WordPress zeigt das Update unter Dashboard → Aktualisierungen.

Ist das Repository privat, braucht WordPress einen Token: auf GitHub einen „Fine-grained token“ nur für dieses Repository mit Leserecht auf „Contents“ anlegen und unter Event-Angebote → Einstellungen eintragen.

Preise, Einstellungen und Angebote liegen in WordPress, nicht auf GitHub. Updates ändern sie nicht.

## Fremdbestandteile

tFPDF (LGPL, leicht angepasst) in `event-angebot/lib/tfpdf`, Source Sans 3 (SIL Open Font License) in `event-angebot/assets/fonts`.
