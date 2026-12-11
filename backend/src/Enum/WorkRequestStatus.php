<?php

namespace App\Enum;

enum WorkRequestStatus: string
{
    case Open = 'offen';
    case Fulfilled = 'zugeteilt';
    case Withdrawn = 'zurueckgezogen';
    /** Von der Planung gelesen und entfernt, ohne Arbeit zuzuteilen. */
    case Dismissed = 'entfernt';
}
