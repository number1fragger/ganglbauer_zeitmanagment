<?php

namespace App\Service;

use App\Entity\Job;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Exception\WorkflowException;
use App\Repository\TimeEntryRepository;
use App\Util\WorkingHours;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Ist-Zeiterfassung: Starten, Pausieren, Fortsetzen und Abschliessen.
 *
 * Regeln:
 *  - Jeder Start/Fortsetzen legt einen Arbeitsabschnitt (TimeEntry) an,
 *    Pausieren und Abschliessen beenden ihn. Die Ist-Zeit ist die Summe
 *    der Abschnitte – Pausen, Naechte und Wochenenden zaehlen nie.
 *  - Pro Arbeiter laeuft hoechstens ein Abschnitt. Startet er eine andere
 *    Arbeit, wird die bisherige automatisch pausiert.
 *  - Alle Aktionen sind idempotent: ein zweiter Klick auf "Starten"
 *    oder "Pausieren" aendert nichts.
 *  - Jede Aktion laeuft in einer Transaktion und sperrt Arbeiter bzw.
 *    Arbeit (SELECT ... FOR UPDATE). Parallele Requests werden dadurch
 *    nacheinander abgearbeitet und koennen keine doppelten Abschnitte
 *    erzeugen.
 *  - Vergessene Abschnitte werden an der Kappungsgrenze beendet
 *    (siehe TimeEntry::autoCloseAt()).
 *  - Beim ersten Start merkt sich die Arbeit ihre geplante Dauer (falls keine
 *    angegeben war: die des Termins) – daraus ergibt sich die Restzeit.
 *  - Wird eine Aufgabe ohne Termin (To-do) gestartet, kommt sie ab jetzt in
 *    den Kalender – auch "nebenbei", ohne andere Termine zu verschieben.
 *  - Zustaendige und zweite Person erfassen jede ihre eigene Zeit; Pausieren
 *    beendet nur den eigenen Abschnitt, die Planung pausiert alle.
 *  - Mittagspause: Die Zeit stoppt zu Beginn der Pause von selbst und laeuft
 *    zum Pausenende von selbst weiter (resumeAfterBreaks) – ausser die Person
 *    hat selbst pausiert, abgeschlossen oder inzwischen etwas anderes begonnen.
 *  - Eine pausierte Arbeit kann zurueck in die To-do-Liste (toTodo); beim
 *    naechsten Einplanen wird nur noch die Restzeit eingeplant.
 *  - Dauert eine Arbeit laenger als geplant, waechst ihr Termin mit und die
 *    danach geplanten Arbeiten derselben Personen rutschen nach hinten
 *    (beim Pausieren/Abschliessen und laufend ueber extendOverruns()).
 *
 * Die Methoden speichern selbst (flush + commit).
 */
class TimeTracker
{
    /** Eine laufende Arbeit wird in diesen Schritten verlaengert. */
    private const OVERRUN_STEP_MINUTES = 1;

    public function __construct(
        private readonly TimeEntryRepository $entries,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly ScheduleShifter $shifter,
    ) {
    }

    /**
     * Arbeit starten bzw. fortsetzen. Die Zeit laeuft fuer den, der startet
     * (zustaendige oder zweite Person) – Chef und Sekretaerin starten sie fuer
     * den Zustaendigen.
     */
    public function start(User $user, Job $job): Job
    {
        $this->em->wrapInTransaction(function () use ($user, $job): void {
            $this->em->refresh($job, LockMode::PESSIMISTIC_WRITE);
            if ($job->isDone()) {
                throw new WorkflowException('Diese Arbeit ist bereits abgeschlossen.');
            }

            $worker = $this->workerFor($user, $job);
            $this->em->refresh($worker, LockMode::PESSIMISTIC_WRITE);
            $now = $this->now();
            $this->assertNotAfterHours($worker);

            foreach ($this->runningOf($worker, $now) as $running) {
                if ($running->getJob() === $job) {
                    return; // laeuft bereits – doppelter Klick
                }
                $running->stop($now); // andere Arbeit wird pausiert
            }

            if (!$job->isScheduled()) {
                // Arbeiter stempeln nur an, was bei ihnen im Kalender steht.
                if (!$user->getRole()->plans()) {
                    throw new WorkflowException('Diese Arbeit steht noch nicht in deinem Kalender – anstempeln geht erst, wenn sie eingeplant ist.');
                }
                $this->scheduleFromNow($job, $worker);
            }
            $this->rememberPlannedMinutes($job);
            $this->em->persist(new TimeEntry($worker, $job, $now));
            $job->markInProgress();
        });

        return $job;
    }

    /** Ab jetzt (vor Arbeitsbeginn: ab Arbeitsbeginn) in den Kalender der Person. */
    public function scheduleFromNow(Job $job, User $worker): void
    {
        $from = WorkingHours::nextWorkingMoment($this->now(), $worker->workingDays());
        $job->schedule($from->setTime((int) $from->format('H'), (int) $from->format('i')));
    }

    /**
     * Nach Feierabend und am Wochenende startet keine Zeit (vor Arbeitsbeginn
     * schon – sie zaehlt ab dem Start).
     *
     * @throws WorkflowException
     */
    public function assertNotAfterHours(User $worker): void
    {
        $now = $this->now();
        $days = $worker->workingDays();
        $dayEnd = WorkingHours::dayEnd($now, $days);
        if (null === $dayEnd || $now >= $dayEnd) {
            throw new WorkflowException(sprintf('Feierabend – die Zeiterfassung startet erst wieder zur Arbeitszeit (%s).', WorkingHours::summary($days)));
        }
    }

    /** Fuer wen laeuft die Zeit? Die Planung startet fuer den Zustaendigen. */
    private function workerFor(User $user, Job $job): User
    {
        $assignee = $job->getAssignee();
        if (null === $assignee) {
            throw new WorkflowException('Diese Arbeit ist noch niemandem zugeteilt. Bitte zuerst einen Arbeiter zuteilen.');
        }
        if ($job->involves($user)) {
            return $user;
        }
        if ($user->getRole()->plans()) {
            return $assignee;
        }

        throw new WorkflowException('Nur der zugeteilte Arbeiter kann diese Arbeit starten.');
    }

    /**
     * Laufende Abschnitte dieser Arbeit beenden – fuer eine eingeteilte Person
     * ($by) nur ihren eigenen, fuer die Planung alle. Ohne laufenden
     * Abschnitt: keine Aenderung.
     */
    public function pause(Job $job, ?User $by = null): Job
    {
        $this->em->wrapInTransaction(function () use ($job, $by): void {
            $this->em->refresh($job, LockMode::PESSIMISTIC_WRITE);
            $now = $this->now();
            $own = null !== $by && !$by->getRole()->plans() && $job->involves($by) ? $by : null;
            $this->extendToEnd($job, $this->stopRunningOf($job, $now, $own));
            // Selbst pausiert – auch in der Mittagspause: danach nicht von selbst weiterlaufen.
            foreach ($job->getTimeEntries() as $entry) {
                if (null === $own || $entry->getUser() === $own) {
                    $entry->keepPaused();
                }
            }
        });

        return $job;
    }

    /**
     * Arbeit abschliessen: laufenden Abschnitt beenden, Status und
     * Abschlusszeit setzen. Wurde nie gestartet, entsteht keine Ist-Zeit.
     */
    public function complete(Job $job): Job
    {
        $this->em->wrapInTransaction(function () use ($job): void {
            $this->em->refresh($job, LockMode::PESSIMISTIC_WRITE);

            if ($job->isDone()) {
                throw new WorkflowException('Diese Arbeit ist bereits abgeschlossen.');
            }

            $now = $this->now();
            $this->extendToEnd($job, $this->stopRunningOf($job, $now));
            $job->complete($now);
        });

        return $job;
    }

    /** Ausdrueckliche Wiedereroeffnung einer abgeschlossenen Arbeit. */
    public function reopen(Job $job): Job
    {
        $this->em->wrapInTransaction(function () use ($job): void {
            $this->em->refresh($job, LockMode::PESSIMISTIC_WRITE);
            $job->reopen();
        });

        return $job;
    }

    /** Laufenden Abschnitt des Arbeiters beenden (egal bei welcher Arbeit). */
    public function stop(User $user): ?TimeEntry
    {
        return $this->em->wrapInTransaction(function () use ($user): ?TimeEntry {
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $now = $this->now();
            $stopped = null;
            foreach ($this->runningOf($user, $now) as $running) {
                $stopped = $running->stop($now);
            }

            return $stopped;
        });
    }

    /**
     * Beendet alle vergessenen Abschnitte (z. B. per Cronjob).
     *
     * @return int Anzahl beendeter Abschnitte
     */
    public function closeStale(): int
    {
        return $this->em->wrapInTransaction(function (): int {
            $now = $this->now();
            $closed = 0;
            foreach ($this->entries->findAllRunning() as $entry) {
                $closed += $entry->closeIfStale($now) ? 1 : 0;
            }

            return $closed;
        });
    }

    /**
     * Abschnitte, die von selbst enden (Mittagspause, abends), beenden und
     * laufende Arbeiten, deren Termin schon vorbei ist, bis zur naechsten
     * Minute verlaengern; danach geplante Arbeiten rutschen nach
     * hinten. Aufgerufen beim Laden des Kalenders und per Cronjob.
     *
     * @return list<Job> die verlaengerten Arbeiten
     */
    public function extendOverruns(): array
    {
        $this->resumeAfterBreaks();
        $now = $this->now();
        $until = $this->nextStep($now);
        $extended = [];
        $closed = false;
        foreach ($this->entries->findAllRunning() as $entry) {
            // Mittagspause bzw. abends: die Zeit ist von selbst stehen geblieben.
            if ($entry->closeIfStale($now)) {
                $closed = true;
                continue;
            }
            $job = $entry->getJob();
            $end = $job->getEndsAt();
            if (null !== $end && $now >= $end && !\in_array($job, $extended, true)) {
                // Nie ueber das Ende der laufenden Zeit hinaus (Pause, Feierabend).
                $this->extend($job, min($until, $entry->autoCloseAt()));
                $extended[] = $job;
            }
        }
        if ($closed || [] !== $extended) {
            $this->em->flush();
        }

        return $extended;
    }

    /**
     * Nach der Mittagspause laeuft die Zeit von selbst weiter: Fuer jeden
     * Abschnitt, der heute zu Beginn einer Pause von selbst endete, beginnt
     * zum Pausenende ein neuer – sofern die Person seitdem nichts begonnen
     * hat, die Arbeit nicht abgeschlossen ist und noch Arbeitszeit ist.
     *
     * @return int Anzahl fortgesetzter Arbeiten
     */
    public function resumeAfterBreaks(): int
    {
        $now = $this->now();
        $resumed = 0;
        foreach ($this->entries->findAutoClosedSince($now->setTime(0, 0)) as $entry) {
            $break = $entry->breakToResumeAfter();
            $user = $entry->getUser();
            $job = $entry->getJob();
            $dayEnd = null === $user ? null : WorkingHours::dayEnd($now, $user->workingDays());
            if (null === $break || null === $user || null === $dayEnd || $now < $break[1] || $now >= $dayEnd
                || $job->isDone() || $this->entries->hasStartedSince($user, $break[0])) {
                continue;
            }
            $this->em->persist(new TimeEntry($user, $job, $break[1]));
            $job->markInProgress();
            $this->em->flush(); // sofort, damit hasStartedSince den neuen Abschnitt sieht
            ++$resumed;
        }

        return $resumed;
    }

    /**
     * Pausierte Arbeit zurueck in die To-do-Liste: Termin entfernen, erfasste
     * Zeit bleibt. Beim naechsten Einplanen zaehlt nur noch die Restzeit.
     */
    public function toTodo(Job $job, User $by): Job
    {
        $this->em->wrapInTransaction(function () use ($job, $by): void {
            $this->em->refresh($job, LockMode::PESSIMISTIC_WRITE);
            if ($job->isDone()) {
                throw new WorkflowException('Diese Arbeit ist bereits abgeschlossen.');
            }
            if ($job->isRunning()) {
                throw new WorkflowException('Die Zeit läuft noch. Bitte zuerst pausieren.');
            }
            if (!$by->getRole()->plans() && !$job->isStarted()) {
                throw new WorkflowException('Nur eine begonnene, pausierte Arbeit kann zurück in die To-do-Liste.');
            }
            foreach ($job->getTimeEntries() as $entry) {
                $entry->keepPaused(); // nach der Mittagspause nicht wieder anlaufen
            }
            $job->unschedule();
        });

        return $job;
    }

    /** Termin bis zum Ende der eben gestoppten Zeit verlaengern (nichts gestoppt: nichts). */
    private function extendToEnd(Job $job, ?\DateTimeImmutable $end): void
    {
        if (null !== $end) {
            $this->extend($job, $end);
        }
    }

    /** Termin bis $until verlaengern und Folgearbeiten nach hinten schieben. */
    private function extend(Job $job, \DateTimeImmutable $until): void
    {
        $previousEnd = $job->getEndsAt();
        if (null !== $previousEnd && $job->extendEndTo($until)) {
            $this->shifter->pushAfterOverrun($job, $previousEnd);
        }
    }

    /** Ohne angegebene Dauer gilt beim ersten Start die des Termins. */
    private function rememberPlannedMinutes(Job $job): void
    {
        $minutes = $job->getWorkMinutes();
        if (null === $job->getPlannedMinutes() && null !== $minutes && 0 === $job->getActualSeconds()) {
            $job->setPlannedMinutes(min(Job::MAX_WORK_MINUTES, max(1, $minutes)));
        }
    }

    /** Naechste volle Viertelstunde nach $now (immer spaeter als $now). */
    private function nextStep(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $step = self::OVERRUN_STEP_MINUTES * 60;

        return $now->setTimestamp(intdiv($now->getTimestamp(), $step) * $step + $step);
    }

    /**
     * Laufende Abschnitte beenden (am Feierabend bzw. Pausenbeginn gekappt).
     *
     * @return \DateTimeImmutable|null das spaeteste Ende – null, wenn nichts lief
     */
    private function stopRunningOf(Job $job, \DateTimeImmutable $now, ?User $only = null): ?\DateTimeImmutable
    {
        $latest = null;
        foreach ($this->entries->findRunningForJob($job) as $entry) {
            if (null === $only || $entry->getUser() === $only) {
                $end = $entry->stop($now)->getEndedAt();
                $latest = null === $latest || $end > $latest ? $end : $latest;
            }
        }

        return $latest;
    }

    /**
     * Laufende Abschnitte des Arbeiters; vergessene werden dabei an der
     * Kappungsgrenze beendet und nicht mehr geliefert.
     *
     * @return list<TimeEntry>
     */
    private function runningOf(User $user, \DateTimeImmutable $now): array
    {
        $running = [];
        foreach ($this->entries->findAllRunning($user) as $entry) {
            if (!$entry->closeIfStale($now)) {
                $running[] = $entry;
            }
        }

        return $running;
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }
}
