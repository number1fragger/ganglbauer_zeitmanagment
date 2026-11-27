<?php

namespace App\Enum;

/**
 * Rolle in der Werkstatt. Bestimmt, welche Ansichten und API-Aufrufe
 * erlaubt sind (siehe role_hierarchy in config/packages/security.yaml).
 *
 * Die Sekretaerin hiess frueher "Vorarbeiter" (Wert "vorarbeiter"); die
 * Migration Version20261016090000 hat bestehende Zuordnungen umgestellt,
 * die Rechte sind unveraendert.
 *
 * "Uebersicht" ist ein reines Anzeige-Konto (z. B. ein Bildschirm in der
 * Werkstatt): sieht alle Kalender und Aufgaben, kann nichts aendern.
 */
enum UserRole: string
{
    case Chef = 'chef';
    case Secretary = 'sekretaerin';
    case Worker = 'arbeiter';
    case Apprentice = 'lehrling';
    case Viewer = 'uebersicht';

    public function securityRole(): string
    {
        return match ($this) {
            self::Chef => 'ROLE_CHEF',
            self::Secretary => 'ROLE_SEKRETAERIN',
            self::Worker => 'ROLE_ARBEITER',
            self::Apprentice => 'ROLE_LEHRLING',
            self::Viewer => 'ROLE_UEBERSICHT',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Chef => 'Chef',
            self::Secretary => 'Sekretärin',
            self::Worker => 'Arbeiter',
            self::Apprentice => 'Lehrling',
            self::Viewer => 'Übersicht',
        };
    }

    /**
     * Arbeiter und Lehrling bekommen Arbeiten zugeteilt, haben eine Spalte im
     * Kalender und koennen Arbeit anfordern. Die Sekretaerin plant nur.
     */
    public function worksInWorkshop(): bool
    {
        return \in_array($this, [self::Worker, self::Apprentice], true);
    }

    /** Chef und Sekretaerin planen – und starten/stoppen die Zeit fuer jeden Mitarbeiter. */
    public function plans(): bool
    {
        return \in_array($this, [self::Chef, self::Secretary], true);
    }

    /** Nur Lehrlinge koennen einem Auftrag zusaetzlich als Unterstuetzung zugeordnet werden. */
    public function canAssistOnJobs(): bool
    {
        return self::Apprentice === $this;
    }
}
