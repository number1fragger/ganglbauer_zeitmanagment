<?php

namespace App\Tests\Unit;

use App\Entity\Job;
use App\Entity\TimeEntry;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class TimeEntryTest extends TestCase
{
    public function testDurationOfClosedEntry(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 08:00:00'))
            ->stop(new \DateTimeImmutable('2026-01-07 11:30:00'));

        self::assertSame(210, $entry->getDurationMinutes());
        self::assertSame(210 * 60, $entry->getDurationSeconds());
        self::assertFalse($entry->isRunning());
        self::assertFalse($entry->isAutoClosed());
    }

    /** Start und sofortiger Stopp (Doppelklick) erzeugen keine kuenstliche Arbeitszeit. */
    public function testStoppingImmediatelyCountsNothing(): void
    {
        $start = new \DateTimeImmutable('2026-01-07 08:00:00');

        self::assertSame(0, $this->entry($start)->stop($start)->getDurationSeconds());
    }

    public function testEndBeforeStartIsClampedToZero(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 08:00:00'))
            ->stop(new \DateTimeImmutable('2026-01-07 07:00:00'));

        self::assertSame(0, $entry->getDurationSeconds());
    }

    public function testStoppingTwiceKeepsTheFirstEnd(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 08:00:00'))
            ->stop(new \DateTimeImmutable('2026-01-07 09:00:00'))
            ->stop(new \DateTimeImmutable('2026-01-07 11:00:00'));

        self::assertSame(60, $entry->getDurationMinutes());
    }

    public function testRunningEntryCountsUntilNow(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 13:00:00'));

        self::assertTrue($entry->isRunning());
        self::assertSame(90 * 60, $entry->getDurationSeconds(new \DateTimeImmutable('2026-01-07 14:30:00')));
    }

    /** Mittags stoppt die Zeit von selbst – die Pause zaehlt nie als Arbeitszeit. */
    public function testRunningTimeStopsAtLunch(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 08:00:00')); // Mittwoch

        self::assertSame('2026-01-07 12:00', $entry->autoCloseAt()->format('Y-m-d H:i'));
        self::assertSame(4 * 3600, $entry->getDurationSeconds(new \DateTimeImmutable('2026-01-07 12:40:00')));
        self::assertFalse($entry->closeIfStale(new \DateTimeImmutable('2026-01-07 11:59:00')));
        self::assertTrue($entry->closeIfStale(new \DateTimeImmutable('2026-01-07 12:01:00')));
        self::assertTrue($entry->isAutoClosed());
        self::assertSame('2026-01-07 12:00', $entry->getEndedAt()?->format('Y-m-d H:i'));
    }

    public function testStartedDuringLunchRunsUntilFeierabend(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 12:20:00'));

        self::assertSame('2026-01-07 17:00', $entry->autoCloseAt()->format('Y-m-d H:i'));
    }

    /** Freitag ohne Mittagspause – die Zeit laeuft durch bis zum Feierabend um 13:15. */
    public function testFridayHasNoLunchStopButStopsAtFeierabend(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-09 08:00:00'));

        self::assertFalse($entry->closeIfStale(new \DateTimeImmutable('2026-01-09 12:30:00')));
        self::assertSame('2026-01-09 13:15', $entry->autoCloseAt()->format('Y-m-d H:i'));

        // Um 13:17 gestoppt: gezaehlt wird nur bis 13:15.
        $entry->stop(new \DateTimeImmutable('2026-01-09 13:17:49'));
        self::assertSame('2026-01-09 13:15', $entry->getEndedAt()?->format('Y-m-d H:i'));
        self::assertTrue($entry->isAutoClosed());
    }

    /** Vergessen zu stoppen: in den Feierabend und ueber Nacht entsteht keine Arbeitszeit. */
    public function testForgottenEntryIsCappedAtFeierabend(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 13:00:00'));
        $nextMorning = new \DateTimeImmutable('2026-01-08 07:30:00');

        self::assertSame(4 * 3600, $entry->getDurationSeconds($nextMorning));
        self::assertTrue($entry->closeIfStale($nextMorning));
        self::assertTrue($entry->isAutoClosed());
        self::assertSame('2026-01-07 17:00', $entry->getEndedAt()?->format('Y-m-d H:i'));
    }

    public function testLateStartIsCappedAfterFourHours(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 21:00:00'));

        self::assertSame('2026-01-08 01:00', $entry->autoCloseAt()->format('Y-m-d H:i'));
    }

    public function testEntryWithinTheDayIsNotStale(): void
    {
        $entry = $this->entry(new \DateTimeImmutable('2026-01-07 13:00:00'));

        self::assertFalse($entry->closeIfStale(new \DateTimeImmutable('2026-01-07 16:00:00')));
        self::assertTrue($entry->isRunning());
    }

    private function entry(\DateTimeImmutable $start): TimeEntry
    {
        return new TimeEntry(new User(), new Job(), $start);
    }
}
