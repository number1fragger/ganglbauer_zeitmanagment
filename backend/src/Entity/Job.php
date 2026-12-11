<?php

namespace App\Entity;

use App\Enum\JobStatus;
use App\Enum\Priority;
use App\Exception\InvalidInputException;
use App\Exception\WorkflowException;
use App\Repository\JobRepository;
use App\Util\LocalTime;
use App\Util\WorkingHours;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Eine Arbeit (Aufgabe) in der Werkstatt.
 *
 * Zwei Zeitangaben werden strikt getrennt:
 *  - Termin im Kalender (startsAt/endsAt, optional) – wann die Arbeit eingeplant ist,
 *    darf mehrere Tage umfassen
 *  - Ist-Zeit (Summe der TimeEntry-Abschnitte) – wie lange tatsaechlich gearbeitet wurde
 *
 * Die Dauer eines Termins wird nicht gespeichert, sondern aus Beginn und Ende
 * nach den regulaeren Arbeitszeiten berechnet (getWorkMinutes, siehe
 * WorkingHours) – so koennen Dauer und Termin nie auseinanderlaufen.
 * Ohne Termin ist die Arbeit eine reine Aufgabe (To-do) in der Seitenleiste
 * neben dem Kalender.
 *
 * Neben dem zustaendigen Mitarbeiter (assignee) kann eine zweite Person
 * (Arbeiter oder Lehrling) mitarbeiten (Feld apprentice, historisch so
 * benannt) – sie erfasst ihre eigene Zeit, die Zustaendigkeit bleibt.
 * Das Einplanen startet keine Zeiterfassung, das Ausplanen loescht keine.
 */
#[ORM\Entity(repositoryClass: JobRepository::class)]
#[ORM\Index(name: 'idx_job_schedule', columns: ['starts_at', 'ends_at'])]
#[ORM\Index(name: 'idx_job_assignee_status', columns: ['assignee_id', 'status'])]
#[ORM\Index(name: 'idx_job_apprentice', columns: ['apprentice_id'])]
class Job
{
    /**
     * Standardlaenge eines Kalenderblocks (Arbeitsminuten), wenn beim
     * Einplanen weder Ende noch Dauer angegeben wird (z. B. per Drag & Drop).
     */
    public const DEFAULT_SLOT_MINUTES = 60;

    /** Restzeit einer begonnenen Arbeit, die schon laenger lief als geplant. */
    public const MIN_REMAINING_MINUTES = 15;

    /** Obergrenze fuer eine angegebene Dauer (rund drei Monate Arbeitszeit). */
    public const MAX_WORK_MINUTES = 60 * 8 * 60;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['job:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Groups(['job:read'])]
    private string $title = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['job:read'])]
    private ?string $description = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['job:read'])]
    private ?string $customer = null;

    #[ORM\Column(type: 'string', length: 20, enumType: Priority::class)]
    #[Groups(['job:read'])]
    private Priority $priority = Priority::Medium;

    #[ORM\Column(type: 'string', length: 20, enumType: JobStatus::class)]
    #[Groups(['job:read'])]
    private JobStatus $status = JobStatus::Open;

    /** Termin: Beginn im Kalender (optional). */
    #[ORM\Column(nullable: true)]
    #[Groups(['job:read'])]
    private ?\DateTimeImmutable $startsAt = null;

    /** Termin: Ende im Kalender (optional, darf an einem spaeteren Tag liegen). */
    #[ORM\Column(nullable: true)]
    #[Groups(['job:read'])]
    private ?\DateTimeImmutable $endsAt = null;

    /** Geplante Arbeitszeit in Minuten (optional) – Standarddauer beim Einplanen ohne Ende. */
    #[ORM\Column(nullable: true)]
    #[Groups(['job:read'])]
    private ?int $plannedMinutes = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['job:read'])]
    private ?User $assignee = null;

    /** Optional: zweite Person (Arbeiter oder Lehrling), die mitarbeitet. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['job:read'])]
    private ?User $apprentice = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['job:read'])]
    private ?\DateTimeImmutable $completedAt = null;

    /**
     * Abgeschlossene Arbeit ausgeblendet (fuer alle): sie verschwindet aus
     * Kalender, "Meine Arbeit" und Aufgaben und steht unter "Ausgeblendet".
     */
    #[ORM\Column(nullable: true)]
    #[Groups(['job:read'])]
    private ?\DateTimeImmutable $hiddenAt = null;

    #[ORM\Column]
    #[Groups(['job:read'])]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, TimeEntry> */
    #[ORM\OneToMany(targetEntity: TimeEntry::class, mappedBy: 'job', orphanRemoval: true)]
    #[ORM\OrderBy(['startedAt' => 'ASC'])]
    #[Groups(['job:entries'])]
    private Collection $timeEntries;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->timeEntries = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = trim($title);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $description = null !== $description ? trim($description) : null;
        $this->description = '' === $description ? null : $description;

        return $this;
    }

    public function getCustomer(): ?string
    {
        return $this->customer;
    }

    public function setCustomer(?string $customer): static
    {
        $customer = null !== $customer ? trim($customer) : null;
        $this->customer = '' === $customer ? null : $customer;

        return $this;
    }

    public function getPriority(): Priority
    {
        return $this->priority;
    }

    public function setPriority(Priority $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    public function getStatus(): JobStatus
    {
        return $this->status;
    }

    public function isDone(): bool
    {
        return JobStatus::Done === $this->status;
    }

    /** Wurde schon einmal daran gearbeitet? */
    #[Groups(['job:read'])]
    public function isStarted(): bool
    {
        return !$this->timeEntries->isEmpty();
    }

    // ---- Planung ----------------------------------------------------------

    /**
     * Termin festlegen (Beginn, optional Ende). Ohne Ende bekommt der
     * Kalenderblock die geplante Arbeitszeit (plannedMinutes), sonst die
     * Standardlaenge DEFAULT_SLOT_MINUTES. Beginn bzw. Ende in einer Pause
     * werden an deren Rand gelegt (WorkingHours::fitAroundBreaks).
     */
    public function schedule(\DateTimeImmutable $startsAt, ?\DateTimeImmutable $endsAt = null): static
    {
        $startsAt = LocalTime::of($startsAt);
        $endsAt = LocalTime::of($endsAt ?? self::defaultEndFor($startsAt, $this->getRemainingMinutes() ?? $this->plannedMinutes, $this->workingDays()));

        if ($endsAt <= $startsAt) {
            throw new InvalidInputException('Das Ende des Termins muss nach dem Beginn liegen.');
        }
        // Kein Termin beginnt oder endet in der Mittagspause.
        [$startsAt, $endsAt] = WorkingHours::fitAroundBreaks($startsAt, $endsAt, $this->workingDays());

        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;

        return $this;
    }

    /**
     * Termin aus Beginn und Dauer (Arbeitszeit in Minuten): Mittagspause,
     * Feierabend und Wochenenden werden uebersprungen (siehe WorkingHours).
     */
    public function scheduleFor(\DateTimeImmutable $startsAt, int $workMinutes): static
    {
        if ($workMinutes <= 0) {
            throw new InvalidInputException('Die Dauer muss größer als 0 sein.');
        }

        return $this->schedule($startsAt, WorkingHours::endFor($startsAt, $workMinutes, $this->workingDays()));
    }

    /**
     * Ende eines Termins ohne Angabe von Ende oder Dauer: geplante Arbeitszeit oder Standardlaenge.
     *
     * @param array<int, array{0: string, 1: string}>|null $days Arbeitstage der Person (null = Werkstatt)
     */
    public static function defaultEndFor(\DateTimeImmutable $startsAt, ?int $plannedMinutes = null, ?array $days = null): \DateTimeImmutable
    {
        return WorkingHours::endFor($startsAt, $plannedMinutes ?? self::DEFAULT_SLOT_MINUTES, $days);
    }

    /**
     * Es zaehlt die Arbeitszeit der zustaendigen Person (Teilzeit, siehe
     * User::$workDays) – ohne Zustaendigen die der Werkstatt.
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    public function workingDays(): ?array
    {
        return $this->assignee?->workingDays();
    }

    public function getPlannedMinutes(): ?int
    {
        return $this->plannedMinutes;
    }

    public function setPlannedMinutes(?int $plannedMinutes): static
    {
        if (null !== $plannedMinutes && ($plannedMinutes < 1 || $plannedMinutes > self::MAX_WORK_MINUTES)) {
            throw new InvalidInputException('Die geplante Dauer ist ungültig.');
        }

        $this->plannedMinutes = $plannedMinutes;

        return $this;
    }

    /** Termin entfernen – die Arbeit bleibt als Aufgabe erhalten. */
    public function unschedule(): static
    {
        $this->startsAt = null;
        $this->endsAt = null;

        return $this;
    }

    #[Groups(['job:read'])]
    public function isScheduled(): bool
    {
        return null !== $this->startsAt && null !== $this->endsAt;
    }

    /** Verschiebt den Termin, ohne die Dauer zu aendern. */
    public function shiftBy(int $minutes): static
    {
        $this->startsAt = $this->startsAt?->modify(sprintf('%+d minutes', $minutes));
        $this->endsAt = $this->endsAt?->modify(sprintf('%+d minutes', $minutes));

        return $this;
    }

    /**
     * Verlaengert den Termin bis $end, wenn die Arbeit laenger dauert als
     * geplant. Endet sie in einer Pause, gilt die Pause als belegt (Ende =
     * Pausenende), damit danach nichts frueher eingeplant wird.
     *
     * @return bool ob sich das Ende geaendert hat
     */
    public function extendEndTo(\DateTimeImmutable $end): bool
    {
        $end = LocalTime::of($end);
        $end = WorkingHours::breakAt($end, true, $this->workingDays())[1] ?? $end;
        if (null === $this->startsAt || null === $this->endsAt || $end <= $this->endsAt) {
            return false;
        }

        $this->endsAt = $end;

        return true;
    }

    /**
     * Noch offene Arbeitszeit einer begonnenen Arbeit: geplante Stunden (sonst
     * die Arbeitszeit des Termins) minus erfasste Zeit, mindestens
     * MIN_REMAINING_MINUTES. Wird eine pausierte Arbeit verschoben, braucht
     * der neue Termin nur noch so lange. null, solange nichts erfasst ist.
     */
    #[Groups(['job:read'])]
    public function getRemainingMinutes(): ?int
    {
        $planned = $this->plannedMinutes ?? $this->getWorkMinutes();
        if (null === $planned || 0 === $this->getActualSeconds()) {
            return null;
        }

        return max(self::MIN_REMAINING_MINUTES, $planned - $this->getActualMinutes());
    }

    /** Kuerzt den Termin auf das tatsaechliche Ende (nach frueherem Abschluss). */
    public function trimEndTo(\DateTimeImmutable $end): static
    {
        $end = LocalTime::of($end);

        if (null !== $this->startsAt && null !== $this->endsAt && $end > $this->startsAt && $end < $this->endsAt) {
            $this->endsAt = $end;
        }

        return $this;
    }

    public function getStartsAt(): ?\DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): ?\DateTimeImmutable
    {
        return $this->endsAt;
    }

    /** Dauer des Termins im Kalender – nicht zu verwechseln mit der Arbeitszeit. */
    #[Groups(['job:read'])]
    public function getCalendarMinutes(): ?int
    {
        if (!$this->isScheduled()) {
            return null;
        }

        return intdiv($this->endsAt->getTimestamp() - $this->startsAt->getTimestamp(), 60);
    }

    /**
     * Geplante Dauer = Arbeitszeit innerhalb des Termins (ohne Mittagspause,
     * Abende und Wochenenden); beginnt der Termin ausserhalb der Arbeitszeit,
     * die Uhrzeit. null ohne Termin.
     */
    #[Groups(['job:read'])]
    public function getWorkMinutes(): ?int
    {
        if (!$this->isScheduled()) {
            return null;
        }

        return WorkingHours::durationMinutes($this->startsAt, $this->endsAt, $this->workingDays());
    }

    public function getAssignee(): ?User
    {
        return $this->assignee;
    }

    /**
     * Zustaendig sein koennen nur Arbeiter und Lehrlinge – Chef, Sekretaerin
     * und das Uebersichts-Konto bekommen keine Arbeiten. Eine schon
     * bestehende Zuteilung bleibt beim Bearbeiten erhalten.
     */
    public function setAssignee(?User $assignee): static
    {
        if (null !== $assignee && $assignee !== $this->assignee && !$assignee->getRole()->worksInWorkshop()) {
            throw new InvalidInputException(sprintf('%s (%s) bekommt keine Arbeiten zugeteilt. Bitte einen Arbeiter oder Lehrling wählen.', $assignee->getFullName(), $assignee->getRole()->label()));
        }

        $this->assignee = $assignee;

        return $this;
    }

    public function isAssignedTo(User $user): bool
    {
        return null !== $this->assignee && $this->assignee->getId() === $user->getId();
    }

    public function getApprentice(): ?User
    {
        return $this->apprentice;
    }

    /**
     * Zweite Person zuordnen bzw. entfernen (null). Nur Arbeiter und Lehrlinge –
     * geprueft hier, damit es keinen Weg daran vorbei gibt. Eine bestehende
     * Zuordnung bleibt beim Bearbeiten erhalten.
     */
    public function setApprentice(?User $apprentice): static
    {
        if (null !== $apprentice && $apprentice !== $this->apprentice && !$apprentice->getRole()->worksInWorkshop()) {
            throw new InvalidInputException(sprintf('%s (%s) kann nicht als zweite Person eingetragen werden. Bitte einen Arbeiter oder Lehrling wählen.', $apprentice->getFullName(), $apprentice->getRole()->label()));
        }

        $this->apprentice = $apprentice;

        return $this;
    }

    public function hasApprentice(User $user): bool
    {
        return null !== $this->apprentice && $this->apprentice->getId() === $user->getId();
    }

    /** Zustaendig oder als zweite Person dabei. */
    public function involves(User $user): bool
    {
        return $this->isAssignedTo($user) || $this->hasApprentice($user);
    }

    /**
     * Alle eingeteilten Personen (zustaendig + zweite Person).
     *
     * @return list<User>
     */
    public function getPeople(): array
    {
        return array_values(array_filter([$this->assignee, $this->apprentice]));
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getHiddenAt(): ?\DateTimeImmutable
    {
        return $this->hiddenAt;
    }

    /** Abgeschlossene Arbeit ausblenden – nur abgeschlossene. */
    public function hide(?\DateTimeImmutable $at = null): static
    {
        if (!$this->isDone()) {
            throw new WorkflowException('Nur abgeschlossene Aufträge können ausgeblendet werden.');
        }

        $this->hiddenAt ??= LocalTime::of($at ?? new \DateTimeImmutable());

        return $this;
    }

    /** Wieder einblenden. */
    public function unhide(): static
    {
        $this->hiddenAt = null;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    // ---- Arbeitsablauf ----------------------------------------------------
    // Die Zeitabschnitte verwaltet der TimeTracker; hier stehen nur die
    // Zustandswechsel und ihre Regeln.

    /** Es wird (wieder) daran gearbeitet. */
    public function markInProgress(): static
    {
        if ($this->isDone()) {
            throw new WorkflowException('Diese Arbeit ist bereits abgeschlossen.');
        }

        $this->status = JobStatus::InProgress;

        return $this;
    }

    /**
     * F4 – Arbeit abschliessen. Laufende Abschnitte muss der Aufrufer
     * vorher beenden (TimeTracker::complete), sonst wird abgelehnt.
     */
    public function complete(?\DateTimeImmutable $at = null): static
    {
        if ($this->isDone()) {
            throw new WorkflowException('Diese Arbeit ist bereits abgeschlossen.');
        }

        if ($this->isRunning()) {
            throw new WorkflowException('Bitte zuerst die laufende Zeiterfassung beenden.');
        }

        $this->status = JobStatus::Done;
        $this->completedAt = LocalTime::of($at ?? new \DateTimeImmutable());

        return $this;
    }

    /** Ausdrueckliche Wiedereroeffnung; die erfasste Zeit bleibt erhalten. */
    public function reopen(): static
    {
        if (!$this->isDone()) {
            throw new WorkflowException('Diese Arbeit ist nicht abgeschlossen.');
        }

        $this->status = $this->isStarted() ? JobStatus::InProgress : JobStatus::Open;
        $this->completedAt = null;
        $this->hiddenAt = null;

        return $this;
    }

    // ---- Ist-Zeit ---------------------------------------------------------

    /** @return Collection<int, TimeEntry> */
    public function getTimeEntries(): Collection
    {
        return $this->timeEntries;
    }

    public function addTimeEntry(TimeEntry $entry): static
    {
        if (!$this->timeEntries->contains($entry)) {
            $this->timeEntries->add($entry);
            $entry->setJob($this);
        }

        return $this;
    }

    /** Summe aller Arbeitsabschnitte in Sekunden. */
    #[Groups(['job:read'])]
    public function getActualSeconds(): int
    {
        $total = 0;
        foreach ($this->timeEntries as $entry) {
            $total += $entry->getDurationSeconds();
        }

        return $total;
    }

    /** Tatsaechlich gearbeitete Zeit in vollen Minuten. */
    #[Groups(['job:read'])]
    public function getActualMinutes(): int
    {
        return intdiv($this->getActualSeconds(), 60);
    }

    public function getRunningEntry(): ?TimeEntry
    {
        foreach ($this->timeEntries as $entry) {
            if ($entry->isRunning()) {
                return $entry;
            }
        }

        return null;
    }

    #[Groups(['job:read'])]
    public function isRunning(): bool
    {
        return null !== $this->getRunningEntry();
    }

    /**
     * Fuer wen laeuft gerade Zeit? Mit zweiter Person koennen zwei Abschnitte
     * gleichzeitig laufen – das Frontend zeigt Starten/Pausieren je Person.
     *
     * @return list<int>
     */
    #[Groups(['job:read'])]
    public function getRunningUserIds(): array
    {
        $ids = [];
        foreach ($this->timeEntries as $entry) {
            if ($entry->isRunning() && null !== $id = $entry->getUser()?->getId()) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    /** Begonnen, aber gerade wird nicht daran gearbeitet. */
    #[Groups(['job:read'])]
    public function isPaused(): bool
    {
        return JobStatus::InProgress === $this->status && !$this->isRunning();
    }

    /** Beginn des laufenden Abschnitts – fuer die Live-Uhr im Frontend. */
    #[Groups(['job:read'])]
    public function getRunningSince(): ?\DateTimeImmutable
    {
        return $this->getRunningEntry()?->getStartedAt();
    }

    /** Hier stoppt die laufende Zeit von selbst (Mittagspause bzw. abends) – die Live-Uhr haelt dort an. */
    #[Groups(['job:read'])]
    public function getRunningUntil(): ?\DateTimeImmutable
    {
        return $this->getRunningEntry()?->autoCloseAt();
    }

    /**
     * Wer laeuft nach der Mittagspause von selbst weiter? userId => Pausenende.
     * Gilt fuer Abschnitte, die zu Beginn der Pause von selbst endeten, solange
     * die Person danach an dieser Arbeit nichts Neues begonnen hat.
     *
     * @return array<int, \DateTimeImmutable>
     */
    public function resumesAfterBreak(): array
    {
        if ($this->isDone()) {
            return [];
        }
        $resumes = [];
        foreach ($this->timeEntries as $entry) {
            $id = $entry->getUser()?->getId();
            $break = $entry->breakToResumeAfter();
            if (null === $id || null === $break) {
                continue;
            }
            foreach ($this->timeEntries as $later) {
                if ($later->getUser()?->getId() === $id && $later->getStartedAt() >= $break[0]) {
                    continue 2;
                }
            }
            $resumes[$id] = $break[1];
        }

        return $resumes;
    }

    /** Laeuft nach der Mittagspause von selbst weiter um … (null: nein). */
    #[Groups(['job:read'])]
    public function getResumesAt(): ?\DateTimeImmutable
    {
        $times = $this->resumesAfterBreak();

        return [] === $times ? null : min($times);
    }

    /** @return list<int> */
    #[Groups(['job:read'])]
    public function getResumingUserIds(): array
    {
        return array_keys($this->resumesAfterBreak());
    }

    /** Erster tatsaechlicher Arbeitsbeginn. */
    #[Groups(['job:read'])]
    public function getFirstStartedAt(): ?\DateTimeImmutable
    {
        $first = null;
        foreach ($this->timeEntries as $entry) {
            if (null === $first || $entry->getStartedAt() < $first) {
                $first = $entry->getStartedAt();
            }
        }

        return $first;
    }

    #[Groups(['job:read'])]
    public function getEntryCount(): int
    {
        return $this->timeEntries->count();
    }

    /** An wie vielen verschiedenen Tagen daran gearbeitet wurde. */
    #[Groups(['job:read'])]
    public function getWorkedDays(): int
    {
        $days = [];
        foreach ($this->timeEntries as $entry) {
            $days[$entry->getStartedAt()->format('Y-m-d')] = true;
        }

        return \count($days);
    }
}
