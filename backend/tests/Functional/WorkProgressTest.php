<?php

namespace App\Tests\Functional;

use App\Entity\Job;
use App\Enum\UserRole;

/**
 * Begonnene Arbeiten im Kalender: Restzeit nach dem Pausieren, Verlaengern
 * bei Ueberziehen (Folgearbeiten rutschen nach hinten) und das reine
 * Anzeige-Konto "Uebersicht".
 */
final class WorkProgressTest extends ApiTestCase
{
    private function times(int $id): string
    {
        $job = $this->reload($id);

        return $job->getStartsAt()?->format('D H:i').'-'.$job->getEndsAt()?->format('D H:i');
    }

    public function testPausedJobIsMovedWithOnlyItsRemainingTime(): void
    {
        // 4 h eingeplant, ohne angegebene Dauer – der Start merkt sich die 4 h.
        $id = $this->createJob(['startsAt' => '2026-09-28T08:00:00+02:00', 'endsAt' => '2026-09-28T13:00:00+02:00'])['id'];
        $this->api('POST', "/api/jobs/$id/start", $this->worker);
        $this->at('2026-09-28 09:30');
        $paused = $this->api('POST', "/api/jobs/$id/pause", $this->worker);

        self::assertSame(240, $this->reload($id)->getPlannedMinutes());
        self::assertSame(150, $paused['remainingMinutes']);

        // Auf Dienstag verschoben (ohne Ende): nur noch die 2,5 h Rest.
        $this->api('PUT', "/api/jobs/$id/schedule", $this->chef, [
            'startsAt' => '2026-09-29T08:00:00+02:00',
            'confirmStartedChange' => true,
        ]);
        self::assertSame('Tue 08:00-Tue 10:30', $this->times($id));
    }

    public function testOverrunningJobGrowsAndPushesTheNextJobsBack(): void
    {
        $a = $this->createJob(['title' => 'A', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];
        $b = $this->createJob(['title' => 'B', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60])['id'];
        $c = $this->createJob(['title' => 'C', 'startsAt' => '2026-09-28T11:00:00+02:00', 'minutes' => 60])['id'];
        // Bewusst parallel und vor dem bisherigen Ende von A: bleibt, wo es ist.
        $parallel = $this->createJob(['title' => 'P', 'startsAt' => '2026-09-28T09:00:00+02:00', 'minutes' => 90])['id'];

        $this->api('POST', "/api/jobs/$a/start", $this->worker);
        $this->at('2026-09-28 10:20');
        $this->api('GET', '/api/jobs?from=2026-09-27T22:00:00Z&to=2026-09-28T22:00:00Z', $this->chef);

        self::assertSame('Mon 08:00-Mon 10:21', $this->times($a), 'bis zur naechsten Minute');
        self::assertSame('Mon 10:21-Mon 11:21', $this->times($b));
        self::assertSame('Mon 11:21-Mon 13:21', $this->times($c), 'ueber die Mittagspause, weiter 1 h Arbeitszeit');
        self::assertSame('Mon 09:00-Mon 10:30', $this->times($parallel));
    }

    public function testOverrunGrowsMinuteByMinute(): void
    {
        $a = $this->createJob(['title' => 'A', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];
        $b = $this->createJob(['title' => 'B', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60])['id'];
        $this->api('POST', "/api/jobs/$a/start", $this->worker);

        // Vor dem geplanten Ende aendert sich nichts.
        $this->at('2026-09-28 09:59:30');
        $this->api('GET', '/api/jobs/mine', $this->worker);
        self::assertSame('Mon 08:00-Mon 10:00', $this->times($a));

        // Jede angefangene Minute ueber der geplanten Zeit: A waechst, B rutscht mit.
        foreach (['10:00:00' => '10:01', '10:00:40' => '10:01', '10:01:05' => '10:02', '10:07:59' => '10:08'] as $now => $end) {
            $this->at("2026-09-28 $now");
            $this->api('GET', '/api/jobs/board', $this->chef);
            self::assertSame("Mon 08:00-Mon $end", $this->times($a), "um $now");
            self::assertSame("Mon $end-Mon ".(new \DateTimeImmutable("2026-09-28 $end"))->modify('+1 hour')->format('H:i'), $this->times($b), "um $now");
        }

        // Pausiert: 128 min gearbeitet bei 120 geplant – Rest ist das Minimum.
        $this->at('2026-09-28 10:08:00');
        $paused = $this->api('POST', "/api/jobs/$a/pause", $this->worker);
        self::assertSame(128, $paused['actualMinutes']);
        self::assertSame(Job::MIN_REMAINING_MINUTES, $paused['remainingMinutes']);
    }

    public function testRemainingTimeShrinksWithEveryWorkedMinute(): void
    {
        $id = $this->createJob(['startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];

        $this->api('POST', "/api/jobs/$id/start", $this->worker);
        $this->at('2026-09-28 09:00');
        self::assertSame(60, $this->api('POST', "/api/jobs/$id/pause", $this->worker)['remainingMinutes']);

        $this->api('POST', "/api/jobs/$id/start", $this->worker);
        $this->at('2026-09-28 09:01:30');
        self::assertSame(59, $this->api('POST', "/api/jobs/$id/pause", $this->worker)['remainingMinutes'], 'angefangene Minute zaehlt noch nicht');

        $this->api('POST', "/api/jobs/$id/start", $this->worker);
        $this->at('2026-09-28 09:03:00');
        self::assertSame(57, $this->api('POST', "/api/jobs/$id/pause", $this->worker)['remainingMinutes']);
    }

    public function testPausingAfterThePlannedEndExtendsTheJobToThatMoment(): void
    {
        $a = $this->createJob(['title' => 'A', 'startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 120])['id'];
        $b = $this->createJob(['title' => 'B', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60])['id'];
        $other = $this->createJob(['title' => 'X', 'startsAt' => '2026-09-28T10:00:00+02:00', 'minutes' => 60, 'assigneeId' => $this->otherWorker->getId()])['id'];

        $this->api('POST', "/api/jobs/$a/start", $this->worker);
        $this->at('2026-09-28 10:40');
        $this->api('POST', "/api/jobs/$a/pause", $this->worker);

        self::assertSame('Mon 08:00-Mon 10:40', $this->times($a));
        self::assertSame('Mon 10:40-Mon 11:40', $this->times($b));
        self::assertSame('Mon 10:00-Mon 11:00', $this->times($other), 'andere Arbeiter bleiben unberuehrt');
    }

    public function testRunningTimeStopsAtLunchByItself(): void
    {
        $id = $this->createJob(['startsAt' => '2026-09-28T11:00:00+02:00', 'minutes' => 120])['id'];
        $this->at('2026-09-28 11:00');
        $this->api('POST', "/api/jobs/$id/start", $this->worker);

        $this->at('2026-09-28 12:05');
        $mine = $this->api('GET', '/api/jobs/mine', $this->worker);
        $job = array_column($mine, null, 'id')[$id];
        self::assertFalse($job['running'], 'um 12:00 von selbst gestoppt');
        self::assertSame(60, $job['actualMinutes']);

        $detail = $this->api('GET', "/api/jobs/$id", $this->worker);
        self::assertTrue($detail['timeEntries'][0]['autoClosed']);
        self::assertNull($detail['runningUntil']);
    }

    public function testViewerSeesEverythingButCannotChangeAnything(): void
    {
        $viewer = $this->user('werkstatt', '', '', UserRole::Viewer);
        $this->em->flush();
        $job = $this->createJob(['startsAt' => '2026-09-28T08:00:00+02:00', 'minutes' => 60, 'assigneeId' => $this->otherWorker->getId()]);
        $this->api('POST', '/api/absences', $this->chef, [
            'userId' => $this->worker->getId(), 'type' => 'urlaub', 'allDay' => true,
            'startDate' => '2026-09-29', 'endDate' => '2026-09-30', 'note' => 'intern',
        ], 201);

        $calendar = $this->api('GET', '/api/jobs?from=2026-09-27T22:00:00Z&to=2026-09-28T22:00:00Z', $viewer);
        self::assertSame([$job['id']], array_column($calendar, 'id'), 'auch fremde Arbeiten');
        self::assertCount(1, $this->api('GET', '/api/jobs/board', $viewer));
        $this->api('GET', "/api/jobs/{$job['id']}", $viewer);
        $this->api('GET', '/api/overview', $viewer);
        $absences = $this->api('GET', '/api/absences?from=2026-09-28T00:00:00Z&to=2026-10-05T00:00:00Z', $viewer);
        self::assertCount(1, $absences);
        self::assertArrayNotHasKey('note', $absences[0], 'interne Notizen nur fuer die Planung');

        $this->api('POST', '/api/jobs', $viewer, ['title' => 'Neu'], 403);
        $this->api('PUT', "/api/jobs/{$job['id']}/schedule", $viewer, ['startsAt' => '2026-09-28T09:00:00+02:00'], 403);
        $this->api('DELETE', "/api/jobs/{$job['id']}", $viewer, expected: 403);
        $this->api('POST', "/api/jobs/{$job['id']}/start", $viewer, expected: 403);
        $this->api('PUT', '/api/settings', $viewer, ['parallelScheduling' => false], 403);
        $this->api('POST', '/api/work-requests', $viewer, ['neededAt' => '2026-09-29T07:30:00+02:00'], 403);
        $this->api('GET', '/api/reports/ist-zeit?from=2026-09-28&to=2026-10-04', $viewer, expected: 403);

        $workers = array_column(array_column($this->api('GET', '/api/overview', $this->chef)['workers'], 'user'), 'id');
        self::assertNotContains($viewer->getId(), $workers, 'keine Spalte im Kalender');
        self::assertContains($this->worker->getId(), $workers);
    }
}
