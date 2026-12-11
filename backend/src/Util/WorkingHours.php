<?php

namespace App\Util;

/**
 * Regulaere Arbeitszeiten der Werkstatt – die einzige Stelle, an der sie
 * hinterlegt sind. Das Frontend bekommt sie ueber GET /api/working-hours.
 *
 * Begriffe:
 *  - Arbeitsfenster: ein zusammenhaengender Abschnitt regulaerer Arbeitszeit,
 *    z. B. Mo 07:30–12:00 und Mo 13:00–17:00 (die Mittagspause trennt sie).
 *  - Dauer eines Termins: die Minuten des Termins, die in Arbeitsfenster
 *    fallen. Mittagspause, Abende, Naechte und Wochenenden zaehlen nicht.
 *    Beginnt ein Termin bewusst ausserhalb der Arbeitszeit (z. B. Samstag),
 *    zaehlt die Uhrzeit – sonst wuerde er unbemerkt auf einen anderen Tag springen.
 *  - Ende aus Beginn + Dauer: der frueheste Zeitpunkt, an dem die Dauer an
 *    Arbeitszeit erreicht ist; Pausen und arbeitsfreie Zeit werden uebersprungen,
 *    auch ueber mehrere Arbeitstage.
 *  - $days: eigene Arbeitstage einer Person (Teilzeit, siehe personal()) im
 *    Format wie DAYS; null = Arbeitszeit der Werkstatt. Pausen gelten fuer alle.
 */
final class WorkingHours
{
    /** ISO-Wochentag (1 = Montag) => [Beginn, Ende]. Fehlende Tage sind arbeitsfrei. */
    public const DAYS = [
        1 => ['07:30', '17:00'],
        2 => ['07:30', '17:00'],
        3 => ['07:30', '17:00'],
        4 => ['07:30', '17:00'],
        5 => ['07:30', '13:15'],
    ];

    /**
     * Pausen [Beginn, Ende, Bezeichnung, ISO-Wochentage] – in dieser Zeit wird
     * nicht eingeplant und eine laufende Zeiterfassung endet zu Pausenbeginn.
     * Freitag wird ohne Pause durchgearbeitet.
     */
    public const BREAKS = [
        ['12:00', '13:00', 'Mittagspause', [1, 2, 3, 4]],
    ];

    /** Schutz vor Endlosschleifen bei absurd langen Dauern. */
    private const MAX_DAYS = 400;

    private const WEEKDAYS = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

    /**
     * Arbeitsfenster eines Kalendertags (ohne Pausen), zeitlich sortiert.
     *
     * @return list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>
     */
    public static function windowsOn(\DateTimeImmutable $day, ?array $days = null): array
    {
        $day = LocalTime::of($day);
        $hours = ($days ?? self::DAYS)[(int) $day->format('N')] ?? null;
        if (null === $hours) {
            return [];
        }

        $windows = [[self::at($day, $hours[0]), self::at($day, $hours[1])]];
        foreach (self::breaksOn($day) as [$from, $to]) {
            $breakStart = self::at($day, $from);
            $breakEnd = self::at($day, $to);
            $split = [];
            foreach ($windows as [$start, $end]) {
                if ($breakEnd <= $start || $breakStart >= $end) {
                    $split[] = [$start, $end];
                    continue;
                }
                if ($breakStart > $start) {
                    $split[] = [$start, $breakStart];
                }
                if ($breakEnd < $end) {
                    $split[] = [$breakEnd, $end];
                }
            }
            $windows = $split;
        }

        return $windows;
    }

    /** Liegt der Zeitpunkt als Beginn in der Arbeitszeit? (Fensterbeginn zaehlt, Fensterende nicht) */
    public static function isWorkingStart(\DateTimeImmutable $moment, ?array $days = null): bool
    {
        foreach (self::windowsOn($moment, $days) as [$start, $end]) {
            if ($moment >= $start && $moment < $end) {
                return true;
            }
        }

        return false;
    }

    /** Liegt der Zeitpunkt als Ende in der Arbeitszeit? (Fensterende zaehlt, Fensterbeginn nicht) */
    public static function isWorkingEnd(\DateTimeImmutable $moment, ?array $days = null): bool
    {
        foreach (self::windowsOn($moment, $days) as [$start, $end]) {
            if ($moment > $start && $moment <= $end) {
                return true;
            }
        }

        return false;
    }

    /** Minuten zwischen Beginn und Ende, die in Arbeitsfenster fallen. */
    public static function workingMinutesBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, ?array $days = null): int
    {
        $from = LocalTime::of($from);
        $to = LocalTime::of($to);
        $seconds = 0;

        for ($day = $from->setTime(0, 0), $i = 0; $day < $to && $i < self::MAX_DAYS; $day = $day->modify('+1 day'), ++$i) {
            foreach (self::windowsOn($day, $days) as [$start, $end]) {
                $overlap = min($end, $to)->getTimestamp() - max($start, $from)->getTimestamp();
                $seconds += max(0, $overlap);
            }
        }

        return intdiv($seconds, 60);
    }

    /**
     * Dauer eines Termins in Minuten (siehe Klassenkommentar): Arbeitszeit,
     * oder Uhrzeit, wenn der Termin ausserhalb der Arbeitszeit beginnt.
     */
    public static function durationMinutes(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $days = null): int
    {
        $startsAt = self::skipBreak($startsAt, $days);
        if (!self::isWorkingStart($startsAt, $days)) {
            return max(0, intdiv($endsAt->getTimestamp() - $startsAt->getTimestamp(), 60));
        }

        return self::workingMinutesBetween($startsAt, $endsAt, $days);
    }

    /** Ende eines Termins aus Beginn und Dauer (Gegenstueck zu durationMinutes). */
    public static function endFor(\DateTimeImmutable $startsAt, int $minutes, ?array $days = null): \DateTimeImmutable
    {
        if ($minutes <= 0) {
            throw new \InvalidArgumentException('Die Dauer muss positiv sein.');
        }

        $startsAt = self::skipBreak(LocalTime::of($startsAt), $days);
        if (!self::isWorkingStart($startsAt, $days)) {
            return $startsAt->modify(sprintf('+%d minutes', $minutes));
        }

        $left = $minutes * 60;
        for ($day = $startsAt->setTime(0, 0), $i = 0; $i < self::MAX_DAYS; $day = $day->modify('+1 day'), ++$i) {
            foreach (self::windowsOn($day, $days) as [$start, $end]) {
                $from = max($start, $startsAt);
                $available = $end->getTimestamp() - $from->getTimestamp();
                if ($available <= 0) {
                    continue;
                }
                if ($left <= $available) {
                    return $from->modify(sprintf('+%d seconds', $left));
                }
                $left -= $available;
            }
        }

        throw new \InvalidArgumentException('Die Dauer ist zu lang.');
    }

    /**
     * Pause (z. B. Mittagspause), in der der Zeitpunkt liegt – null ausserhalb.
     * $asEnd: Pausenende zaehlt dazu, Pausenbeginn nicht (wie bei isWorkingEnd).
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}|null
     */
    public static function breakAt(\DateTimeImmutable $moment, bool $asEnd = false, ?array $days = null): ?array
    {
        $moment = LocalTime::of($moment);
        if (null === (($days ?? self::DAYS)[(int) $moment->format('N')] ?? null)) {
            return null;
        }

        foreach (self::breaksOn($moment) as [$from, $to]) {
            $breakStart = self::at($moment, $from);
            $breakEnd = self::at($moment, $to);
            $inside = $asEnd ? $moment > $breakStart && $moment <= $breakEnd : $moment >= $breakStart && $moment < $breakEnd;
            if ($inside) {
                return [$breakStart, $breakEnd];
            }
        }

        return null;
    }

    /** Beginn in einer Pause -> Pausenende, sonst unveraendert. */
    public static function skipBreak(\DateTimeImmutable $moment, ?array $days = null): \DateTimeImmutable
    {
        return self::breakAt($moment, false, $days)[1] ?? LocalTime::of($moment);
    }

    /**
     * Termin aus der Pause heraushalten: Beginn in der Pause -> Pausenende,
     * Ende in der Pause -> Pausenbeginn. Die Arbeitszeit bleibt gleich, weil
     * in der Pause ohnehin nicht gearbeitet wird. Liegt der ganze Termin in
     * der Pause, wird er mit seiner Laenge hinter die Pause gelegt.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function fitAroundBreaks(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $days = null): array
    {
        $start = self::skipBreak($startsAt, $days);
        $end = LocalTime::of($endsAt);

        $breakStart = self::breakAt($end, true, $days)[0] ?? null;
        if (null !== $breakStart && $breakStart > $start) {
            $end = $breakStart;
        }
        if ($end <= $start) {
            $clockMinutes = max(1, intdiv($endsAt->getTimestamp() - $startsAt->getTimestamp(), 60));
            $end = self::endFor($start, $clockMinutes, $days);
        }

        return [$start, $end];
    }

    /** Naechster Zeitpunkt in der Arbeitszeit ab $moment (oder $moment selbst). */
    public static function nextWorkingMoment(\DateTimeImmutable $moment, ?array $days = null): \DateTimeImmutable
    {
        $moment = LocalTime::of($moment);
        for ($day = $moment->setTime(0, 0), $i = 0; $i < self::MAX_DAYS; $day = $day->modify('+1 day'), ++$i) {
            foreach (self::windowsOn($day, $days) as [$start, $end]) {
                if ($moment < $end) {
                    return max($start, $moment);
                }
            }
        }

        return $moment;
    }

    /** Arbeitsschluss an diesem Tag – null an arbeitsfreien Tagen. */
    public static function dayEnd(\DateTimeImmutable $day, ?array $days = null): ?\DateTimeImmutable
    {
        $windows = self::windowsOn($day, $days);

        return [] === $windows ? null : $windows[\count($windows) - 1][1];
    }

    /**
     * Hinweise, wenn ein Termin ausserhalb der regulaeren Arbeitszeit beginnt
     * oder endet. Ein Termin darf ueber die Mittagspause oder ueber Nacht
     * laufen (die Zeit zaehlt dann nicht) – Beginn und Ende muessen aber in
     * der Arbeitszeit liegen, sonst wird gewarnt (nicht verhindert).
     *
     * @return list<string>
     */
    public static function warnings(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?array $days = null): array
    {
        $warnings = [];

        if (!self::isWorkingStart($startsAt, $days)) {
            $warnings[] = 'Beginn '.self::describeOutside($startsAt, true, $days).'.';
        }
        if (!self::isWorkingEnd($endsAt, $days)) {
            $warnings[] = 'Ende '.self::describeOutside($endsAt, false, $days).'.';
        }

        return $warnings;
    }

    /** "Mo–Do 07:30–17:00, Fr 07:30–13:15, Mittagspause 12:00–13:00 (Mo–Do)" */
    public static function summary(?array $days = null): string
    {
        $groups = [];
        foreach ($days ?? self::DAYS as $day => [$from, $to]) {
            $key = $from.'–'.$to;
            $groups[$key] ??= [];
            $groups[$key][] = $day;
        }

        $parts = [];
        foreach ($groups as $range => $days) {
            $parts[] = self::dayRange($days).' '.$range;
        }
        foreach (self::BREAKS as [$from, $to, $label, $days]) {
            $parts[] = sprintf('%s %s–%s (%s)', $label, $from, $to, self::dayRange($days));
        }

        return implode(', ', $parts);
    }

    /**
     * Fuer das Frontend.
     *
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        $days = [];
        for ($day = 1; $day <= 7; ++$day) {
            $hours = self::DAYS[$day] ?? null;
            $days[(string) $day] = null === $hours ? null : ['start' => $hours[0], 'end' => $hours[1]];
        }

        return [
            'timezone' => date_default_timezone_get(),
            'days' => $days,
            'breaks' => array_map(static fn (array $b): array => ['start' => $b[0], 'end' => $b[1], 'label' => $b[2], 'days' => $b[3]], self::BREAKS),
            'summary' => self::summary(),
        ];
    }

    /**
     * Eigene Arbeitstage einer Person (z. B. Teilzeit) aus dem Format der API
     * {"1": {"start": "07:30", "end": "15:00"}, ..., "5": null} in das interne
     * Format wie DAYS. null: es gelten die Zeiten der Werkstatt.
     *
     * @param array<array-key, array{start: string, end: string}|null>|null $workDays
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    public static function personal(?array $workDays): ?array
    {
        if (null === $workDays) {
            return null;
        }

        $days = [];
        foreach ($workDays as $day => $hours) {
            if (null !== $hours) {
                $days[(int) $day] = [$hours['start'], $hours['end']];
            }
        }

        return $days;
    }

    /**
     * Prueft eigene Arbeitstage (API-Format) – Fehlermeldung oder null.
     *
     * @param array<array-key, mixed> $workDays
     */
    public static function invalidWorkDays(array $workDays): ?string
    {
        foreach ($workDays as $day => $hours) {
            if (!\is_int($day) && !ctype_digit((string) $day) || (int) $day < 1 || (int) $day > 7) {
                return 'Ungültiger Wochentag in der Arbeitszeit.';
            }
            if (null === $hours) {
                continue;
            }
            $start = \is_array($hours) ? ($hours['start'] ?? null) : null;
            $end = \is_array($hours) ? ($hours['end'] ?? null) : null;
            $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (!\is_string($start) || !\is_string($end) || !preg_match($time, $start) || !preg_match($time, $end)) {
                return sprintf('Arbeitszeit am %s: Uhrzeiten bitte als HH:MM angeben.', self::WEEKDAYS[(int) $day]);
            }
            if ($end <= $start) {
                return sprintf('Arbeitszeit am %s: Das Ende muss nach dem Beginn liegen.', self::WEEKDAYS[(int) $day]);
            }
            // Eigene Arbeitszeit nur innerhalb der regulaeren der Werkstatt.
            $regular = self::DAYS[(int) $day] ?? null;
            if (null === $regular) {
                return sprintf('Am %s ist kein Arbeitstag – dort kann keine Arbeitszeit eingetragen werden.', self::WEEKDAYS[(int) $day]);
            }
            if ($start < $regular[0] || $end > $regular[1]) {
                return sprintf('Arbeitszeit am %s: nur innerhalb der normalen Arbeitszeit (%s–%s) möglich.', self::WEEKDAYS[(int) $day], $regular[0], $regular[1]);
            }
        }

        return null;
    }

    private static function describeOutside(\DateTimeImmutable $moment, bool $asStart, ?array $days): string
    {
        $moment = LocalTime::of($moment);
        $weekday = (int) $moment->format('N');
        $hours = ($days ?? self::DAYS)[$weekday] ?? null;

        if (null === $hours) {
            return sprintf('an einem arbeitsfreien Tag (%s)', self::WEEKDAYS[$weekday]);
        }

        foreach (self::breaksOn($moment) as [$from, $to, $label]) {
            $breakStart = self::at($moment, $from);
            $breakEnd = self::at($moment, $to);
            if ($asStart ? $moment >= $breakStart && $moment < $breakEnd : $moment > $breakStart && $moment <= $breakEnd) {
                return sprintf('in der %s (%s–%s)', $label, $from, $to);
            }
        }

        return sprintf('außerhalb der Arbeitszeit (%s: %s–%s Uhr)', self::WEEKDAYS[$weekday], $hours[0], $hours[1]);
    }

    /**
     * Pausen, die an diesem Tag gelten.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<int>}>
     */
    public static function breaksOn(\DateTimeImmutable $day): array
    {
        $weekday = (int) LocalTime::of($day)->format('N');

        return array_values(array_filter(self::BREAKS, static fn (array $b): bool => \in_array($weekday, $b[3], true)));
    }

    /** [1, 2, 3, 4] -> "Mo–Do", [5] -> "Fr" */
    private static function dayRange(array $days): string
    {
        $first = mb_substr(self::WEEKDAYS[$days[0]], 0, 2);
        $last = mb_substr(self::WEEKDAYS[$days[\count($days) - 1]], 0, 2);

        return \count($days) > 1 ? $first.'–'.$last : $first;
    }

    private static function at(\DateTimeImmutable $day, string $time): \DateTimeImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $day->setTime($hour, $minute);
    }
}
