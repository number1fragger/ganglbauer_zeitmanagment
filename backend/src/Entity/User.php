<?php

namespace App\Entity;

use App\Enum\ThemePreference;
use App\Enum\UserRole;
use App\Repository\UserRepository;
use App\Util\WorkingHours;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity(fields: ['username'], message: 'Dieser Benutzername ist schon vergeben.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['user:read', 'user:ref'])]
    private ?int $id = null;

    /** Anmeldename, z. B. "p.hofer" oder "jürgen". */
    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank(message: 'Bitte einen Benutzernamen angeben.')]
    #[Assert\Regex('/^[a-z0-9äöüß._-]{3,50}$/u', message: 'Nur Kleinbuchstaben (auch ä, ö, ü, ß), Ziffern, Punkt, Binde- und Unterstrich (3–50 Zeichen).')]
    #[Groups(['user:read'])]
    private string $username = '';

    #[ORM\Column]
    private string $password = '';

    /** Leer erlaubt beim Uebersichts-Konto – siehe validateName(). */
    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100)]
    #[Groups(['user:read'])]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\Length(max: 100)]
    #[Groups(['user:read'])]
    private string $lastName = '';

    #[ORM\Column(type: 'string', length: 20, enumType: UserRole::class)]
    #[Groups(['user:read', 'user:ref'])]
    private UserRole $role = UserRole::Worker;

    /** Wochenarbeitszeit in Stunden – Basis fuer Auslastung und Prognose. */
    #[ORM\Column]
    #[Assert\Range(min: 1, max: 60, notInRangeMessage: 'Die Wochenstunden muessen zwischen 1 und 60 liegen.')]
    #[Groups(['user:read'])]
    private float $weeklyHours = 38.5;

    #[ORM\Column]
    #[Groups(['user:read'])]
    private bool $active = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Hell, dunkel oder wie das Betriebssystem – gilt auf allen Geraeten des Benutzers. */
    #[ORM\Column(type: 'string', length: 10, enumType: ThemePreference::class, options: ['default' => 'system'])]
    #[Groups(['user:read'])]
    private ThemePreference $theme = ThemePreference::System;

    /**
     * Eigene Arbeitszeit pro Wochentag (z. B. Teilzeit: Mo–Do bis 15:00),
     * Format {"1": {"start": "07:30", "end": "15:00"}, ..., "5": null = frei}.
     * null: es gelten die Arbeitszeiten der Werkstatt (App\Util\WorkingHours).
     *
     * @var array<string, array{start: string, end: string}|null>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['user:read', 'user:ref'])]
    private ?array $workDays = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        // NFC: ein "ü" ist immer dasselbe Zeichen, egal von welcher Tastatur.
        $this->username = mb_strtolower(\Normalizer::normalize(trim($username)) ?: trim($username));

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return [$this->role->securityRole()];
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): static
    {
        $this->password = $hashedPassword;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = trim($firstName);

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = trim($lastName);

        return $this;
    }

    /** Ohne Namen (Uebersichts-Konto) steht ueberall der Benutzername. */
    #[Groups(['user:read', 'user:ref'])]
    public function getFullName(): string
    {
        return $this->hasName() ? trim($this->firstName.' '.$this->lastName) : $this->username;
    }

    /** "Anton Huber" -> "AH" */
    #[Groups(['user:read', 'user:ref'])]
    public function getInitials(): string
    {
        $initials = $this->hasName()
            ? mb_substr($this->firstName, 0, 1).mb_substr($this->lastName, 0, 1)
            : mb_substr($this->username, 0, 2);

        return mb_strtoupper($initials);
    }

    /** "Bernd Steiner" -> "B. Steiner" */
    #[Groups(['user:read', 'user:ref'])]
    public function getShortName(): string
    {
        return $this->hasName() ? trim(mb_substr($this->firstName, 0, 1).'. '.$this->lastName) : $this->username;
    }

    /** Vor- und Nachname braucht jeder ausser dem reinen Anzeige-Konto. */
    #[Assert\Callback]
    public function validateName(ExecutionContextInterface $context): void
    {
        if (UserRole::Viewer === $this->role) {
            return;
        }
        foreach (['firstName' => 'Bitte den Vornamen angeben.', 'lastName' => 'Bitte den Nachnamen angeben.'] as $field => $message) {
            if ('' === $this->{$field}) {
                $context->buildViolation($message)->atPath($field)->addViolation();
            }
        }
    }

    private function hasName(): bool
    {
        return '' !== $this->firstName || '' !== $this->lastName;
    }

    public function getRole(): UserRole
    {
        return $this->role;
    }

    public function setRole(UserRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getWeeklyHours(): float
    {
        return $this->weeklyHours;
    }

    public function setWeeklyHours(float $weeklyHours): static
    {
        $this->weeklyHours = $weeklyHours;

        return $this;
    }

    /** Taegliche Arbeitszeit in Minuten (Mo–Fr). */
    public function getDailyMinutes(): int
    {
        return (int) round($this->weeklyHours * 60 / 5);
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getTheme(): ThemePreference
    {
        return $this->theme;
    }

    public function setTheme(ThemePreference $theme): static
    {
        $this->theme = $theme;

        return $this;
    }

    /** @return array<string, array{start: string, end: string}|null>|null */
    public function getWorkDays(): ?array
    {
        return $this->workDays;
    }

    /**
     * @param array<array-key, mixed>|null $workDays
     *
     * @throws \DomainException bei ungueltigen Uhrzeiten
     */
    public function setWorkDays(?array $workDays): static
    {
        if (null !== $workDays) {
            $error = WorkingHours::invalidWorkDays($workDays);
            if (null !== $error) {
                throw new \DomainException($error);
            }
            ksort($workDays);
            $workDays = array_combine(array_map('strval', array_keys($workDays)), array_values($workDays));
        }
        $this->workDays = $workDays;

        return $this;
    }

    /**
     * Arbeitstage fuer die Zeitberechnung (siehe WorkingHours::personal) –
     * null: Arbeitszeit der Werkstatt.
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    public function workingDays(): ?array
    {
        return WorkingHours::personal($this->workDays);
    }
}
