<?php

namespace App\Security;

use App\Entity\Job;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Wer planen darf (Sekretaerin, Chef), darf alles bei allen Arbeiten; die
 * Rolle "Uebersicht" darf alle ansehen, aber nichts daran tun. Sonst gilt:
 *  - VIEW und WORK (Zeit erfassen, pausieren, abschliessen): die zustaendige
 *    Person und die zweite Person – jede erfasst ihre eigene Zeit.
 *  - Freie Aufgaben (niemand zustaendig) darf jeder Arbeiter und Lehrling
 *    ansehen und starten – er wird dabei zustaendig.
 *
 * @extends Voter<string, Job>
 */
final class JobVoter extends Voter
{
    /** Arbeit ansehen (Details inkl. Arbeitsabschnitte). */
    public const VIEW = 'JOB_VIEW';

    /** Arbeit starten, pausieren, abschliessen, wieder oeffnen. */
    public const WORK = 'JOB_WORK';

    public function __construct(private readonly AccessDecisionManagerInterface $decisions)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::WORK], true) && $subject instanceof Job;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        if ($this->decisions->decide($token, [self::VIEW === $attribute ? 'ROLE_UEBERSICHT' : 'ROLE_SEKRETAERIN'])) {
            return true;
        }

        return $subject->involves($user)
            || (null === $subject->getAssignee() && !$subject->isDone() && $user->getRole()->worksInWorkshop());
    }
}
