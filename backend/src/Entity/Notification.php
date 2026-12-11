<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Meldung an einen Benutzer, z. B. "neue Arbeit zugeteilt" oder
 * "Zeitueberschreitung". Das Frontend fragt sie regelmaessig ab und zeigt
 * neue als Hinweis an; gelesen werden sie beim Oeffnen der Glocke.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(name: 'idx_notification_user', columns: ['user_id', 'created_at'])]
class Notification
{
    public const NEW_JOB = 'neue_arbeit';
    public const OVERRUN = 'zeitueberschreitung';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['notification:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 30)]
    #[Groups(['notification:read'])]
    private string $type;

    #[ORM\Column(length: 255)]
    #[Groups(['notification:read'])]
    private string $message;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Job $job;

    #[ORM\Column]
    #[Groups(['notification:read'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    #[Groups(['notification:read'])]
    private ?\DateTimeImmutable $readAt = null;

    /** Vom Benutzer geloescht: wird nicht mehr angezeigt, bleibt aber gespeichert (sonst kaeme z. B. eine Zeitueberschreitung erneut). */
    #[ORM\Column(options: ['default' => false])]
    private bool $dismissed = false;

    public function __construct(User $user, string $type, string $message, ?Job $job, \DateTimeImmutable $createdAt)
    {
        $this->user = $user;
        $this->type = $type;
        $this->message = mb_substr($message, 0, 255);
        $this->job = $job;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getJob(): ?Job
    {
        return $this->job;
    }

    #[Groups(['notification:read'])]
    public function getJobId(): ?int
    {
        return $this->job?->getId();
    }

    /** Kunde des Auftrags (aktuell) – ein Titel wie "Explorer" allein sagt nicht, welcher. */
    #[Groups(['notification:read'])]
    public function getCustomer(): ?string
    {
        return $this->job?->getCustomer();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function markRead(\DateTimeImmutable $at): void
    {
        $this->readAt ??= $at;
    }

    public function dismiss(): void
    {
        $this->dismissed = true;
    }

    public function isDismissed(): bool
    {
        return $this->dismissed;
    }
}
