<?php

namespace App\Dto;

use App\Entity\Job;
use Symfony\Component\Validator\Constraints as Assert;

/** Eigene Aufgabe eines Arbeiters oder Lehrlings ("selbst anlegen und anfangen"). */
final class OwnJobInput
{
    public function __construct(
        #[Assert\NotBlank(message: 'Bitte die Arbeit bezeichnen.')]
        #[Assert\Length(max: 150)]
        public readonly string $title = '',

        #[Assert\Length(max: 150)]
        public readonly ?string $customer = null,

        #[Assert\Length(max: 5000)]
        public readonly ?string $description = null,

        #[Assert\Range(min: 1, max: Job::MAX_WORK_MINUTES, notInRangeMessage: 'Die geplante Dauer muss zwischen 1 Minute und {{ max }} Minuten liegen.')]
        public readonly ?int $plannedMinutes = null,

        /** Gleich anfangen: Zeit laeuft, die Aufgabe steht ab jetzt im Kalender. */
        public readonly bool $start = true,
    ) {
    }
}
