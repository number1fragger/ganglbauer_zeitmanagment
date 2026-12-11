<?php

namespace App\Controller\Api;

use App\Entity\Notification;
use App\Repository\NotificationRepository;
use App\Service\Notifier;
use App\Service\TimeTracker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Meldungen des angemeldeten Benutzers (Glocke oben rechts). */
#[Route('/api/notifications')]
final class NotificationController extends AbstractApiController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Die neuesten Meldungen; prueft vorher laufende Arbeiten auf Zeitueberschreitung. */
    #[Route('', name: 'api_notifications', methods: ['GET'])]
    public function list(Notifier $notifier, TimeTracker $tracker): JsonResponse
    {
        // Wird von allen Geraeten alle 30 s abgefragt: Mittagspause fortsetzen,
        // ueberzogene Termine nachziehen, Zeitueberschreitungen melden.
        $tracker->extendOverruns();
        $notifier->checkOverruns();

        return $this->serialized($this->notifications->findLatestFor($this->currentUser()), ['notification:read']);
    }

    /** Alle Meldungen als gelesen markieren. */
    #[Route('/read', name: 'api_notifications_read', methods: ['POST'])]
    public function read(): JsonResponse
    {
        $now = $this->clock->now();
        foreach ($this->notifications->findUnreadFor($this->currentUser()) as $notification) {
            $notification->markRead($now);
        }
        $this->em->flush();

        return $this->noContent();
    }

    /** Eine Meldung loeschen. */
    #[Route('/{id}', name: 'api_notifications_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function delete(Notification $notification): JsonResponse
    {
        if ($notification->getUser() !== $this->currentUser()) {
            throw $this->createAccessDeniedException('Diese Meldung gehört einer anderen Person.');
        }
        $notification->dismiss();
        $this->em->flush();

        return $this->noContent();
    }

    /** Alle gelesenen Meldungen loeschen. */
    #[Route('/read', name: 'api_notifications_delete_read', methods: ['DELETE'])]
    public function deleteRead(): JsonResponse
    {
        foreach ($this->notifications->findReadFor($this->currentUser()) as $notification) {
            $notification->dismiss();
        }
        $this->em->flush();

        return $this->noContent();
    }
}
