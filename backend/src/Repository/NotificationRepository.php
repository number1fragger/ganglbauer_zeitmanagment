<?php

namespace App\Repository;

use App\Entity\Job;
use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /** @return Notification[] die neuesten Meldungen des Benutzers */
    public function findLatestFor(User $user, int $limit = 30): array
    {
        return $this->createQueryBuilder('n')
            ->andWhere('n.user = :user')
            ->andWhere('n.dismissed = false')
            ->setParameter('user', $user)
            ->orderBy('n.createdAt', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return Notification[] */
    public function findUnreadFor(User $user): array
    {
        return $this->findBy(['user' => $user, 'readAt' => null, 'dismissed' => false]);
    }

    /** @return Notification[] gelesene, noch angezeigte Meldungen */
    public function findReadFor(User $user): array
    {
        return $this->createQueryBuilder('n')
            ->andWhere('n.user = :user')
            ->andWhere('n.readAt IS NOT NULL')
            ->andWhere('n.dismissed = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    public function existsFor(Job $job, string $type): bool
    {
        return null !== $this->findOneBy(['job' => $job, 'type' => $type]);
    }
}
