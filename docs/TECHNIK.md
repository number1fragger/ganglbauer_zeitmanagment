# Werkstatt-Planung – technische Beschreibung

Regeln, Berechnungen, API und Entwicklung im Detail. Die Anleitung für den Betrieb steht in der
[README](../README.md), die Server-Installation in [DEPLOY.md](../DEPLOY.md), die Angabe in
[Angabe.md](../Angabe.md).

| Teil      | Technik                                         | Ordner      |
| --------- | ----------------------------------------------- | ----------- |
| Backend   | Symfony 7.4, PHP 8.4, Doctrine, JWT-Login       | `backend/`  |
| Frontend  | Vue 3, TypeScript, Vite, Pinia                  | `frontend/` |
| Datenbank | MariaDB 11.4                                    | Docker      |
| Webserver | nginx: liefert die App aus, `/api` → PHP-FPM    | Docker      |
| HTTPS     | Caddy mit Let's-Encrypt-Zertifikat (nur Server) | Docker      |

## Rollen

| Rolle       | Planung | Eigene Arbeiten | Eigene Aufgabe | Zeit ändern | Als 2. Person einteilbar | Abwesenheiten | Auswertung | Benutzer |
| ----------- | :-----: | :-------------: | :------------: | :---------: | :----------------------: | :-----------: | :--------: | :------: |
| Chef        |    ✓    |        –        |       –        | ✓ (alle)    |            –             |       ✓       |     ✓      | ✓ (inkl. löschen) |
| Sekretärin  |    ✓    |        –        |       –        | ✓ (alle)    |            –             |       ✓       |     ✓      |    –     |
| Arbeiter    |    –    |        ✓        |       ✓        | ✓ (eigene)  |            ✓             |       –       |     –      |    –     |
| Lehrling    |    –    |        ✓        |       ✓        | ✓ (eigene)  |            ✓             |       –       |     –      |    –     |
| Übersicht   |    –    |        –        |       –        |      –      |            –             |       –       |     –      |    –     |

- **Übersicht** (`uebersicht`, `ROLE_UEBERSICHT`): reines Anzeige-Konto, z. B. für einen Bildschirm
  in der Werkstatt. Sieht alle Kalender, Aufgaben und Abwesenheiten (ohne interne Notizen), kann nichts
  ändern und keine Zeit erfassen. Braucht weder Namen noch Wochenstunden – angezeigt wird dann der
  Benutzername (`User::validateName()`). Demo-Konto: `werkstatt` / `werkstatt`.
- **Benutzernamen** bestehen aus Kleinbuchstaben inkl. ä, ö, ü, ß, Ziffern, Punkt, Binde- und
  Unterstrich (3–50 Zeichen). Sie werden klein geschrieben und Unicode-normalisiert (NFC)
  gespeichert; die Anmeldung ist daher unabhängig von Groß-/Kleinschreibung.
- **Begonnene Arbeiten:** Beim ersten Start merkt sich ein Auftrag seine geplante Dauer. Wird er
  pausiert und verschoben, wird nur noch die Restzeit (geplant minus erfasst) eingeplant. Dauert eine
  laufende Arbeit länger als geplant, wächst ihr Termin minütlich mit, und die danach geplanten
  Aufträge derselben Person rutschen nach hinten (beim Laden des Kalenders – der Kalender lädt jede
  Minute neu –, beim Pausieren/Abschließen und per Cronjob `app:time:close-stale`). Bewusst parallele
  Aufträge bleiben stehen und halten die Nachfolger nicht auf. Die Restzeit sinkt mit jeder
  gearbeiteten Minute; ist die geplante Zeit überschritten, werden beim Verschieben
  15 Minuten (`Job::MIN_REMAINING_MINUTES`) eingeplant.
- **Länger ziehen über mehrere Tage:** Der untere Rand eines Termins lässt sich in der Wochenansicht
  nach rechts auf einen späteren Tag ziehen.

Arbeiter starten, pausieren und schließen ihre eigenen Arbeiten ab und legen eigene Aufgaben an
(`POST /api/jobs/own`); Planung für andere (anlegen, verschieben, Umplanung anwenden, Abwesenheiten
eintragen) bleibt Sekretärin und Chef vorbehalten.

- **Zuteilen:** Zuständig sein können nur Arbeiter und Lehrlinge (`UserRole::worksInWorkshop()`,
  geprüft in `Job::setAssignee`). Chef, Sekretärin und Übersicht haben keine Kalenderspalte, kein
  „Meine Arbeiten“ und keine „Brauche Arbeit“-Anfragen. Bestehende Zuteilungen bleiben beim
  Bearbeiten erhalten.
- **Zeit für andere:** Chef und Sekretärin (`UserRole::plans()`) starten, pausieren und schließen
  ab wie der Zuständige; der Arbeitsabschnitt gehört dann dem Zuständigen
  (`TimeTracker::workerFor`), seine andere laufende Arbeit wird pausiert. Nicht zugeteilte Arbeit
  kann die Planung nicht starten (409).
- **Anstempeln nur laut Kalender:** Arbeiter und Lehrlinge sehen und starten nur Aufträge, bei
  denen sie eingeteilt sind (`JobVoter`), und starten nur, was einen Termin hat – sonst 409
  (`TimeTracker::start`). Die Planung darf auch ohne Termin starten; dann plant
  `TimeTracker::scheduleFromNow` den Auftrag ab der aktuellen Minute mit Restzeit bzw. geplanten
  Stunden ein (sonst 60 Minuten). Eine eigene Aufgabe mit `start: true` wird genauso eingeplant.
- **„… braucht Arbeit“ zuteilen:** `AssignRequestDialog` plant ein To-do per
  `PUT /api/jobs/{id}/schedule` (Beginn = gewünschter Zeitpunkt, `changeAssignee`) und erledigt die
  Anfrage (`/fulfil`).

- **Sekretärin** ist die frühere Rolle „Vorarbeiter“ – nur umbenannt, mit denselben Rechten. Die
  Migration `Version20261016090000` stellt bestehende Benutzer um (`vorarbeiter` → `sekretaerin`,
  Security-Rolle `ROLE_VORARBEITER` → `ROLE_SEKRETAERIN`). `app:create-user --role=vorarbeiter`
  wird weiterhin als Sekretärin angenommen.
- **Lehrling** (`lehrling`, `ROLE_LEHRLING`): Rechte wie ein Arbeiter; in der Tagesansicht stehen
  Lehrlinge hinten. Wie jeder Arbeiter kann er als **zweite Person** bei einem Auftrag mitarbeiten
  (siehe „Zweite Person am Auftrag“).

Die Rechte prüft das Backend bei jeder Anfrage (`#[IsGranted]`, `JobVoter`).
Der Vue-Router blendet Ansichten nur aus.

## Am Server installieren

Die ausführliche Anleitung steht in **[DEPLOY.md](../DEPLOY.md)**: Domain, HTTPS, Umzug der
bestehenden Daten, Backups, Cronjobs und Updates. Kurzfassung (Docker mit Compose-Plugin
vorausgesetzt):

```bash
git clone https://github.com/number1fragger/ganglbauer_zeitmanagment.git /opt/werkstatt
cd /opt/werkstatt
./deploy/init-env.sh zeit.ganglbauer.at   # .env mit zufaelligen Passwoertern
docker compose up -d --build              # inkl. Caddy mit HTTPS-Zertifikat
docker compose exec -u www-data backend php bin/console app:create-user p.hofer Peter Hofer --role=chef
```

Beim Start legt das Backend die JWT-Schlüssel an und bringt die Datenbank per Migration auf den
aktuellen Stand. Ohne `.env` (lokal, im LAN) startet `docker compose up -d --build` wie bisher
auf Port 8080 mit Entwicklungs-Passwörtern, ohne HTTPS.

## Lokal entwickeln

Voraussetzung: PHP 8.4 mit `intl` und `pdo_mysql`, Composer, Node 22, Docker.

```bash
./dev.sh db        # MariaDB im Container
./dev.sh install   # composer + npm + JWT-Schlüssel
./dev.sh setup     # Schema + Demodaten
./dev.sh backend   # http://127.0.0.1:8000  (eigenes Terminal)
./dev.sh frontend  # http://localhost:5173  (eigenes Terminal)
```

Demo-Konten mit dem Passwort `werkstatt`: `p.hofer` (Chef), `c.mayr`
(Sekretärin), `a.huber`, `b.steiner` und `d.gruber` (Arbeiter), `l.wimmer` (Lehrling).

Tests: `./dev.sh test`

> Lokal muss PHP in Wiener Zeit laufen (im Docker-Image über `docker/php.ini` gesetzt). Ist in der
> lokalen `php.ini` keine Zeitzone eingetragen, Backend und Demodaten mit
> `php -d date.timezone=Europe/Vienna …` starten.

## Ansichten

| Ansicht        | Wer          | Inhalt                                                                 |
| -------------- | ------------ | ---------------------------------------------------------------------- |
| Dashboard      | Sekretärin+ | Wer arbeitet gerade woran, heute geplant, Hinweise (Konflikte, Umplanung, Anfragen) |
| Kalender       | alle¹        | Links die To-do-Liste (Aufträge ohne Termin), rechts Tag/Woche/Monat. Drag & Drop zum Einplanen, mobil als Liste |
| Aufgaben       | alle¹        | Kanban (Offen / In Bearbeitung / Abgeschlossen), Suche und Filter      |
| Meine Arbeiten | Arbeiter, Lehrling | Starten (nur mit Termin), Pausieren, Fortsetzen, Abschließen, eigene Aufgabe anfangen, „Brauche Arbeit“ (optional „frei bis“), Abgeschlossene ausblenden |
| Ausgeblendet | alle (Arbeiter: nur eigene) | Ausgeblendete abgeschlossene Aufträge suchen und wieder einblenden |
| Auswertung     | Sekretärin+ | Ist-Zeit je Arbeiter, je Tag und aufwändigste Aufträge                 |

Hell/Dunkel/System lässt sich unten in der Seitenleiste (mobil oben) umschalten. Die Wahl
wird im Browser und im Benutzerkonto gespeichert.

### Meldungen

Die Glocke (Seitenleiste unten, mobil oben; `NotificationBell`, `useNotifications`) fragt alle
30 Sekunden `GET /api/notifications` ab – eine Abfrage für alle Glocken. Neue Meldungen erscheinen
als Hinweis und, wenn erlaubt, als Mitteilung am Gerät; beim Öffnen gelten alle als gelesen
(`POST /api/notifications/read`). Gelöscht wird eine einzeln (`DELETE /api/notifications/{id}`)
oder alle gelesenen (`DELETE /api/notifications/read`); sie bleiben mit `dismissed` gespeichert,
damit z. B. eine Zeitüberschreitung nicht neu entsteht. Angelegt werden sie von `App\Service\Notifier`:

- **Neue Arbeit** (`neue_arbeit`): wer bei einem Auftrag neu zuständig oder zweite Person wird
  (Anlegen, Bearbeiten, Einplanen mit `changeAssignee`). Wer sich selbst zuteilt, bekommt keine.
- **Zeitüberschreitung** (`zeitueberschreitung`): eine laufende Arbeit hat mehr Minuten als
  geplant (geplante Stunden, sonst Termin-Dauer). Geprüft bei jeder Abfrage der Meldungen, einmal
  pro Auftrag, an alle aktiven Chefs und Sekretärinnen und die eingeteilten Personen.

Jede Meldung liefert den aktuellen Kunden des Auftrags (`customer`); die Glocke zeigt ihn als
Etikett über dem Text, Hinweis und Gerät-Mitteilung stellen ihn voran. Das Anzeige-Konto
„Übersicht“ hat keine Glocke.

## Arbeitszeiten

| Tag        | Arbeitszeit   | Mittagspause  |
| ---------- | ------------- | ------------- |
| Mo – Do    | 07:30 – 17:00 | 12:00 – 13:00 |
| Fr         | 07:30 – 13:15 | keine         |
| Sa, So     | arbeitsfrei   |               |

Pausen gelten je Wochentag (4. Feld in `WorkingHours::BREAKS`, im API-Feld `breaks[].days`),
Freitag hat keine. Nach der Mittagspause läuft eine dort gestoppte Zeit von selbst weiter
(`TimeTracker::resumeAfterBreaks`, aufgerufen von `extendOverruns` – also bei jedem Laden von
Kalender, Aufgaben, „Meine Arbeiten“ und bei der Meldungs-Abfrage alle 30 s): Für jeden heute zu
Pausenbeginn von selbst beendeten Abschnitt (`TimeEntry::breakToResumeAfter`) beginnt ein neuer zum
Pausenende – nicht, wenn die Person seitdem etwas begonnen hat, die Arbeit abgeschlossen ist, schon
Feierabend ist oder sie selbst pausiert hat (`TimeEntry::keepPaused`, auch über „Pausiert lassen“
= `POST /pause` während der Pause). `Job.resumesAt`/`resumingUserIds` zeigen das im Frontend an.
Eine laufende Zeiterfassung endet zu Beginn der nächsten Pause des Starttags
von selbst, sonst am Feierabend des Starttags (Mo–Do 17:00, Fr 13:15; `TimeEntry::autoCloseAt`).
Auch wer später stoppt, bekommt nur bis dorthin Zeit, und der Termin wächst beim Überziehen höchstens
bis dorthin mit (`TimeTracker::extendToEnd`, `extendOverruns`). Nach Feierabend und am Wochenende
startet keine Zeit (409, `TimeTracker::assertNotAfterHours`); vor Arbeitsbeginn schon. `Job.runningUntil` liefert den
Zeitpunkt, damit die Live-Uhr im Frontend dort anhält. Geschlossen werden solche Abschnitte beim
nächsten Laden von Kalender/Aufgaben/„Meine Arbeiten“ (`TimeTracker::extendOverruns`) bzw. per
Cronjob.

Die Zeiten stehen **nur** in `backend/src/Util/WorkingHours.php`. Das Frontend lädt sie nach der
Anmeldung über `GET /api/working-hours` (Kalenderraster, Schattierung, Dauer-Berechnung) – es gibt
keine zweite Kopie. Die Zeitachse beginnt genau beim frühesten Arbeitsbeginn (07:30, nicht schon
um 07:00) und endet zur vollen Stunde nach Arbeitsschluss; die Rasterlinien liegen auf vollen
Stunden. Der Kalender schattiert Mittagspause und Zeiten außerhalb der Arbeitszeit. Wird ein Auftrag
vor Arbeitsbeginn oder in die Mittagspause gezogen, beginnt er danach (`startOnWorkday`).

**Nichts in den Feierabend:** Ein neuer oder geänderter Termin muss in der Arbeitszeit beginnen
und enden – nicht vor 07:30, nicht nach Arbeitsschluss, nicht am Wochenende. Das Backend lehnt
sonst mit 422 ab (`JobController::guardSchedule`, nach dem Pausenrand wie beim Speichern); Beginn
bzw. Ende in der Mittagspause wird wie bisher an den Pausenrand gelegt. Im Kalender zeigt das Ziehen
dort „Feierabend – hier nicht möglich“ (`canStartAt`), der untere Rand stoppt beim Arbeitsschluss
(`workingEndBefore`), ein Klick in den Feierabend legt den neuen Auftrag auf den nächsten
Arbeitsbeginn. Ein Termin, der *über* die Mittagspause oder über Nacht läuft, ist in Ordnung – diese
Zeit zählt nur nicht zur Dauer. Gezeichnet wird er nur in der Arbeitszeit (`withinWorkday` in
`utils/calendar.ts`): am Tag bis zum Feierabend (Fr 13:15), an Wochenendtagen gar nicht – auch in
der Monatsansicht. Bestehende ältere Termine außerhalb der Arbeitszeit bleiben unverändert; die
Kalenderkarten zeigen dazu keinen Hinweis mehr (nur noch der Auftragsdialog beim Bearbeiten).

**Eigene Arbeitszeit (Teilzeit):** `user.work_days` (JSON, `{"1": {"start": "07:30", "end":
"15:00"}, …, "5": null}`; `null` = Zeiten der Werkstatt) überschreibt pro Person die Arbeitstage;
Pausen gelten für alle. Nur Arbeitstage der Werkstatt und nur innerhalb ihrer Zeiten
(`WorkingHours::invalidWorkDays`, im Dialog zusätzlich `min`/`max` und eine Prüfung vor dem Speichern). Alle Funktionen in `WorkingHours` nehmen dafür optional `$days`
(`User::workingDays()`, für einen Auftrag die des Zuständigen: `Job::workingDays()`): Ende aus Dauer,
Dauer, `guardSchedule`, Vorschau, Verschieben (`Booking::$days`), „frei ab“, Feierabend der
Zeiterfassung (`TimeEntry::autoCloseAt`, `assertNotAfterHours`) und Mittagspause. Im Frontend
merkt sich `rememberWorkDays` die Zeiten (aus Übersicht, eigenem Benutzer und Aufträgen);
`hoursOf(personId)` liefert die Arbeitszeiten einer Person für Schattierung der Spalte, Ziehen,
Längenänderung und den Auftragsdialog. `workDays` steht in `user:read` und `user:ref`.

## Aufgaben, Termine und Ist-Zeit

Ein Auftrag hat zwei voneinander unabhängige Zeitangaben:

| Angabe                | Feld(er)                 | Pflicht | Bedeutung                                              |
| --------------------- | ------------------------ | :-----: | ------------------------------------------------------ |
| Termin im Kalender    | `startsAt`, `endsAt`     |  nein   | Wann der Auftrag eingeplant ist – darf mehrere Tage umfassen |
| Dauer                 | `workMinutes` (berechnet) |    –    | Arbeitszeit innerhalb des Termins (siehe unten)        |
| Ist-Zeit              | Summe der `time_entry`   |    –    | Wie lange tatsächlich gearbeitet wurde                  |

### Dauer, Beginn und Ende

Die **Dauer** ist die Arbeitszeit innerhalb des Termins: Minuten, die in die Arbeitszeit fallen –
Mittagspause, Abende, Nächte und Wochenenden zählen nicht. Sie wird nicht gespeichert, sondern aus
Beginn und Ende berechnet; Dauer und Termin können daher nie auseinanderlaufen.

- **Dauer ändern** → Ende = frühester Zeitpunkt ab Beginn, an dem so viel Arbeitszeit erreicht ist.
  Beispiel: Mo 10:00 + 3 h → 14:00 (10–12 und 13–14). Mo 15:00 + 4 h → Di 09:30.
  Fr 13:00 + 3 h → Mo 09:30.
- **Beginn ändern** (auch Verschieben im Kalender) → die Dauer bleibt, das Ende rückt nach.
- **Ende ändern** (auch Ziehen am unteren Rand) → die Dauer wird neu berechnet.
- Die API nimmt beim Anlegen/Einplanen entweder `endsAt` oder `durationMinutes` (Arbeitsminuten).
  Dieselben Regeln rechnen im Frontend (`frontend/src/utils/workTime.ts`) und im Backend
  (`WorkingHours`); beide sind mit denselben Fällen getestet.

### Im Kalender verschieben, verlängern, verkürzen

- **Verschieben:** Termin per Drag & Drop an einen anderen Tag/Zeitpunkt (Tagesansicht: auch in
  eine andere Personen-Spalte) ziehen – die Dauer bleibt.
- **Verlängern/verkürzen:** am oberen bzw. unteren Rand eines Termins ziehen (15-Minuten-Raster).
  Beim Ziehen zeigt der Termin die neue Zeit und Dauer an. Mehrtägige Termine haben die Griffe am
  ersten bzw. letzten Tag; in der Wochenansicht lässt sich der untere Rand nach rechts auf einen
  späteren Tag ziehen.
- Die Anzeige reagiert sofort; gespeichert wird über `PUT /api/jobs/{id}/schedule`. Schlägt das
  Speichern fehl, erscheint die Fehlermeldung und der Kalender lädt den Stand des Servers neu.

### Überschneidungen und Konflikte

Gleichzeitige Termine stehen im Kalender immer **nebeneinander** (beide sichtbar und
anklickbar/ziehbar). Ob das ein Konflikt ist, hängt von der Einstellung **Parallele Aufträge** ab
(siehe unten):

- **Erlaubt:** Gleichzeitige Aufträge derselben Person sind gewollt – kein Hinweis, keine Markierung,
  kein Eintrag in der Konfliktliste.
- **Nicht erlaubt:** Überschneidungen (auch über die zweite Person) sind rot umrandet und schraffiert, und
  eine Hinweisleiste über dem Kalender nennt, wer wann doppelt eingeplant ist. Neue Überschneidungen
  löst das Backend beim Einplanen ohnehin durch Verschieben auf.

Abwesenheiten (Urlaub, Arzttermin …) sind unabhängig davon immer ein Konflikt. Das Backend liefert
dieselben Hinweise bei jedem Speichern (`warnings`), in der Vorschau `GET /api/jobs/check` und im
Dashboard (`/api/overview`: `conflicts`, `absenceConflicts`); im Frontend entscheidet
`useSchedulingSettings` nach derselben Regel.

### Parallele Aufträge

Die Einstellung **Parallele Aufträge** (`GET/PUT /api/settings`, ändern dürfen Sekretärin und Chef)
legt fest, ob sich Aufträge einer Person überschneiden dürfen.

- **Erlaubt (Standard):** Überschneidungen werden gespeichert und gelten nicht als Konflikt (siehe oben).
- **Nicht erlaubt:** Ein Mitarbeiter kann immer nur eine Aufgabe gleichzeitig bearbeiten. Das gilt für
  den Zuständigen und die zweite Person – beide sind mit jedem Auftrag, an dem sie beteiligt sind, belegt.
  Überschneidet ein neuer oder verschobener Auftrag einen anderen, rutscht der spätere nach hinten.
  Jeder Auftrag behält dabei seine Arbeitszeit; Mittagspause (12–13 Uhr), Feierabend, Freitag ab
  13:15 Uhr und das Wochenende werden übersprungen, lange Aufträge laufen am nächsten Arbeitstag weiter.
  Wandert ein Auftrag mit zweiter Person, werden auch deren folgende Aufträge geprüft (Kaskade).
  Verschobene Aufträge weichen außerdem Abwesenheiten (Urlaub, Arzttermin, …) aller Beteiligten aus;
  nur wegen einer Abwesenheit wird aber nie verschoben – sie bleibt ein Hinweis.
- **Nie verschoben werden** Aufträge, an denen schon gearbeitet wird oder die erledigt sind, sowie
  offene Aufträge, die vor dem bearbeiteten Termin beginnen. Überschneidet der bearbeitete Auftrag
  einen solchen, weicht er selbst dahinter aus („verschoben“-Hinweis in `warnings`). Bereits bestehende
  Überschneidungen, die mit der Änderung nichts zu tun haben, bleiben beim Bearbeiten unangetastet.
- **Vorschau:** `GET /api/jobs/check` liefert `shift` (wohin der Auftrag landet und welche anderen
  Aufträge mit neuer Zeit verschoben würden), solange parallel nicht erlaubt ist, sonst `null`.
  Beim Speichern stehen die verschobenen Aufträge in `shifted`.
- **Ausschalten sortiert neu:** Beim Wechsel auf „nicht erlaubt“ löst das Backend alle bestehenden
  Überschneidungen offener Aufträge ab jetzt auf und liefert die verschobenen Aufträge in `shifted`.
  Mit `"dryRun": true` im `PUT /api/settings` wird nichts gespeichert, `shifted` zeigt nur, was
  verschoben würde. Findet sich kein freier Termin, antwortet das Backend mit 422.

### Zweite Person am Auftrag

Im Auftrag gibt es neben „Zuständig“ das Feld **Zweite Person** (optional) – ein weiterer Arbeiter
oder Lehrling (`Job::setApprentice`, die Spalte heißt aus historischen Gründen `apprentice_id`).
Zuständige und zweite Person müssen verschieden sein. Der Auftrag erscheint in der Tagesansicht in
beiden Spalten (die Kopie ist gestrichelt und als „2. Person“ markiert), in der Woche in beiden
Spuren – beide verweisen auf denselben Auftrag.

- **Zeiterfassung:** Beide starten, pausieren und schließen ab (`JobVoter::WORK`); jeder Start
  legt einen eigenen Arbeitsabschnitt an. Pausieren beendet nur den eigenen Abschnitt
  (`TimeTracker::pause($job, $by)`), die Planung pausiert alle. `Job.runningUserIds` sagt dem
  Frontend, für wen gerade Zeit läuft. Die Ist-Zeit des Auftrags ist die Summe aller Abschnitte.
- Wer noch bei offenen Aufträgen als zweite Person eingetragen ist, kann nicht in eine Rolle
  außerhalb der Werkstatt (Chef, Sekretärin, Übersicht) geändert werden.

### Urlaub und persönliche Termine

Chef und Sekretärin tragen Abwesenheiten über „Abwesenheit“ im Kalender ein (Art, Person,
ganztägig von–bis **oder** Beginn/Ende mit Uhrzeit, optional interne Notiz; gespeichert werden auch
Ersteller und Erstellungszeitpunkt). Arten: Urlaub, Arzttermin, Persönlicher Termin, Berufsschule –
weitere kommen als neuer Fall in `App\Enum\AbsenceType` dazu (die Liste liefert
`GET /api/absences/types`). Im Kalender stehen Abwesenheiten violett gestreift als
„Abwesend: Urlaub“, „Abwesend: Arzttermin“ usw. Die Notiz sehen nur Chef und Sekretärin; andere
sehen nur ihre eigenen Abwesenheiten. Bereits eingeplante Aufträge werden nie verschoben oder
gelöscht – betroffene Aufträge werden beim Speichern gemeldet und im Kalender als Konflikt markiert.

Status (offen / in Bearbeitung / abgeschlossen) und Einplanung sind getrennt: ein offener Auftrag
kann einen Termin haben oder nicht.

### To-do-Liste und Einplanen

- Ein neuer Auftrag braucht nur einen Titel. Ohne Termin steht er in der **To-do-Liste** links neben
  dem Kalender (offene und laufende Aufträge ohne Termin; abgeschlossene nicht).
- **Einplanen:** Auftrag aus der Liste in die Tages- oder Wochenansicht ziehen. Tag und Position auf
  der Zeitachse (15-Minuten-Raster) bestimmen den Beginn; in der Tagesansicht bestimmt die Spalte auch
  den zuständigen Arbeiter. Während des Ziehens zeigt die App Ziel-Tag und -Uhrzeit bzw. „Hier nicht
  möglich“. Gespeichert wird über `PUT /api/jobs/{id}/schedule`.
- Ohne angegebenes Ende bekommt der Kalendereintrag eine rein **technische Standardlänge** von
  60 Minuten (`Job::DEFAULT_SLOT_MINUTES`), damit er im Kalender sichtbar ist. Das ist keine geplante
  Arbeitszeit; das Ende lässt sich im Auftrag ändern (auch mehrtägig).
- Ein Auftrag hat genau einen Termin – erneutes Einplanen verschiebt ihn, es entsteht nie ein zweiter.
- **Zurück in die To-do-Liste:** Termin aus dem Kalender auf die Liste ziehen oder im Auftrag „Aus dem
  Kalender nehmen“ (`DELETE /api/jobs/{id}/schedule`). Erfasste Ist-Zeit bleibt erhalten.
- Einplanen startet keine Zeiterfassung. Laufende und abgeschlossene Aufträge lassen sich nicht
  ziehen; pausierte nur nach Rückfrage, die gearbeitete Zeit und Restzeit nennt.
- Auf Touch-Geräten und ohne Maus: Knopf „Einplanen“ an jedem Eintrag (Tag, Uhrzeit, optional Ende).
- Die Seitenleiste lässt sich einklappen (wird gemerkt); auf Tablet/Handy öffnet sie der Knopf „To-do“
  als Schublade.

### So wird die Ist-Zeit berechnet

- **Starten / Fortsetzen** legt einen Arbeitsabschnitt (`time_entry`) mit `started_at` an und setzt
  den Status auf „in Bearbeitung“. Nur der zugeteilte Arbeiter kann starten.
- **Pausieren** beendet den laufenden Abschnitt (`ended_at`). Die Arbeit bleibt „in Bearbeitung“.
- **Abschließen** beendet einen laufenden Abschnitt und setzt Status „erledigt“ und `completed_at`.
  Wurde nie gestartet, entsteht keine Arbeitszeit.
- **Ist-Zeit = Summe aller Abschnitte** (`ended_at − started_at`, sekundengenau). Pausen, Nächte und
  Wochenenden liegen *zwischen* den Abschnitten und zählen daher nie. Beispiel: Mo 09–12 und
  Di 08–11 ergeben 6 Stunden, nicht 26.
- Pro Arbeiter läuft höchstens ein Abschnitt. Wer eine andere Arbeit startet, pausiert die bisherige.
- **Vergessen zu pausieren?** Ein offener Abschnitt zählt höchstens bis zur nächsten Pause bzw.
  bis zum Feierabend des Starttags und wird dort automatisch beendet (`auto_closed = 1`, im Dialog
  als „auto. beendet“ markiert). Nur ältere Abschnitte, die schon nach Feierabend begannen, enden
  wie früher um 20:00 (mindestens 4 Stunden nach dem Start).
- **Doppelklicks und parallele Anfragen:** Jede Aktion läuft in einer Transaktion mit Zeilensperre
  (`SELECT … FOR UPDATE` auf Arbeiter bzw. Arbeit) und ist idempotent – zweimal „Starten“ legt nur
  einen Abschnitt an, zweimal „Abschließen“ liefert 409. Das Frontend schickt dieselbe Aktion
  zusätzlich nicht doppelt.
- Alle Zeitpunkte werden serverseitig gesetzt (Uhr des Servers, Zeitzone Europe/Vienna) und in der
  Datenbank gespeichert – sie überstehen Neuladen, neue Anmeldung und Server-Neustart.

Vergessene Abschnitte werden ohnehin beim nächsten Klick des Arbeiters geschlossen; optional als
Cronjob: `php bin/console app:time:close-stale`.

### Umplanung bei früherem (oder späterem) Abschluss

Wird eine eingeplante Arbeit früher fertig, schlägt die App vor, die direkt anschließenden, noch nicht
begonnenen Termine desselben Arbeiters nach vorne zu ziehen (Vorschau mit Auswahl, Anwenden nur durch
Sekretärin/Chef). Geplante Lücken (z. B. Kunde kommt erst um 13:00), begonnene oder abgeschlossene
Arbeiten, Tagesgrenzen und Überschneidungen beenden die Kette; Termine nach Arbeitsschluss werden nur
mit Warnung vorgeschlagen. Die Ist-Zeit abgeschlossener Arbeiten wird dabei nie verändert.

## Benutzer endgültig löschen

Der Chef kann Benutzer im Dialog „Benutzer bearbeiten“ endgültig löschen (`DELETE /api/users/{id}`,
nur `ROLE_CHEF`). Vorher zeigt eine Sicherheitsabfrage, was passiert, und verlangt die Eingabe des
Benutzernamens. Löschstrategie (`App\Service\UserDeletion`, eine Transaktion):

- Aufträge bleiben erhalten; die Zuteilung (zuständig/zweite Person) wird entfernt.
- Arbeitsabschnitte bleiben als Ist-Zeit-Nachweis mit dem gespeicherten Namen (`time_entry.user_name`).
- „Brauche Arbeit“-Anfragen bleiben für die Statistik (offene werden zurückgezogen).
- Abwesenheiten der Person werden gelöscht; von ihr angelegte Abwesenheiten anderer bleiben.
- Abgelehnt wird das eigene Konto und, solange die Person gerade Zeit erfasst.

## Statistik der Arbeitsanfragen

Unter „Auswertung“ zeigt der Abschnitt **Arbeitsanfragen** (Woche, Monat oder frei wählbarer
Zeitraum) die Anfragen je Mitarbeiter, die Gesamtzahl, den Anteil und den Vergleich zum
gleich langen Zeitraum davor (`GET /api/reports/arbeitsanfragen`, Chef und Sekretärin).

**Zählregel:** Eine Arbeitsanfrage ist eine über „Brauche Arbeit“ abgeschickte Anfrage – ein
Datensatz in `work_request`, gezählt nach dem Zeitpunkt der Anfrage. Ansehen und Neuladen erzeugen
keinen Datensatz. Ändert ein Mitarbeiter eine noch offene Anfrage, wird derselbe Datensatz angepasst
(vorher entstand ein neuer und der alte wurde zurückgezogen). Zurückgezogene Anfragen zählen nicht –
dadurch zählen auch die älteren Datensätze richtig. Es werden nur gespeicherte Anfragen ausgewertet.

**Frei bis:** Optional gibt der Mitarbeiter an, bis zu welchem Tag er frei ist
(`work_request.free_until`, Feierabend dieses Tages). Dashboard, Kalender-Hinweise und der
Zuteilen-Dialog zeigen dazu die freie Arbeitszeit in Stunden. Wird die Anfrage geändert, gilt
der neue Wert (ohne Angabe: keiner).

## Datenbank

Migrationen liegen in `backend/migrations/`:

- `Version20261009150000` macht den Termin optional, ergänzt `job.description`,
  `time_entry.auto_closed` (+ Index) und `user.theme`.
- `Version20261010090000` entfernt die geplante Arbeitszeit (`job.planned_minutes`,
  `job.original_planned_minutes`). Termine, Auftragsdaten und Ist-Zeiten bleiben unverändert.
- `Version20261113090000` ergänzt wieder `job.planned_minutes` (geplante Stunden) und die Tabelle
  `app_setting` (Parallele Aufträge). Es werden keine Daten geändert.
- `Version20261016090000` benennt die Rolle `vorarbeiter` in `sekretaerin` um, ergänzt
  `job.apprentice_id` (Lehrling), die Tabelle `absence` und `user_name` in `time_entry` und
  `work_request` (mit den bestehenden Namen befüllt). Diese beiden Tabellen verweisen beim Löschen
  eines Benutzers künftig auf `NULL` statt mitgelöscht zu werden. Nichts wird gelöscht; `down()`
  bricht ab, falls inzwischen Daten existieren, die das alte Schema nicht speichern kann.
- `Version20261127100000` ergänzt die Tabelle `notification` (Meldungen; beim Löschen eines
  Benutzers mitgelöscht, beim Löschen eines Auftrags bleibt die Meldung ohne Verweis) und
  `work_request.free_until`. Es werden keine Daten geändert.
- `Version20261211090000` ergänzt `user.work_days` (eigene Arbeitszeit, Standard `NULL` = Werkstatt)
  und `notification.dismissed` (Standard 0). Es werden keine Daten geändert.
- `Version20261211120000` ergänzt `job.hidden_at` (ausgeblendet, Standard `NULL` = sichtbar). Es
  werden keine Daten geändert.

Beim Docker-Start läuft die Migration automatisch, lokal:

```bash
./dev.sh console doctrine:migrations:migrate
```

## Tests

`./dev.sh test` führt PHPUnit (Unit- und API-Tests), die Tests der Zeitberechnung im Frontend
(`npm run test:unit`, Node-Testrunner), den TypeScript-Check und den Linter aus.
Die API-Tests laufen gegen SQLite (`backend/.env.test`, braucht `pdo_sqlite`) und erzeugen ihre
JWT-Schlüssel selbst unter `backend/var/jwt-test/`.

## API (Auszug)

| Methode     | Pfad                                      | Wer             | Zweck                                  |
| ----------- | ----------------------------------------- | --------------- | -------------------------------------- |
| POST        | `/api/login`                              | alle            | Anmelden, liefert ein JWT              |
| GET         | `/api/jobs?from=&to=`                     | alle¹           | Kalender (nur eingeplante Arbeiten)    |
| GET         | `/api/jobs/board?assignee=&priority=&q=&doneDays=` | alle¹  | Aufgabenverwaltung (mit und ohne Termin) |
| GET         | `/api/jobs/mine`                          | alle            | Meine offenen Arbeiten + heute erledigt |
| POST        | `/api/jobs/own`                           | Arbeiter, Lehrling | Eigene Aufgabe anlegen, mit `start: true` gleich starten |
| GET         | `/api/jobs/{id}`                          | Eingeteilte²    | Details inkl. Arbeitsabschnitte und Hinweise |
| POST        | `/api/jobs`, PUT/DELETE `/api/jobs/{id}`  | Sekretärin+    | Arbeiten anlegen/planen (nur Titel Pflicht) |
| PUT/DELETE  | `/api/jobs/{id}/schedule`                 | Sekretärin+    | Einplanen/verschieben bzw. aus dem Kalender nehmen |
| POST        | `/api/jobs/{id}/start`                    | Eingeteilte²    | Starten bzw. Fortsetzen (Arbeiter nur mit Termin) |
| POST        | `/api/jobs/{id}/pause`                    | Eingeteilte²    | Pausieren (eigener Abschnitt; Planung: alle); in der Mittagspause: nicht von selbst weiterlaufen |
| POST        | `/api/jobs/{id}/todo`                     | Eingeteilte²    | Begonnene, pausierte Arbeit zurück in die To-do-Liste (Planung: jede nicht laufende) |
| POST        | `/api/jobs/{id}/complete`, `/reopen`      | Eingeteilte²    | Abschließen bzw. wieder öffnen         |
| POST/DELETE | `/api/jobs/{id}/hide`                     | Eingeteilte²    | Abgeschlossene ausblenden bzw. wieder einblenden (`hiddenAt`) |
| GET         | `/api/jobs/hidden`                        | alle (Arbeiter: eigene) | Ausgeblendete Aufträge         |
| GET/POST    | `/api/jobs/{id}/follow-up`                | Eingeteilte² / Sekretärin+ | Umplanungsvorschlag ansehen / anwenden |
| POST        | `/api/time/stop`                          | alle            | Eigene laufende Zeiterfassung stoppen  |
| PUT         | `/api/me/preferences`                     | alle            | Farbschema (light/dark/system)         |
| POST        | `/api/work-requests`                      | Arbeiter, Lehrling | „Brauche Arbeit“ ab morgen (F7, F8), optional `freeUntil` |
| GET         | `/api/notifications`                      | alle            | Eigene Meldungen (prüft vorher Zeitüberschreitungen) |
| POST        | `/api/notifications/read`                 | alle            | Alle eigenen Meldungen als gelesen markieren |
| DELETE      | `/api/notifications/{id}`, `/read`        | alle            | Eine eigene bzw. alle gelesenen Meldungen löschen |
| POST        | `/api/work-requests/{id}/dismiss`         | Sekretärin+    | „Braucht Arbeit“ ohne Zuteilung entfernen |
| GET         | `/api/overview`                           | Sekretärin+    | Frei ab (laut Kalender), Anfragen, Konflikte, Umplanung |
| GET         | `/api/reports/ist-zeit?from=&to=`         | Sekretärin+    | Auswertung der Ist-Zeit                |
| GET/POST/PUT | `/api/users`                             | Chef            | Benutzer & Rechte                      |
| GET/DELETE  | `/api/users/{id}/deletion-impact`, `/api/users/{id}` | Chef | Auswirkung prüfen / endgültig löschen |
| GET         | `/api/working-hours`                      | alle            | Arbeitszeiten und Pausen (einzige Quelle) |
| GET         | `/api/jobs/check?startsAt=&endsAt=\|durationMinutes=&assigneeId=&apprenticeId=&jobId=` | Sekretärin+ | Vorschau: Ende/Dauer und Hinweise |
| GET/PUT     | `/api/settings`                           | alle / Sekretärin+ | Parallele Aufträge ein/aus (`dryRun` für Vorschau) |
| GET         | `/api/absences?from=&to=`, `/api/absences/types` | alle¹ | Abwesenheiten im Kalender, Arten       |
| POST/PUT/DELETE | `/api/absences`, `/api/absences/{id}`  | Sekretärin+     | Urlaub/persönliche Termine verwalten   |
| GET         | `/api/reports/arbeitsanfragen?from=&to=`  | Sekretärin+     | Statistik der Arbeitsanfragen          |

¹ Arbeiter und Lehrlinge sehen nur ihre eigenen Arbeiten (auch die, bei denen sie als zweite Person eingetragen sind) und ihre eigenen Abwesenheiten.
² Zuständige oder zweite Person – oder Sekretärin/Chef.
