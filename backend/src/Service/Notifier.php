<?php

namespace App\Service;

use App\Entity\Job;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Repository\TimeEntryRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Legt Meldungen an:
 *  - "Neue Arbeit": eine Person wurde einer Arbeit neu zugeteilt (zustaendig
 *    oder als zweite Person) – nicht, wenn sie das selbst getan hat.
 *  - "Zeitueberschreitung": eine laufende Arbeit dauert laenger als geplant –
 *    einmal pro Arbeit an Chef, Sekretaerin und die eingeteilten Personen.
 */
class Notifier
{
    private const DAYS = [1 => 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NotificationRepository $notifications,
        private readonly UserRepository $users,
        private readonly TimeEntryRepository $entries,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Personen der Arbeit vor einer Aenderung – fuer newlyAssigned(). @return list<int> */
    public static function peopleIds(Job $job): array
    {
        return array_map(static fn (User $user): int => (int) $user->getId(), $job->getPeople());
    }

    /**
     * Meldet allen, die seit $before neu bei der Arbeit sind, die neue Arbeit.
     * Speichert selbst.
     *
     * @param list<int> $before
     */
    public function newlyAssigned(Job $job, array $before, ?User $actor): void
    {
        $added = false;
        foreach ($job->getPeople() as $person) {
            if (\in_array($person->getId(), $before, true) || $person === $actor || $job->isDone()) {
                continue;
            }
            $role = $job->hasApprentice($person) ? ' (als zweite Person)' : '';
            $this->add($person, Notification::NEW_JOB, sprintf('Neue Arbeit%s: %s · %s', $role, $job->getTitle(), $this->when($job)), $job);
            $added = true;
        }
        if ($added) {
            $this->em->flush();
        }
    }

    /** Laufende Arbeiten, die die geplante Zeit ueberschritten haben, einmalig melden. */
    public function checkOverruns(): void
    {
        $now = $this->clock->now();
        $added = false;
        $planners = null;
        $seen = [];
        foreach ($this->entries->findAllRunning() as $entry) {
            $job = $entry->getJob();
            $planned = $job->getPlannedMinutes() ?? $job->getWorkMinutes();
            if (isset($seen[$job->getId()]) || null === $planned || self::workedMinutes($job, $now) <= $planned) {
                continue;
            }
            $seen[$job->getId()] = true;
            if ($this->notifications->existsFor($job, Notification::OVERRUN)) {
                continue;
            }

            $who = $job->getAssignee()?->getFullName();
            $message = sprintf('Zeit überschritten: %s%s – geplant %s', $job->getTitle(), null !== $who ? " ($who)" : '', self::duration($planned));
            $planners ??= $this->users->findPlanners();
            $recipients = [];
            foreach ([...$planners, ...$job->getPeople()] as $user) {
                $recipients[(int) $user->getId()] = $user;
            }
            foreach ($recipients as $user) {
                $this->add($user, Notification::OVERRUN, $message, $job);
            }
            $added = true;
        }
        if ($added) {
            $this->em->flush();
        }
    }

    /** "2 h 30 min", "45 min", "3 h". */
    public static function duration(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            0 === $hours => "$rest min",
            0 === $rest => "$hours h",
            default => "$hours h $rest min",
        };
    }

    /** Gearbeitete volle Minuten bis $now. */
    private static function workedMinutes(Job $job, \DateTimeImmutable $now): int
    {
        $seconds = 0;
        foreach ($job->getTimeEntries() as $entry) {
            $seconds += $entry->getDurationSeconds($now);
        }

        return intdiv($seconds, 60);
    }

    private function add(User $user, string $type, string $message, Job $job): void
    {
        $this->em->persist(new Notification($user, $type, $message, $job, $this->clock->now()));
    }

    private function when(Job $job): string
    {
        $start = $job->getStartsAt();

        return null === $start ? 'ohne Termin' : self::DAYS[(int) $start->format('N')].' '.$start->format('d.m. H:i');
    }
}
