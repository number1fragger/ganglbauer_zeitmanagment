# Werkstatt-Planung · Ganglbauer Landtechnik

**Wer arbeitet wann an welchem Auftrag – und wie lange wirklich?**
Die Werkstatt-Planung ersetzt Zettel, Whiteboard und Zurufe: Aufträge werden im Kalender per
Drag & Drop eingeteilt, die Mitarbeiter erfassen ihre Arbeitszeit mit einem Klick, und der Plan
passt sich selbst an, wenn eine Arbeit länger dauert als gedacht.

![Wochenkalender mit eingeplanten Aufträgen](docs/screenshots/03-kalender-woche.jpg)

Läuft im Browser auf PC, Tablet und Handy, ohne Installation auf den Geräten.

---

## Inhalt

1. [Was die App kann](#was-die-app-kann)
2. [Wer darf was](#wer-darf-was)
3. [Erste Schritte für den Chef](#erste-schritte-für-den-chef)
4. [Anleitung: Planen (Chef und Sekretärin)](#anleitung-planen-chef-und-sekretärin)
5. [Anleitung: Arbeiten (Mitarbeiter und Lehrlinge)](#anleitung-arbeiten-mitarbeiter-und-lehrlinge)
6. [Werkstatt-Bildschirm (Übersicht-Konto)](#werkstatt-bildschirm-übersicht-konto)
7. [Was die App automatisch erledigt](#was-die-app-automatisch-erledigt)
8. [Arbeitszeiten](#arbeitszeiten)
9. [Häufige Fragen](#häufige-fragen)

---

## Was die App kann

| | Funktion | Nutzen |
| --- | --- | --- |
| 📅 | **Kalender** als Tag, Woche oder Monat, für alle oder für einzelne Mitarbeiter | Auf einen Blick sehen, wer wann frei ist |
| 🖱️ | **Drag & Drop**: einplanen, verschieben, länger oder kürzer ziehen, auch über mehrere Tage | Umplanen dauert Sekunden statt Minuten |
| 📝 | **To-do-Liste** für Aufträge ohne Termin | Nichts geht verloren, auch wenn noch kein Termin feststeht |
| 👤 | **Kunde** und **geplante Stunden** direkt am Auftrag | Jeder weiß, für wen gearbeitet wird und wie lange es dauern soll |
| ⏱️ | **Zeiterfassung** mit Starten, Pausieren und Abschließen | Echte Ist-Zeiten statt Schätzungen |
| 🔁 | **Automatisches Nachrücken**: Dauert eine Arbeit länger, wandern die folgenden Termine im Minutentakt nach hinten | Der Plan stimmt immer mit der Wirklichkeit überein |
| ⏳ | **Restzeit**: Eine angefangene, pausierte Arbeit wird nur noch mit der verbleibenden Zeit eingeplant | Keine doppelt verplanten Stunden |
| 🏖️ | **Abwesenheiten** wie Urlaub, Arzttermin oder Berufsschule | Konflikte werden sofort angezeigt |
| 👥 | **Zwei Personen pro Auftrag**: ein zweiter Arbeiter oder Lehrling arbeitet mit, jeder erfasst seine eigene Zeit | Teamarbeit wird richtig gebucht |
| 🙋 | **„Brauche Arbeit“**: Mitarbeiter melden, ab wann und bis wann sie frei sind | Leerlauf wird früh sichtbar |
| 🔔 | **Meldungen**: neue Arbeit für den Mechaniker, Zeitüberschreitung für Chef, Sekretärin und Mechaniker | Niemand übersieht etwas |
| ➕ | **Eigene Aufgabe** anlegen und gleich starten | Auch Arbeit „zwischendurch“ steht im Kalender |
| 🕒 | **Eigene Arbeitszeit** pro Mitarbeiter, z. B. Teilzeit Mo–Do bis 15:00 | Kalender, Planung und Zeiterfassung halten sich an seinen Feierabend |
| 👁️ | **Abgeschlossene ausblenden** pro Auftrag, eigener Menüpunkt **„Ausgeblendet“** zum Wiederfinden | Mehr Übersicht, nichts geht verloren |
| 📊 | **Auswertung** der Ist-Zeit je Mitarbeiter, je Tag und je Auftrag | Grundlage für Abrechnung und Kalkulation |
| 🖥️ | **Übersicht-Konto** für einen Bildschirm in der Werkstatt | Alle sehen den Plan, niemand kann ihn versehentlich ändern |
| 🌙 | Hell- und Dunkelmodus, Handy-Ansicht | Angenehm in Büro und Halle |

<table>
  <tr>
    <td><img src="docs/screenshots/02-dashboard.jpg" alt="Dashboard"><br><sub>Dashboard: wer gerade woran arbeitet</sub></td>
    <td><img src="docs/screenshots/04-auftrag.jpg" alt="Auftrag"><br><sub>Auftrag mit Kunde und geplanten Stunden</sub></td>
  </tr>
  <tr>
    <td><img src="docs/screenshots/05-mitarbeiterkalender.jpg" alt="Mitarbeiterkalender"><br><sub>Kalender eines einzelnen Mitarbeiters</sub></td>
    <td><img src="docs/screenshots/08-aufgaben.jpg" alt="Aufgaben"><br><sub>Aufgaben: offen, in Bearbeitung, abgeschlossen</sub></td>
  </tr>
</table>

---

## Wer darf was

| | Chef | Sekretärin | Arbeiter | Lehrling | Übersicht |
| --- | :---: | :---: | :---: | :---: | :---: |
| Alle Kalender und Aufgaben ansehen | ✓ | ✓ | – | – | ✓ |
| Bekommt Arbeiten zugeteilt, erfasst eigene Zeit | – | – | ✓ | ✓ | – |
| Eigene Aufgabe anlegen und starten | – | – | ✓ | ✓ | – |
| Zeit jedes Mitarbeiters starten und stoppen | ✓ | ✓ | – | – | – |
| Aufträge anlegen, einplanen, verschieben | ✓ | ✓ | – | – | – |
| Abwesenheiten eintragen | ✓ | ✓ | – | – | – |
| Auswertung | ✓ | ✓ | – | – | – |
| Benutzer anlegen, ändern, löschen | ✓ | – | – | – | – |

- **Arbeiter** und **Lehrlinge** sehen nur ihre eigenen Aufträge – auch die, bei denen sie als
  zweite Person mitarbeiten. To-dos sehen sie nur, wenn sie ihnen zugeteilt sind. **Anstempeln**
  können sie nur, was bei ihnen im Kalender eingetragen ist.
- **Chef** und **Sekretärin** planen nur und bekommen selbst keine Arbeit. Dafür starten,
  pausieren und stoppen sie die Zeit für jeden Mitarbeiter: im Auftrag, bei den Aufgaben oder im
  Dashboard mit dem Stopp-Knopf neben der laufenden Zeit. Die Zeit wird auf den zuständigen
  Mitarbeiter gebucht.
- **Übersicht** ist ein reines Anzeige-Konto. Es braucht **keinen Namen und keine Wochenstunden**,
  sondern nur Benutzername und Passwort.
- Die Rechte prüft der Server bei jeder Aktion. Wer etwas nicht darf, kann es auch über Umwege
  nicht tun.

---

## Erste Schritte für den Chef

1. **Anmelden** unter der Adresse der App, z. B. `https://planung.ganglbauer.com`, mit dem
   Chef-Zugang, den die Installation angelegt hat.
2. **Passwort ändern:** links unten auf den eigenen Namen klicken.
3. **Mitarbeiter anlegen:** *Benutzer & Rechte* → **+ Benutzer anlegen**.
   - Benutzername, z. B. `a.huber` oder `jürgen`. Umlaute (ä, ö, ü, ß) sind erlaubt, und
     Groß- oder Kleinschreibung spielt beim Anmelden keine Rolle.
   - Vorname, Nachname und Rolle angeben.
   - Wochenstunden angeben: Sie bestimmen die Auslastungsanzeige im Kalender.
   - **Andere Arbeitszeiten** (nur Arbeiter und Lehrlinge), z. B. Teilzeit: Häkchen setzen und für
     Montag bis Freitag jeweils Beginn und Feierabend eintragen oder den Tag frei lassen – etwa
     Mo–Do bis 15:00, Freitag normal. Möglich ist nur, was innerhalb der normalen Arbeitszeit liegt
     (Mo–Do 07:30–17:00, Fr 07:30–13:15). Ohne Häkchen gelten die normalen Arbeitszeiten. Kalender, Planung und Zeiterfassung richten sich danach: Seine Spalte ist ab
     15:00 grau, Termine laufen über seinen Feierabend in den nächsten Tag, die Zeit stoppt um 15:00.
     Die Mittagspause gilt wie für alle.
   - Ein Startpasswort mit mindestens 8 Zeichen vergeben und der Person mitteilen.
4. **Werkstatt-Bildschirm:** einen Benutzer mit der Rolle **Übersicht** anlegen. Benutzername und
   Passwort genügen (siehe [unten](#werkstatt-bildschirm-übersicht-konto)).
5. **Parallele Aufträge** im Kalender oben ein- oder ausschalten (siehe
   [Parallele Aufträge](#parallele-aufträge-ein-oder-aus)).
6. Den ersten Auftrag anlegen und in den Kalender ziehen. Fertig.

> Mitarbeiter, die nicht mehr im Betrieb sind, lieber **deaktivieren** als löschen. Ihre Zeiten
> bleiben dann in der Auswertung erhalten. Beim endgültigen Löschen zeigt die App vorher genau,
> was mit Aufträgen und Zeiten passiert.

---

## Anleitung: Planen (Chef und Sekretärin)

### Auftrag anlegen

**Kalender** → **Neuer Auftrag** (rechts oben).

- Pflicht ist nur der **Titel**. **Kunde** ist das erste Feld und erscheint später als Etikett am
  Auftrag.
- **Geplante Stunden**: wie lange die Arbeit voraussichtlich dauert.
- **Zuständig**: ein Mitarbeiter. **Zweite Person** (Arbeiter oder Lehrling) ist optional: Beide
  sehen den Auftrag in ihrem Kalender, bekommen eine Meldung und erfassen ihre eigene Zeit.
- **Termin**: optional. Ohne Termin landet der Auftrag in der **To-do-Liste** links.

### Einplanen und verschieben

| Ich möchte … | So geht's |
| --- | --- |
| einen Auftrag einplanen | aus der To-do-Liste auf Tag und Uhrzeit ziehen |
| einen Termin verschieben | den Termin an eine andere Stelle ziehen; die Dauer bleibt gleich |
| ihn einem anderen Mitarbeiter geben | in der Tagesansicht in dessen Spalte ziehen, oder im Auftrag „Zuständig“ ändern |
| ihn länger oder kürzer machen | am **unteren Rand** ziehen |
| ihn über **mehrere Tage** ziehen | in der Wochenansicht den unteren Rand **nach rechts** auf einen späteren Tag ziehen |
| ihn wieder ohne Termin führen | zurück auf die To-do-Liste ziehen |
| am Handy oder Tablet planen | Knopf **Einplanen** am Auftrag |

Beim Ziehen zeigt der Termin Uhrzeit und Dauer an, bei mehrtägigen auch den Wochentag. Die
Mittagspause und der Feierabend zählen nicht zur Dauer: Mo 15:00 + 4 h endet Di 09:30.
Der Kalender beginnt um 07:30 (Arbeitsbeginn); wer einen Auftrag in die Mittagspause zieht, bekommt
13:00 als Beginn. In den Feierabend und aufs Wochenende lässt er sich nicht ziehen.

**Angefangene Aufträge** (schon Zeit erfasst, aber pausiert) lassen sich ebenfalls verschieben.
Die App fragt vorher nach und zeigt, wie viel schon gearbeitet wurde. Eingeplant wird dann nur noch
die **Restzeit**: Bei 4 h geplant und 1,5 h gearbeitet bekommt der neue Termin 2,5 h. Läuft gerade
die Zeiterfassung, ist der Auftrag gesperrt.

### Kalender: alle oder ein Mitarbeiter

Oben im Kalender **„Kalender: Alle Mitarbeiter / Name“** wählen. Ein einzelner Mitarbeiter ist
übersichtlicher, wenn viel los ist.

![Parallele Aufträge](docs/screenshots/06-parallele-auftraege.jpg)

### Parallele Aufträge ein oder aus

Der Schalter **„Parallele Aufträge erlauben“** legt fest, ob ein Mitarbeiter zur selben Zeit zwei
Aufträge haben darf, z. B. weil eine Maschine nebenbei läuft.

- **Ein (Standard):** Gleichzeitige Aufträge stehen nebeneinander und gelten nicht als Fehler.
- **Aus:** Jeder kann nur eine Sache gleichzeitig machen. Überschneidet sich ein Termin, rückt der
  spätere automatisch nach hinten, und zwar unter Beachtung von Mittagspause, Feierabend,
  Wochenende und Urlaub. Beim Ausschalten zeigt die App vorher, welche Aufträge wandern würden.

### Abwesenheiten

**Kalender** → **Abwesenheit**: Person, Art (Urlaub, Arzttermin, Persönlicher Termin,
Berufsschule), ganztägig oder mit Uhrzeit. Die interne Notiz sehen nur Chef und Sekretärin. Liegt
ein Auftrag in einer Abwesenheit, wird er rot markiert. Gelöscht oder verschoben wird nichts
ungefragt.

![Abwesenheit](docs/screenshots/07-abwesenheit.jpg)

### „… braucht Arbeit“ zuteilen

Meldet ein Mitarbeiter „Brauche Arbeit“, steht das im Dashboard und im Kalender unter den
Hinweisen. **Zuteilen** öffnet die To-do-Liste: Suchen, bei einem Auftrag auf **Zuteilen**
klicken, und er wird für diesen Mitarbeiter ab dem gewünschten Zeitpunkt eingeplant. Passt nichts,
legt **Neuen Auftrag anlegen** wie gewohnt einen neuen an. Die Anfrage gilt danach als erledigt.
Ist sie gelesen und es braucht keine Zuteilung, nimmt **Entfernen** (im Kalender das ×) sie weg.
Hat der Mitarbeiter **„frei bis“** angegeben, steht dabei, bis wann und wie viele Stunden
Arbeitszeit das sind – so lässt sich ein passend großer Auftrag wählen.

### Meldungen (Glocke)

Die **Glocke** unten in der Seitenleiste (am Handy oben) zeigt neue Meldungen mit einer Zahl:

- **Neue Arbeit**: geht an den Mechaniker (und die zweite Person), sobald ihm ein Auftrag
  zugeteilt wird.
- **Zeit überschritten**: läuft eine Arbeit länger als geplant, geht einmal pro Auftrag eine
  Meldung an Chef, Sekretärin und die eingeteilten Mechaniker.

Jede Meldung zeigt oben den **Kunden**, denn Maschinen wie „Explorer“ gibt es bei mehreren Kunden.
Gelesene Meldungen lassen sich mit dem **×** einzeln oder mit **Gelesene löschen** alle auf einmal
entfernen; eine gelöschte Zeitüberschreitung kommt nicht wieder.
Neue Meldungen erscheinen auch kurz als Hinweis. Über „Am Gerät benachrichtigen“ kommen sie auch,
wenn die Seite im Hintergrund offen ist.

### Tastaturkürzel im Kalender

| Taste | Wirkung |
| --- | --- |
| ← / → | einen Tag, eine Woche oder einen Monat zurück bzw. weiter |
| T | springt auf heute |
| Entf | löscht den geöffneten Auftrag bzw. die Abwesenheit, nach Rückfrage |

### Auswertung

**Auswertung** zeigt die Ist-Zeit je Mitarbeiter, je Tag und die aufwändigsten Aufträge sowie die
Statistik der „Brauche Arbeit“-Anfragen, jeweils für Woche, Monat oder einen frei wählbaren
Zeitraum.

![Auswertung](docs/screenshots/09-auswertung.jpg)

---

## Anleitung: Arbeiten (Mitarbeiter und Lehrlinge)

Nach dem Anmelden öffnet sich **Meine Arbeiten**, die eigene Liste für heute und die nächsten Tage.

| Knopf | Was passiert |
| --- | --- |
| **Starten** | Die Zeiterfassung läuft, der Auftrag ist „in Bearbeitung“. |
| **Pausieren** | Die Zeit stoppt, z. B. für die Mittagspause, ein Ersatzteil oder Feierabend. |
| **Fortsetzen** | Die Zeit läuft weiter, alle Abschnitte werden zusammengezählt. |
| **Abschließen** | Der Auftrag ist erledigt. |
| **Brauche Arbeit** | Meldet der Planung, ab wann man frei ist: einer der nächsten Werktage oder unter „Anderer Tag“ jeder Werktag bis 12 Wochen voraus, früh oder Nachmittag. Optional **„Frei bis“**, z. B. nächste Woche Mittwoch – dann weiß die Planung, wie viel Arbeit es braucht. |
| **Eigene Aufgabe anfangen** | Titel eingeben (Stunden optional), **Jetzt starten**: die Zeit läuft und die Aufgabe steht ab jetzt im Kalender. „Nur anlegen“ legt sie ohne Termin für die Planung ab – starten kann man sie, sobald sie eingeplant ist. |
| **Zurück in To-do** | Bei einer begonnenen, pausierten Arbeit: Der Termin wird entfernt, die Arbeit steht wieder in der To-do-Liste – mit „Rest“. Wird sie neu eingeplant, wird **nur noch die Restzeit** eingeplant (4 h geplant, 1,5 h gearbeitet → 2,5 h). Die erfasste Zeit bleibt. |
| **Ausblenden** | Bei einem abgeschlossenen Auftrag (Auge-Knopf auf der Karte oder im Auftrag): Er verschwindet für alle aus Kalender, Aufgaben und „Meine Arbeiten“. Im Menü unter **„Ausgeblendet“** stehen alle ausgeblendeten Aufträge, dort lassen sie sich **wieder einblenden**. „Wieder öffnen“ blendet ebenfalls ein. |

- **Anstempeln nur laut Kalender:** Starten geht nur bei Aufträgen, die im eigenen Kalender
  eingetragen sind. Ein zugeteilter Auftrag ohne Termin zeigt „noch nicht im Kalender – Start nach
  dem Einplanen“.

- Ist man als **zweite Person** bei einem Auftrag eingeteilt, startet und pausiert man nur die
  eigene Zeit; der Kollege arbeitet unabhängig davon weiter.
- Es läuft immer nur **eine** Zeiterfassung pro Person. Wer eine andere Arbeit startet, pausiert
  die vorige automatisch.
- **Mittagspause:** Montag bis Donnerstag stoppt die Zeit um 12:00 von selbst und **läuft um 13:00
  von selbst weiter** – „Meine Arbeiten“ zeigt das an. Wer nach der Pause nicht weitermacht, tippt in
  der Pause auf **Pausiert lassen**. Wer nach der Pause selbst etwas anderes startet oder die Arbeit
  abschließt, bei dem läuft nichts zusätzlich an. Freitag wird ohne Pause durchgearbeitet.
- **Feierabend:** Die Zeit stoppt am Feierabend von selbst (Mo–Do 17:00, Fr 13:15) und wird als
  „auto. beendet“ markiert. Wer später auf Pausieren tippt, bekommt trotzdem nur bis dorthin Zeit,
  und der Termin wächst nicht in den Feierabend. Nach Feierabend und am Wochenende lässt sich keine
  Zeit starten.
- Am Handy funktioniert alles genauso.

<img src="docs/screenshots/10-handy.jpg" alt="Handy-Ansicht" width="280">

---

## Werkstatt-Bildschirm (Übersicht-Konto)

Für einen Fernseher oder PC in der Halle:

1. Als Chef unter *Benutzer & Rechte* einen Benutzer mit der Rolle **Übersicht** anlegen. Name und
   Wochenstunden entfallen, z. B. Benutzername `halle` mit einem Passwort.
2. Am Bildschirm mit diesem Konto anmelden und „Angemeldet bleiben“ anhaken.
3. Der Kalender zeigt alle Mitarbeiter und **lädt sich jede Minute selbst neu**.

Das Konto sieht Kalender, Aufgaben und Abwesenheiten (ohne interne Notizen). Es kann nichts
anlegen, verschieben, löschen oder Zeit erfassen, und es erscheint selbst nicht als Spalte im
Kalender.

---

## Was die App automatisch erledigt

### Eine Arbeit dauert länger als geplant

Läuft die Zeiterfassung über das geplante Ende hinaus, **wächst der Termin jede Minute mit**, und
die folgenden Aufträge dieses Mitarbeiters **rücken im selben Takt nach hinten**. Beispiel:

| Uhrzeit | Auftrag A (geplant 08:00–10:00, läuft noch) | Auftrag B (geplant 10:00–11:00) |
| --- | --- | --- |
| 09:59 | 08:00–10:00 | 10:00–11:00 |
| 10:00 | 08:00–10:01 | 10:01–11:01 |
| 10:07 | 08:00–10:08 | 10:08–11:08 |
| 10:08 *(pausiert)* | 08:00–10:08 | 10:08–11:08 |

- Die Mittagspause wird übersprungen: Was über 12:00 hinausgeht, läuft ab 13:00 weiter.
- Um 12:00 stoppt die laufende Zeit ohnehin von selbst (Montag bis Donnerstag).
- Am Feierabend (Mo–Do 17:00, Fr 13:15) stoppt die Zeit, und der Termin wächst nicht weiter in den
  Feierabend hinein.
- Aufträge, die **bewusst parallel** laufen, bleiben, wo sie sind.
- Andere Mitarbeiter sind nicht betroffen.

### Restzeit

Beim ersten Start merkt sich der Auftrag seine geplante Dauer. Mit jeder gearbeiteten Minute
sinkt die **Restzeit**: Bei 2 h geplant und 61 Minuten gearbeitet bleiben 59 Minuten. Sie steht
live bei jedem begonnenen Auftrag: im Kalender, bei den Aufgaben, im Auftrag (Ist-Zeit, Geplant,
Restzeit) und unter „Meine Arbeiten“, z. B. „noch 1 h 59 min“ oder rot „5 min über Plan“. Wird der
Auftrag pausiert und verschoben, wird nur noch diese Restzeit eingeplant. Ist die geplante Zeit
schon überschritten, plant die App 15 Minuten ein; der Termin wächst dann wie oben beschrieben
weiter, sobald wieder gearbeitet wird.

### Früher fertig

Wird eine Arbeit früher abgeschlossen, schlägt die App vor, die folgenden Termine nach vorne zu
ziehen. Chef oder Sekretärin wählen aus, was übernommen wird.

---

## Arbeitszeiten

| Tag | Arbeitszeit | Mittagspause |
| --- | --- | --- |
| Montag bis Donnerstag | 07:30 – 17:00 | 12:00 – 13:00 |
| Freitag | 07:30 – 13:15 | keine (durchgehend) |
| Samstag, Sonntag | arbeitsfrei | |

In der Mittagspause stoppt eine laufende Zeiterfassung von selbst. **In den Feierabend und aufs
Wochenende kann nichts eingetragen werden**: Beim Ziehen zeigt der Kalender dort „Feierabend – hier
nicht möglich“, und das Speichern im Auftrag wird mit einem Hinweis abgelehnt. Ein Auftrag darf aber
über Nacht oder übers Wochenende weiterlaufen: 16:00 + 2 h endet am nächsten Morgen um 08:30. Im
Kalender steht er dann nur in der Arbeitszeit, also z. B. Freitag bis 13:15 und Montag ab 07:30 –
nicht über dem Feierabend oder dem Wochenende. Die
Zeiten ändert die IT an einer einzigen Stelle (siehe [docs/TECHNIK.md](docs/TECHNIK.md#arbeitszeiten)).

---

## Häufige Fragen

**Ein Mitarbeiter hat sein Passwort vergessen.**
Der Chef öffnet den Benutzer unter *Benutzer & Rechte* und vergibt ein neues Passwort.

**Kann ein Mitarbeiter sich mit `Jürgen` statt `jürgen` anmelden?**
Ja. Groß- und Kleinschreibung spielen beim Benutzernamen keine Rolle.

**Ich sehe eine Änderung nicht.**
Der Kalender lädt jede Minute selbst neu. Sofort geht es mit F5, nach einem Update mit
Strg+Shift+R (Mac: Cmd+Shift+R).

**Warum ist ein Auftrag rot umrandet?**
Er überschneidet sich mit einer Abwesenheit oder, wenn parallele Aufträge ausgeschaltet sind, mit
einem anderen Auftrag derselben Person. Die Hinweisleiste über dem Kalender sagt, womit.

**Kann man Zeiten nachträglich korrigieren?**
Ja. Im Auftrag stehen alle Arbeitsabschnitte. Chef und Sekretärin können alle ändern, Arbeiter
nur ihre eigenen.

**Was passiert beim Löschen eines Mitarbeiters?**
Seine Aufträge bleiben als „Nicht zugeteilt“ erhalten, die erfassten Zeiten bleiben mit seinem
Namen in der Auswertung, seine Abwesenheiten werden entfernt. Die App fragt vorher nach und
verlangt zur Sicherheit die Eingabe des Benutzernamens.
