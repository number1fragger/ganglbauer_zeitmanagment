<?php

namespace App\Tests\Functional;

use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkRequest;
use App\Enum\UserRole;

/**
 * Arbeitszeiten und Dauer, Verlaengern/Verkuerzen, Ueberschneidungen,
 * Arbeitsanfragen-Statistik, Benutzer loeschen, Rollen Sekretaerin und
 * Lehrling, Lehrling am Auftrag sowie Abwesenheiten.
 *
 * Die Uhr steht auf Mo 2026-09-28 08:00 (Europe/Vienna).
 */
final class ExtensionsApiTest extends ApiTestCase
{
    private User $secretary;
    private User $apprentice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secretary = $this->user('c.mayr', 'Clara', 'Mayr', UserRole::Secretary);
        $this->apprentice = $this->user('l.wimmer', 'Lukas', 'Wimmer', UserRole::Apprentice);
        $this->em->flush();
    }

    // ---- Arbeitszeiten und Dauer -------------------------------------------

    public function testWorkingHoursAreServedFromOneCentralPlace(): void
    {
        $config = $this->api('GET', '/api/working-hours', $this->worker);

        self::assertSame(['start' => '07:30', 'end' => '17:00'], $config['days']['4']);
        self::assertSame(['start' => '07:30', 'end' => '13:15'], $config['days']['5']);
        self::assertNull($config['days']['7']);
        self::assertSame('12:00', $config['breaks'][0]['start']);
        self::assertSame([1, 2, 3, 4], $config['breaks'][0]['days'], 'Freitag ohne Mittagspause');
    }

    /** Dauer -> Ende (Mittagspause zaehlt nicht), Beginn aendern behaelt die Dauer. */
    public function testDurationDeterminesTheEnd(): void
    {
        $job = $this->createJob(['startsAt' => '2026-09-28T10:00:00+02:00', 'durationMinutes' => 180]);
        self::assertSame('2026-09-28T14:00:00+02:00', $job['endsAt']);
        self::assertSame(180, $job['workMinutes']);
        self::assertSame([], $job['warnings']);

        // Beginn auf 11:00 verschoben, Dauer bleibt 3 h -> 11–12 und 13–15.
        $moved = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, [
            'title' => 'Bremsen hinten',
            'assigneeId' => $this->worker->getId(),
            'startsAt' => '2026-09-28T11:00:00+02:00',
            'durationMinutes' => 180,
        ]);
        self::assertSame('2026-09-28T15:00:00+02:00', $moved['endsAt']);
        self::assertSame('15:00', $this->reload($job['id'])->getEndsAt()?->format('H:i'));

        // Ende direkt geaendert -> Dauer wird neu berechnet.
        $changed = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, [
            'title' => 'Bremsen hinten',
            'assigneeId' => $this->worker->getId(),
            'startsAt' => '2026-09-28T11:00:00+02:00',
            'endsAt' => '2026-09-28T16:30:00+02:00',
        ]);
        self::assertSame(270, $changed['workMinutes']);

        // Mehrtaegig: Fr 13:00 + 3 h – Fr bis 13:15, Rest am Montag bis 10:15.
        $long = $this->createJob(['startsAt' => '2026-10-02T13:00:00+02:00', 'durationMinutes' => 180]);
        self::assertSame('2026-10-05T10:15:00+02:00', $long['endsAt']);

        // Widerspruechliche Angaben werden abgelehnt.
        $this->api('POST', '/api/jobs', $this->chef, [
            'title' => 'X',
            'startsAt' => '2026-09-28T10:00:00+02:00',
            'endsAt' => '2026-09-28T11:00:00+02:00',
            'durationMinutes' => 60,
        ], 422);
        $this->api('POST', '/api/jobs', $this->chef, ['title' => 'X', 'durationMinutes' => 60], 422);
    }

    /** Planung in der Mittagspause oder nach Arbeitsschluss: gespeichert, aber mit Warnung. */
    public function testNothingCanBeEnteredAfterHours(): void
    {
        // Die Mittagspause bleibt frei: ein Termin darin rutscht mit seiner Laenge dahinter.
        $lunch = $this->createJob(['startsAt' => '2026-09-28T12:15:00+02:00', 'endsAt' => '2026-09-28T13:00:00+02:00']);
        self::assertSame([], $lunch['warnings']);
        self::assertSame('13:00', $this->reload($lunch['id'])->getStartsAt()?->format('H:i'));
        self::assertSame('13:45', $this->reload($lunch['id'])->getEndsAt()?->format('H:i'));

        // Nicht in den Feierabend, nicht vor Arbeitsbeginn, nicht am Wochenende.
        $job = ['title' => 'Abends', 'assigneeId' => $this->worker->getId()];
        $error = $this->api('POST', '/api/jobs', $this->chef, $job + ['startsAt' => '2026-09-28T17:30:00+02:00', 'endsAt' => '2026-09-28T18:30:00+02:00'], 422);
        self::assertStringContainsString('In den Feierabend kann nichts eingetragen werden', $error['title']);
        $this->api('POST', '/api/jobs', $this->chef, $job + ['startsAt' => '2026-09-28T16:00:00+02:00', 'endsAt' => '2026-09-28T18:00:00+02:00'], 422);
        $error = $this->api('POST', '/api/jobs', $this->chef, $job + ['startsAt' => '2026-10-02T13:00:00+02:00', 'endsAt' => '2026-10-02T15:00:00+02:00'], 422);
        self::assertStringContainsString('Ende außerhalb der Arbeitszeit', $error['title']);
        $this->api('POST', '/api/jobs', $this->chef, $job + ['startsAt' => '2026-10-03T09:00:00+02:00', 'durationMinutes' => 60], 422);
        $this->api('POST', '/api/jobs', $this->chef, $job + ['startsAt' => '2026-09-28T07:00:00+02:00', 'durationMinutes' => 60], 422);

        // Auch Verschieben per Drag & Drop nicht.
        $day = $this->createJob(['startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 60]);
        $this->api('PUT', "/api/jobs/{$day['id']}/schedule", $this->chef, ['startsAt' => '2026-09-28T17:15:00+02:00'], 422);
        self::assertSame('09:00', $this->reload($day['id'])->getStartsAt()?->format('H:i'));

        // Ueber Nacht laufen ist in Ordnung: 16:00 + 2 h endet am naechsten Morgen.
        $overnight = $this->createJob(['startsAt' => '2026-09-28T16:00:00+02:00', 'durationMinutes' => 120]);
        self::assertSame('2026-09-29 08:30', $this->reload($overnight['id'])->getEndsAt()?->format('Y-m-d H:i'));

        $check = $this->api('GET', '/api/jobs/check?startsAt='.urlencode('2026-09-28T11:00:00+02:00').'&durationMinutes=120', $this->chef);
        self::assertSame('2026-09-28T14:00:00+02:00', $check['endsAt']);
        self::assertSame(120, $check['workMinutes']);
        self::assertSame([], $check['warnings']);
    }

    /** Ziehen am unteren/oberen Rand: PUT /schedule mit neuem Ende bzw. Beginn. */
    public function testResizingPersistsAndUpdatesTheDuration(): void
    {
        $id = $this->createJob(['startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];

        $longer = $this->api('PUT', "/api/jobs/$id/schedule", $this->chef, [
            'startsAt' => '2026-09-28T08:00:00+02:00',
            'endsAt' => '2026-09-28T11:30:00+02:00',
        ]);
        self::assertSame(210, $longer['workMinutes']);

        $shorter = $this->api('PUT', "/api/jobs/$id/schedule", $this->chef, [
            'startsAt' => '2026-09-28T09:00:00+02:00',
            'endsAt' => '2026-09-28T11:30:00+02:00',
        ]);
        self::assertSame(150, $shorter['workMinutes']);

        $job = $this->reload($id);
        self::assertSame('09:00', $job->getStartsAt()?->format('H:i'));
        self::assertSame('11:30', $job->getEndsAt()?->format('H:i'));
        self::assertSame($this->worker->getId(), $job->getAssignee()?->getId(), 'Zuteilung bleibt');

        // Kuerzer als nichts geht nicht.
        $this->api('PUT', "/api/jobs/$id/schedule", $this->chef, [
            'startsAt' => '2026-09-28T11:30:00+02:00',
            'endsAt' => '2026-09-28T11:30:00+02:00',
        ], 422);
        $this->api('PUT', "/api/jobs/$id/schedule", $this->worker, ['startsAt' => '2026-09-28T09:00:00+02:00'], 403);
    }

    // ---- Ueberschneidungen ---------------------------------------------------

    /** Parallele Auftraege erlaubt (Standard): gleichzeitige Auftraege sind kein Konflikt. */
    public function testOverlapsAreOnlyConflictsWhenParallelSchedulingIsOff(): void
    {
        $a = $this->createJob(['title' => 'A', 'startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 120]);
        $b = $this->createJob(['title' => 'B', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60]);

        self::assertSame([], $b['warnings']);
        self::assertSame([], $this->api('GET', '/api/overview', $this->chef)['conflicts']);
        $calendar = $this->api('GET', '/api/jobs?from=2026-09-27T22:00:00Z&to=2026-09-28T22:00:00Z', $this->chef);
        self::assertEqualsCanonicalizing([$a['id'], $b['id']], array_column($calendar, 'id'));

        // Ausgeschaltet: die bestehende Ueberschneidung wird gemeldet.
        $this->storeParallelScheduling(false);
        $warnings = $this->api('GET', "/api/jobs/{$b['id']}", $this->chef)['warnings'];
        self::assertSame('ueberschneidung', $warnings[0]['type']);
        self::assertStringContainsString('Anton Huber ist zur selben Zeit auch für „A“', $warnings[0]['message']);
        self::assertSame($a['id'], $warnings[0]['jobId']);
        self::assertCount(1, $this->api('GET', '/api/overview', $this->chef)['conflicts']);
    }

    // ---- Statistik Arbeitsanfragen ------------------------------------------

    public function testWorkRequestsAreCountedOncePerRequest(): void
    {
        $first = $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-29T07:30:00+02:00'], 201);
        // Datum geaendert und doppelt abgeschickt: bleibt dieselbe Anfrage.
        $changed = $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-30T07:30:00+02:00']);
        $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-30T07:30:00+02:00']);
        self::assertSame($first['id'], $changed['id']);
        self::assertSame(1, $this->em->getRepository(WorkRequest::class)->count([]));

        // Ansehen und Neuladen zaehlen nicht.
        $this->api('GET', '/api/work-requests/mine', $this->worker);
        $this->api('GET', '/api/work-requests/mine', $this->worker);

        $this->api('POST', "/api/work-requests/{$first['id']}/fulfil", $this->chef, expected: 204);
        $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-10-01T07:30:00+02:00'], 201);

        $withdrawn = $this->api('POST', '/api/work-requests', $this->otherWorker, ['neededAt' => '2026-09-29T07:30:00+02:00'], 201);
        $this->api('POST', "/api/work-requests/{$withdrawn['id']}/withdraw", $this->otherWorker, expected: 204);

        $stats = $this->api('GET', '/api/reports/arbeitsanfragen?from=2026-09-28&to=2026-09-28', $this->secretary);
        self::assertSame(2, $stats['totals']['requests']);
        self::assertSame(1, $stats['totals']['withdrawn']);
        self::assertSame(1, $stats['totals']['fulfilled']);
        self::assertSame(1, $stats['totals']['open']);

        $rows = array_column($stats['perWorker'], null, 'worker');
        self::assertSame(2, $rows['Anton Huber']['requests']);
        self::assertSame(0, $rows['Bernd Steiner']['requests']);
        self::assertSame(1, $rows['Bernd Steiner']['withdrawn']);
        self::assertSame(0, $rows['Lukas Wimmer']['requests'], 'alle Mitarbeiter erscheinen zum Vergleich');
        self::assertEquals(100, $rows['Anton Huber']['share']);

        // Anderer Zeitraum: nichts.
        self::assertSame(0, $this->api('GET', '/api/reports/arbeitsanfragen?from=2026-10-05&to=2026-10-11', $this->chef)['totals']['requests']);

        $this->api('GET', '/api/reports/arbeitsanfragen', $this->worker, expected: 403);
        $this->api('GET', '/api/reports/arbeitsanfragen', $this->apprentice, expected: 403);
    }

    // ---- Benutzer endgueltig loeschen ---------------------------------------

    public function testUserCanBeDeletedWithoutLosingHistory(): void
    {
        $job = $this->createJob(['startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];
        $this->api('POST', "/api/jobs/$job/start", $this->worker);
        $this->at('2026-09-28 09:00');

        // Waehrend der Zeiterfassung nicht loeschbar.
        $this->api('DELETE', "/api/users/{$this->worker->getId()}", $this->chef, expected: 409);
        $this->api('POST', "/api/jobs/$job/pause", $this->worker);
        $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-29T07:30:00+02:00'], 201);

        $impact = $this->api('GET', "/api/users/{$this->worker->getId()}/deletion-impact", $this->chef);
        self::assertSame(1, $impact['openJobs']);
        self::assertSame(1, $impact['timeEntries']);
        self::assertFalse($impact['running']);

        // Nur der Chef – nicht die Sekretaerin, nicht der Betroffene, nicht sich selbst.
        $this->api('DELETE', "/api/users/{$this->worker->getId()}", $this->secretary, expected: 403);
        $this->api('DELETE', "/api/users/{$this->worker->getId()}", $this->worker, expected: 403);
        $this->api('DELETE', "/api/users/{$this->chef->getId()}", $this->chef, expected: 409);

        $workerId = $this->worker->getId();
        $this->api('DELETE', "/api/users/$workerId", $this->chef, expected: 204);

        $this->em->clear();
        self::assertNull($this->em->find(User::class, $workerId));
        $remaining = $this->reload($job);
        self::assertNull($remaining->getAssignee(), 'Auftrag bleibt, nur nicht mehr zugeteilt');
        self::assertSame(3600, $remaining->getActualSeconds(), 'Ist-Zeit bleibt erhalten');
        $entry = $this->em->getRepository(TimeEntry::class)->findAll()[0];
        self::assertNull($entry->getUser());
        self::assertSame('Anton Huber', $entry->getUserName());

        $report = $this->api('GET', '/api/reports/ist-zeit?from=2026-09-28&to=2026-09-28', $this->chef);
        self::assertSame('Anton Huber', $report['perWorker'][0]['worker']);
        self::assertNull($report['perWorker'][0]['workerId']);

        $stats = $this->api('GET', '/api/reports/arbeitsanfragen?from=2026-09-28&to=2026-09-28', $this->chef);
        self::assertSame(0, $stats['totals']['requests'], 'offene Anfrage wurde zurueckgezogen');
        self::assertSame(1, $stats['totals']['withdrawn']);

        $users = array_column($this->api('GET', '/api/users', $this->chef), 'username');
        self::assertNotContains('a.huber', $users);
        $this->api('GET', "/api/jobs/$job", $this->chef);
    }

    // ---- Rollen ---------------------------------------------------------------

    public function testSecretaryHasThePlanningRightsOfTheFormerForeman(): void
    {
        $this->api('POST', '/api/jobs', $this->secretary, ['title' => 'Ölwechsel'], 201);
        $this->api('GET', '/api/overview', $this->secretary);
        $this->api('GET', '/api/reports/ist-zeit', $this->secretary);
        $this->api('GET', '/api/users', $this->secretary, expected: 403);
        self::assertSame('sekretaerin', $this->api('GET', '/api/me', $this->secretary)['role']);

        // Rollenwerte: "vorarbeiter" gibt es nicht mehr, "lehrling" ist waehlbar.
        $this->api('POST', '/api/users', $this->chef, ['username' => 'x.alt', 'firstName' => 'X', 'lastName' => 'Alt', 'role' => 'vorarbeiter', 'password' => 'geheim123'], 422);
        $created = $this->api('POST', '/api/users', $this->chef, ['username' => 'm.neu', 'firstName' => 'Max', 'lastName' => 'Neu', 'role' => 'lehrling', 'password' => 'geheim123'], 201);
        self::assertSame('lehrling', $created['role']);
    }

    public function testViewerNeedsNeitherNameNorWeeklyHours(): void
    {
        $viewer = $this->api('POST', '/api/users', $this->chef, ['username' => 'werkstatt', 'role' => 'uebersicht', 'password' => 'geheim123'], 201);
        self::assertSame('werkstatt', $viewer['fullName'], 'ohne Namen steht der Benutzername da');
        self::assertSame('WE', $viewer['initials']);

        // Alle anderen Rollen brauchen weiterhin Vor- und Nachnamen.
        $this->api('POST', '/api/users', $this->chef, ['username' => 'ohne.name', 'role' => 'arbeiter', 'password' => 'geheim123'], 422);
    }

    public function testUsernamesMayContainUmlauts(): void
    {
        // Gross geschrieben und mit zerlegtem "u" + Trema (wie manche Tastaturen es liefern).
        $created = $this->api('POST', '/api/users', $this->chef, ['username' => "J\u{0055}\u{0308}rgen.Größ", 'firstName' => 'Jürgen', 'lastName' => 'Größ', 'role' => 'arbeiter', 'password' => 'geheim123'], 201);
        self::assertSame('jürgen.größ', $created['username']);

        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['username' => 'jürgen.größ', 'password' => 'geheim123'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        $this->api('POST', '/api/users', $this->chef, ['username' => 'jürgen!', 'firstName' => 'J', 'lastName' => 'X', 'role' => 'arbeiter', 'password' => 'geheim123'], 422);
    }

    public function testPlannersStartAndStopTimeForTheAssignee(): void
    {
        $id = $this->createJob(['title' => 'Bremsen', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];
        $other = $this->createJob(['title' => 'Reifen', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60])['id'];

        $this->api('POST', "/api/jobs/$other/start", $this->worker);
        $this->at('2026-09-28 08:30');
        $started = $this->api('POST', "/api/jobs/$id/start", $this->secretary);
        self::assertTrue($started['running']);

        // Die Zeit laeuft fuer den Arbeiter, seine andere Arbeit ist pausiert.
        $detail = $this->api('GET', "/api/jobs/$id", $this->chef);
        self::assertSame($this->worker->getId(), $detail['timeEntries'][0]['user']['id']);
        self::assertFalse($this->api('GET', "/api/jobs/$other", $this->chef)['running']);

        $this->at('2026-09-28 09:00');
        self::assertFalse($this->api('POST', "/api/jobs/$id/pause", $this->chef)['running']);
        self::assertSame(30, $this->api('GET', "/api/jobs/$id", $this->worker)['actualMinutes']);
    }

    public function testSecretaryGetsNoWork(): void
    {
        $this->api('POST', '/api/jobs', $this->chef, ['title' => 'Für Clara', 'assigneeId' => $this->secretary->getId()], 422);
        $this->api('POST', '/api/work-requests', $this->secretary, ['neededAt' => '2026-09-29T07:30:00+02:00'], 403);

        $workers = array_column(array_column($this->api('GET', '/api/overview', $this->chef)['workers'], 'user'), 'id');
        self::assertNotContains($this->secretary->getId(), $workers, 'keine Spalte im Kalender');
        self::assertContains($this->worker->getId(), $workers);
    }

    public function testApprenticeRights(): void
    {
        $this->at('2026-09-28 08:00');
        $this->api('POST', '/api/jobs', $this->apprentice, ['title' => 'Nicht erlaubt'], 403);
        $this->api('GET', '/api/overview', $this->apprentice, expected: 403);
        $this->api('GET', '/api/reports/ist-zeit', $this->apprentice, expected: 403);

        $helping = $this->createJob(['title' => 'Mit Lehrling', 'startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 60, 'apprenticeId' => $this->apprentice->getId()])['id'];
        $foreign = $this->createJob(['title' => 'Ohne Lehrling', 'startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 60, 'assigneeId' => $this->otherWorker->getId()])['id'];

        // Sieht den Auftrag im Kalender, in "Meine Arbeiten" und in den Details ...
        $calendar = $this->api('GET', '/api/jobs?from=2026-09-27T22:00:00Z&to=2026-09-28T22:00:00Z', $this->apprentice);
        self::assertSame([$helping], array_column($calendar, 'id'));
        self::assertSame([$helping], array_column($this->api('GET', '/api/jobs/mine', $this->apprentice), 'id'));
        self::assertSame('Lukas Wimmer', $this->api('GET', "/api/jobs/$helping", $this->apprentice)['apprentice']['fullName']);
        $this->api('GET', "/api/jobs/$foreign", $this->apprentice, expected: 403);

        // ... erfasst als zweite Person seine eigene Zeit, neben dem Zustaendigen.
        $this->api('POST', "/api/jobs/$foreign/start", $this->apprentice, expected: 403);
        $this->api('POST', "/api/jobs/$helping/start", $this->apprentice);
        $both = $this->api('POST', "/api/jobs/$helping/start", $this->worker);
        self::assertEqualsCanonicalizing([$this->apprentice->getId(), $this->worker->getId()], $both['runningUserIds']);

        // Pausieren beendet nur den eigenen Abschnitt.
        $paused = $this->api('POST', "/api/jobs/$helping/pause", $this->apprentice);
        self::assertSame([$this->worker->getId()], $paused['runningUserIds']);
        self::assertSame($this->worker->getId(), $this->reload($helping)->getAssignee()?->getId());
    }

    // ---- Lehrling am Auftrag -----------------------------------------------------

    public function testSecondPersonOnAJob(): void
    {
        $job = $this->createJob(['title' => 'Service']);
        self::assertNull($job['apprentice']);

        // Zwei Arbeiter an einem Auftrag – die Sekretaerin aber nicht.
        $two = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Service', 'assigneeId' => $this->worker->getId(), 'apprenticeId' => $this->otherWorker->getId()]);
        self::assertSame($this->otherWorker->getId(), $two['apprentice']['id']);
        $error = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Service', 'assigneeId' => $this->worker->getId(), 'apprenticeId' => $this->secretary->getId()], 422);
        self::assertStringContainsString('nicht als zweite Person', $error['title']);

        // Lehrling zuordnen – die Zustaendigkeit bleibt.
        $updated = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Service', 'assigneeId' => $this->worker->getId(), 'apprenticeId' => $this->apprentice->getId()]);
        self::assertSame($this->apprentice->getId(), $updated['apprentice']['id']);
        self::assertSame('lehrling', $updated['apprentice']['role']);
        self::assertSame($this->worker->getId(), $updated['assignee']['id']);
        self::assertSame($this->apprentice->getId(), $this->reload($job['id'])->getApprentice()?->getId());

        // Einplanen per Drag & Drop laesst den Lehrling unveraendert.
        $this->api('PUT', "/api/jobs/{$job['id']}/schedule", $this->chef, ['startsAt' => '2026-09-29T08:00:00+02:00', 'assigneeId' => $this->otherWorker->getId(), 'changeAssignee' => true]);
        self::assertSame($this->apprentice->getId(), $this->reload($job['id'])->getApprentice()?->getId());

        // Lehrling als Zustaendiger und zugleich als Lehrling geht nicht.
        $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Service', 'assigneeId' => $this->apprentice->getId(), 'apprenticeId' => $this->apprentice->getId()], 422);

        // Eine eingeteilte zweite Person kann nicht einfach aus der Werkstatt genommen werden.
        $this->api('PUT', "/api/users/{$this->apprentice->getId()}", $this->chef, ['firstName' => 'Lukas', 'lastName' => 'Wimmer', 'role' => 'sekretaerin'], 422);

        // Entfernen.
        $removed = $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Service', 'assigneeId' => $this->worker->getId(), 'apprenticeId' => null]);
        self::assertNull($removed['apprentice']);
        self::assertNull($this->reload($job['id'])->getApprentice());
        $this->api('PUT', "/api/users/{$this->apprentice->getId()}", $this->chef, ['firstName' => 'Lukas', 'lastName' => 'Wimmer', 'role' => 'arbeiter']);
    }

    public function testApprenticeOverlapIsAllowedAndReportedWhenParallelIsOff(): void
    {
        $this->createJob(['title' => 'A', 'startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 120, 'apprenticeId' => $this->apprentice->getId()]);
        $b = $this->createJob(['title' => 'B', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60, 'assigneeId' => $this->otherWorker->getId(), 'apprenticeId' => $this->apprentice->getId()]);

        self::assertSame($this->apprentice->getId(), $b['apprentice']['id']);
        self::assertSame([], $b['warnings']);

        $this->storeParallelScheduling(false);
        $warnings = $this->api('GET', "/api/jobs/{$b['id']}", $this->chef)['warnings'];
        self::assertSame('ueberschneidung', $warnings[0]['type']);
        self::assertStringContainsString('Lukas Wimmer', $warnings[0]['message']);
        $conflicts = $this->api('GET', '/api/overview', $this->chef)['conflicts'];
        self::assertSame(['L. Wimmer'], array_column($conflicts, 'worker'));
    }

    // ---- Abwesenheiten -----------------------------------------------------------

    public function testAbsencesAreManagedByAuthorisedUsersOnly(): void
    {
        $vacation = [
            'userId' => $this->worker->getId(),
            'type' => 'urlaub',
            'allDay' => true,
            'startDate' => '2026-09-30',
            'endDate' => '2026-10-02',
            'note' => 'Hochzeit',
        ];

        $this->api('POST', '/api/absences', $this->worker, $vacation, 403);
        $this->api('POST', '/api/absences', $this->apprentice, $vacation, 403);

        $created = $this->api('POST', '/api/absences', $this->secretary, $vacation, 201);
        self::assertSame('2026-09-30T00:00:00+02:00', $created['startsAt']);
        self::assertSame('2026-10-03T00:00:00+02:00', $created['endsAt'], 'Ende exklusiv nach dem letzten Tag');
        self::assertSame('2026-10-02', $created['lastDay']);
        self::assertSame('Urlaub', $created['label']);
        self::assertSame('Clara Mayr', $created['createdBy']['fullName']);
        self::assertNotEmpty($created['createdAt']);

        // Mehrtaegig im Kalender sichtbar (Do liegt mittendrin).
        $thursday = $this->api('GET', '/api/absences?from=2026-09-30T22:00:00Z&to=2026-10-01T22:00:00Z', $this->chef);
        self::assertSame([$created['id']], array_column($thursday, 'id'));
        self::assertSame('Hochzeit', $thursday[0]['note']);

        // Der Mitarbeiter sieht seine eigene Abwesenheit – ohne interne Notiz – und keine fremden.
        $own = $this->api('GET', '/api/absences?from=2026-09-28T00:00:00Z&to=2026-10-05T00:00:00Z', $this->worker);
        self::assertSame([$created['id']], array_column($own, 'id'));
        self::assertArrayNotHasKey('note', $own[0]);
        self::assertSame([], $this->api('GET', '/api/absences?from=2026-09-28T00:00:00Z&to=2026-10-05T00:00:00Z', $this->otherWorker));

        // Arzttermin stundenweise, danach geaendert und geloescht.
        $doctor = $this->api('POST', '/api/absences', $this->chef, [
            'userId' => $this->otherWorker->getId(),
            'type' => 'arzttermin',
            'allDay' => false,
            'startsAt' => '2026-09-29T09:00:00+02:00',
            'endsAt' => '2026-09-29T10:30:00+02:00',
        ], 201);
        self::assertFalse($doctor['allDay']);
        $this->api('PUT', "/api/absences/{$doctor['id']}", $this->worker, ['userId' => $this->otherWorker->getId(), 'type' => 'arzttermin', 'allDay' => false, 'startsAt' => '2026-09-29T09:00:00+02:00', 'endsAt' => '2026-09-29T11:00:00+02:00'], 403);
        $changed = $this->api('PUT', "/api/absences/{$doctor['id']}", $this->secretary, ['userId' => $this->otherWorker->getId(), 'type' => 'persoenlich', 'allDay' => false, 'startsAt' => '2026-09-29T09:00:00+02:00', 'endsAt' => '2026-09-29T11:00:00+02:00']);
        self::assertSame('Persönlicher Termin', $changed['label']);
        self::assertNotNull($changed['updatedAt']);
        $this->api('DELETE', "/api/absences/{$doctor['id']}", $this->worker, expected: 403);
        $this->api('DELETE', "/api/absences/{$doctor['id']}", $this->secretary, expected: 204);

        // Ungueltige Eingaben.
        $this->api('POST', '/api/absences', $this->chef, ['userId' => $this->worker->getId(), 'type' => 'urlaub', 'allDay' => true, 'startDate' => '2026-10-05', 'endDate' => '2026-10-01'], 422);
        $this->api('POST', '/api/absences', $this->chef, ['userId' => $this->worker->getId(), 'type' => 'kur', 'allDay' => true, 'startDate' => '2026-10-05', 'endDate' => '2026-10-06'], 422);
        self::assertContains('berufsschule', array_column($this->api('GET', '/api/absences/types', $this->worker), 'value'));
    }

    public function testConflictsBetweenJobsAndAbsencesAreVisible(): void
    {
        // Ein Auftrag steht schon im Kalender, dann wird Urlaub eingetragen.
        $job = $this->createJob(['title' => 'Inspektion', 'startsAt' => '2026-10-01T08:00:00+02:00', 'minutes' => 120, 'apprenticeId' => $this->apprentice->getId()]);
        self::assertSame([], $job['warnings']);

        $absence = $this->api('POST', '/api/absences', $this->chef, [
            'userId' => $this->worker->getId(),
            'type' => 'urlaub',
            'allDay' => true,
            'startDate' => '2026-09-30',
            'endDate' => '2026-10-02',
        ], 201);
        self::assertSame([$job['id']], array_column($absence['conflicts'], 'id'));

        // Der Auftrag wurde nicht verschoben oder geloescht.
        self::assertSame('2026-10-01 08:00', $this->reload($job['id'])->getStartsAt()?->format('Y-m-d H:i'));

        $details = $this->api('GET', "/api/jobs/{$job['id']}", $this->chef);
        self::assertSame('abwesenheit', $details['warnings'][0]['type']);
        self::assertStringContainsString('Anton Huber ist abwesend: Urlaub (30.09.–02.10.)', $details['warnings'][0]['message']);

        $overview = $this->api('GET', '/api/overview', $this->chef);
        self::assertSame($job['id'], $overview['absenceConflicts'][0]['job']['id']);
        self::assertSame('Urlaub', $overview['absenceConflicts'][0]['absence']['label']);

        // Neuer Auftrag waehrend eines Arzttermins des Lehrlings -> Warnung.
        $this->api('POST', '/api/absences', $this->chef, [
            'userId' => $this->apprentice->getId(),
            'type' => 'arzttermin',
            'allDay' => false,
            'startsAt' => '2026-10-05T09:00:00+02:00',
            'endsAt' => '2026-10-05T10:00:00+02:00',
        ], 201);
        $other = $this->createJob(['title' => 'Service', 'assigneeId' => $this->otherWorker->getId(), 'apprenticeId' => $this->apprentice->getId(), 'startsAt' => '2026-10-05T08:00:00+02:00', 'minutes' => 120]);
        self::assertSame(['abwesenheit'], array_column($other['warnings'], 'type'));
        self::assertStringContainsString('Lukas Wimmer ist abwesend: Arzttermin', $other['warnings'][0]['message']);
    }

    // ---- Meldungen, eigene Aufgaben, freie To-dos ---------------------------------

    public function testNewWorkIsReportedToTheMechanic(): void
    {
        $job = $this->createJob(['title' => 'Reifen wechseln', 'startsAt' => '2026-09-29T07:30:00+02:00', 'minutes' => 60]);
        $mine = $this->api('GET', '/api/notifications', $this->worker);
        self::assertSame(['neue_arbeit'], array_column($mine, 'type'));
        self::assertSame('Neue Arbeit: Reifen wechseln · Di 29.09. 07:30', $mine[0]['message']);
        self::assertSame($job['id'], $mine[0]['jobId']);
        self::assertNull($mine[0]['readAt']);
        self::assertSame([], $this->api('GET', '/api/notifications', $this->chef), 'wer zuteilt, bekommt keine Meldung');

        // Gelesen markieren.
        $this->api('POST', '/api/notifications/read', $this->worker, expected: 204);
        self::assertNotNull($this->api('GET', '/api/notifications', $this->worker)[0]['readAt']);

        // Umplanen auf einen anderen Arbeiter und zweite Person meldet nur den Neuen.
        $this->api('PUT', "/api/jobs/{$job['id']}/schedule", $this->chef, ['startsAt' => '2026-09-29T09:00:00+02:00', 'assigneeId' => $this->otherWorker->getId(), 'changeAssignee' => true]);
        self::assertCount(1, $this->api('GET', '/api/notifications', $this->otherWorker));
        self::assertCount(1, $this->api('GET', '/api/notifications', $this->worker));
        $this->api('PUT', "/api/jobs/{$job['id']}", $this->chef, ['title' => 'Reifen wechseln', 'assigneeId' => $this->otherWorker->getId(), 'apprenticeId' => $this->apprentice->getId()]);
        self::assertStringStartsWith('Neue Arbeit (als zweite Person)', $this->api('GET', '/api/notifications', $this->apprentice)[0]['message']);
        self::assertCount(1, $this->api('GET', '/api/notifications', $this->otherWorker));
    }

    public function testOverrunIsReportedOnce(): void
    {
        $job = $this->createJob(['title' => 'Motor', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 60]);
        $this->at('2026-09-28 08:00');
        $this->api('POST', "/api/jobs/{$job['id']}/start", $this->worker);

        $this->at('2026-09-28 09:00');
        self::assertSame([], $this->api('GET', '/api/notifications', $this->chef), 'genau geplant ist noch keine Ueberschreitung');

        $this->at('2026-09-28 09:01');
        $chef = $this->api('GET', '/api/notifications', $this->chef);
        self::assertSame('Zeit überschritten: Motor (Anton Huber) – geplant 1 h', $chef[0]['message']);
        self::assertSame('zeitueberschreitung', $this->api('GET', '/api/notifications', $this->secretary)[0]['type']);
        self::assertContains('zeitueberschreitung', array_column($this->api('GET', '/api/notifications', $this->worker), 'type'));

        $this->at('2026-09-28 09:30');
        self::assertCount(1, $this->api('GET', '/api/notifications', $this->chef), 'nur einmal pro Arbeit');
    }

    public function testWorkshopPeopleStartTheirOwnTask(): void
    {
        $this->at('2026-09-28 10:00');
        $this->api('POST', '/api/jobs/own', $this->secretary, ['title' => 'Nein'], 403);

        $own = $this->api('POST', '/api/jobs/own', $this->apprentice, ['title' => 'Werkstatt aufräumen', 'plannedMinutes' => 30], 201);
        self::assertSame($this->apprentice->getId(), $own['assignee']['id']);
        self::assertTrue($own['running']);
        self::assertSame('2026-09-28T10:00:00+02:00', $own['startsAt'], 'steht ab jetzt im Kalender');
        self::assertSame('2026-09-28T10:30:00+02:00', $own['endsAt']);
        self::assertSame([], $this->api('GET', '/api/notifications', $this->apprentice), 'keine Meldung an sich selbst');

        $later = $this->api('POST', '/api/jobs/own', $this->worker, ['title' => 'Später', 'start' => false], 201);
        self::assertFalse($later['scheduled']);
        self::assertFalse($later['running']);
    }

    public function testWorkerOnlyStartsWhatIsInHisCalendar(): void
    {
        $this->at('2026-09-28 09:00');
        $free = $this->createJob(['title' => 'Öl nachfüllen', 'assigneeId' => null]);
        $this->api('GET', "/api/jobs/{$free['id']}", $this->worker, expected: 403);
        $this->api('POST', "/api/jobs/{$free['id']}/start", $this->worker, expected: 403);
        self::assertSame([], array_column($this->api('GET', '/api/jobs/board', $this->worker), 'id'), 'nur zugeteilte To-dos');

        $todo = $this->createJob(['title' => 'Reifen', 'plannedMinutes' => 45]);
        self::assertSame([$todo['id']], array_column($this->api('GET', '/api/jobs/board', $this->worker), 'id'));
        $refused = $this->api('POST', "/api/jobs/{$todo['id']}/start", $this->worker, expected: 409);
        self::assertStringContainsString('noch nicht in deinem Kalender', $refused['title']);

        $this->api('PUT', "/api/jobs/{$todo['id']}/schedule", $this->chef, ['startsAt' => '2026-09-28T09:00:00+02:00']);
        self::assertTrue($this->api('POST', "/api/jobs/{$todo['id']}/start", $this->worker)['running']);

        // Die Planung darf auch Ungeplantes starten – es kommt ab jetzt in den Kalender.
        $other = $this->createJob(['title' => 'Kette', 'plannedMinutes' => 30]);
        $started = $this->api('POST', "/api/jobs/{$other['id']}/start", $this->chef);
        self::assertSame('2026-09-28T09:00:00+02:00', $started['startsAt']);
    }

    public function testNotificationsAndRequestsCanBeRemoved(): void
    {
        $job = $this->createJob(['title' => 'Motor', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 60]);
        $this->createJob(['title' => 'Bremse', 'startsAt' => '2026-09-29T08:00:00+02:00', 'minutes' => 60]);
        $mine = $this->api('GET', '/api/notifications', $this->worker);
        self::assertCount(2, $mine);

        $this->api('DELETE', "/api/notifications/{$mine[0]['id']}", $this->otherWorker, expected: 403);
        $this->api('DELETE', "/api/notifications/{$mine[0]['id']}", $this->worker, expected: 204);
        self::assertSame([$mine[1]['id']], array_column($this->api('GET', '/api/notifications', $this->worker), 'id'));
        $this->api('DELETE', '/api/notifications/read', $this->worker, expected: 204);
        self::assertCount(1, $this->api('GET', '/api/notifications', $this->worker), 'ungelesene bleiben');
        $this->api('POST', '/api/notifications/read', $this->worker, expected: 204);
        $this->api('DELETE', '/api/notifications/read', $this->worker, expected: 204);
        self::assertSame([], $this->api('GET', '/api/notifications', $this->worker));

        // Eine geloeschte Zeitueberschreitung kommt nicht wieder.
        $this->at('2026-09-28 08:00');
        $this->api('POST', "/api/jobs/{$job['id']}/start", $this->worker);
        $this->at('2026-09-28 09:05');
        $overrun = $this->api('GET', '/api/notifications', $this->chef);
        self::assertCount(1, $overrun);
        $this->api('DELETE', "/api/notifications/{$overrun[0]['id']}", $this->chef, expected: 204);
        $this->at('2026-09-28 09:30');
        self::assertSame([], $this->api('GET', '/api/notifications', $this->chef));

        // "Braucht Arbeit" entfernen, ohne zuzuteilen.
        $request = $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-29T07:30:00+02:00'], 201);
        $this->api('POST', "/api/work-requests/{$request['id']}/dismiss", $this->worker, expected: 403);
        $this->api('POST', "/api/work-requests/{$request['id']}/dismiss", $this->secretary, expected: 204);
        self::assertSame([], $this->api('GET', '/api/overview', $this->chef)['requests']);
        self::assertNull($this->api('GET', '/api/work-requests/mine', $this->worker));
    }

    /** Teilzeit: Mo–Do bis 15:00, Freitag normal. */
    public function testPartTimeWorkerHasOwnHours(): void
    {
        $hours = ['1' => ['start' => '07:30', 'end' => '15:00'], '2' => ['start' => '07:30', 'end' => '15:00'], '3' => ['start' => '07:30', 'end' => '15:00'], '4' => ['start' => '07:30', 'end' => '15:00'], '5' => ['start' => '07:30', 'end' => '13:15']];
        $saved = $this->api('PUT', "/api/users/{$this->worker->getId()}", $this->chef, ['firstName' => 'Anton', 'lastName' => 'Huber', 'role' => 'arbeiter', 'weeklyHours' => 30.5, 'workDays' => $hours]);
        self::assertSame($hours, $saved['workDays']);
        $this->api('PUT', "/api/users/{$this->worker->getId()}", $this->chef, ['firstName' => 'Anton', 'lastName' => 'Huber', 'role' => 'arbeiter', 'workDays' => ['1' => ['start' => '15:00', 'end' => '07:30']]], 422);
        // Nur innerhalb der normalen Arbeitszeit und nur an Arbeitstagen.
        foreach ([['1' => ['start' => '07:00', 'end' => '15:00']], ['5' => ['start' => '07:30', 'end' => '14:00']], ['6' => ['start' => '08:00', 'end' => '12:00']]] as $outside) {
            $this->api('PUT', "/api/users/{$this->worker->getId()}", $this->chef, ['firstName' => 'Anton', 'lastName' => 'Huber', 'role' => 'arbeiter', 'workDays' => $outside], 422);
        }
        $this->api('POST', '/api/users', $this->chef, ['username' => 'teilzeit', 'password' => 'geheim123', 'firstName' => 'Tina', 'lastName' => 'Teil', 'role' => 'arbeiter', 'weeklyHours' => 20, 'workDays' => ['1' => ['start' => '08:00', 'end' => '12:00'], '6' => null]], 201);

        // 3 h ab Montag 13:00 enden fuer ihn erst Dienstag 08:30 (Feierabend 15:00).
        $job = $this->createJob(['title' => 'Hydraulik', 'startsAt' => '2026-09-28T13:00:00+02:00', 'durationMinutes' => 180]);
        self::assertSame('2026-09-29T08:30:00+02:00', $job['endsAt']);
        self::assertSame(180, $job['workMinutes']);
        self::assertSame(['start' => '07:30', 'end' => '15:00'], $job['assignee']['workDays']['1']);

        // Nach 15:00 nichts eintragen; der Kollege mit normaler Zeit darf.
        $this->api('POST', '/api/jobs', $this->chef, ['title' => 'Spät', 'assigneeId' => $this->worker->getId(), 'startsAt' => '2026-09-28T15:30:00+02:00', 'endsAt' => '2026-09-28T16:00:00+02:00'], 422);
        $this->createJob(['title' => 'Spät', 'startsAt' => '2026-09-28T15:30:00+02:00', 'minutes' => 30, 'assigneeId' => $this->otherWorker->getId()]);

        // Die Zeit stoppt um 15:00, danach startet sie nicht mehr.
        $this->at('2026-09-28 13:00');
        $this->api('POST', "/api/jobs/{$job['id']}/start", $this->worker);
        $this->at('2026-09-28 16:00');
        self::assertSame(120, $this->api('GET', "/api/jobs/{$job['id']}", $this->chef)['actualMinutes']);
        $this->at('2026-09-28 15:10');
        $this->api('POST', "/api/jobs/{$job['id']}/start", $this->worker, expected: 409);
    }

    public function testWorkRequestWithFreeTime(): void
    {
        $this->at('2026-09-28 10:00');
        $request = $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-29T07:30:00+02:00', 'freeUntil' => '2026-10-07T17:00:00+02:00'], 201);
        self::assertSame('2026-10-07T17:00:00+02:00', $request['freeUntil']);

        $changed = $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-30T07:30:00+02:00']);
        self::assertSame($request['id'], $changed['id']);
        self::assertNull($changed['freeUntil']);

        $this->api('POST', '/api/work-requests', $this->worker, ['neededAt' => '2026-09-30T07:30:00+02:00', 'freeUntil' => '2026-09-29T17:00:00+02:00'], 422);
    }

    /** Abgeschlossene Auftraege pro Auftrag ausblenden und unter "Ausgeblendet" wieder einblenden. */
    public function testHideCompletedJob(): void
    {
        $this->at('2026-09-28 08:00');
        $job = $this->createJob(['title' => 'Mähdrescher', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 60]);
        $calendar = '/api/jobs?from=2026-09-27T22:00:00Z&to=2026-09-28T22:00:00Z';

        // Offene Arbeit kann nicht ausgeblendet werden.
        $this->api('POST', "/api/jobs/{$job['id']}/hide", $this->worker, expected: 409);

        $this->api('POST', "/api/jobs/{$job['id']}/complete", $this->worker);
        $this->api('POST', "/api/jobs/{$job['id']}/hide", $this->otherWorker, expected: 403);
        $hidden = $this->api('POST', "/api/jobs/{$job['id']}/hide", $this->worker);
        self::assertNotNull($hidden['hiddenAt']);

        // Weg aus Kalender, "Meine Arbeiten" und Aufgaben – fuer alle.
        self::assertSame([], $this->api('GET', $calendar, $this->chef));
        self::assertSame([], $this->api('GET', '/api/jobs/mine', $this->worker));
        self::assertNotContains($job['id'], array_column($this->api('GET', '/api/jobs/board', $this->chef), 'id'));

        // Unter "Ausgeblendet": Chef sieht alle, Arbeiter nur die eigenen.
        self::assertSame([$job['id']], array_column($this->api('GET', '/api/jobs/hidden', $this->chef), 'id'));
        self::assertSame([$job['id']], array_column($this->api('GET', '/api/jobs/hidden', $this->worker), 'id'));
        self::assertSame([], $this->api('GET', '/api/jobs/hidden', $this->otherWorker));

        // Wieder einblenden.
        self::assertNull($this->api('DELETE', "/api/jobs/{$job['id']}/hide", $this->secretary)['hiddenAt']);
        self::assertSame([$job['id']], array_column($this->api('GET', $calendar, $this->chef), 'id'));

        // Wieder oeffnen blendet ebenfalls ein.
        $this->api('POST', "/api/jobs/{$job['id']}/hide", $this->chef);
        self::assertNull($this->api('POST', "/api/jobs/{$job['id']}/reopen", $this->chef)['hiddenAt']);
    }
}
