<?php

namespace App\DataFixtures;

use App\Entity\Absence;
use App\Entity\Job;
use App\Entity\TimeEntry;
use App\Entity\User;
use App\Entity\WorkRequest;
use App\Enum\AbsenceType;
use App\Enum\Priority;
use App\Enum\UserRole;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Demodaten passend zum Figma-Entwurf. Alle Termine haengen an der
 * laufenden Woche, damit der Kalender immer etwas zeigt.
 *
 * Passwort fuer alle Demo-Konten: werkstatt
 */
final class AppFixtures extends Fixture
{
    public const PASSWORD = 'werkstatt';

    /** [Tag ab Montag, Beginn, Stunden im Kalender, Stunden tatsaechlich, Arbeiter, Titel, Kunde, Prioritaet] */
    private const CURRENT_WEEK = [
        [0, '07:30', 2.5, 2.0, 'a.huber', 'Bremsen hinten', 'Fam. Wagner', Priority::High],
        [0, '09:30', 2.0, 2.0, 'a.huber', 'Service 60.000 km', 'M. Berger', Priority::Medium],
        [0, '13:00', 3.0, 4.0, 'a.huber', 'Kupplung tauschen', 'Fa. Leitner', Priority::High],
        [0, '07:30', 1.5, 1.5, 'b.steiner', 'Reifenwechsel', 'S. Pichler', Priority::Low],
        [0, '08:30', 2.0, 3.5, 'b.steiner', 'Pickerl §57a', 'R. Hofer', Priority::Medium],
        [0, '07:30', 4.0, 4.0, 'm.berger', 'Motorschaden', 'T. Novak', Priority::High],
        [0, '13:00', 1.5, 1.0, 'm.berger', 'Ölwechsel', 'A. Maier', Priority::Low],
        [0, '07:30', 2.0, 2.0, 'd.gruber', 'Auspuff schweißen', 'K. Sturm', Priority::Low],
        [0, '10:00', 2.5, 2.5, 'd.gruber', 'Lichtmaschine', 'Fa. Ebner', Priority::High],
        [1, '07:30', 3.0, 3.0, 'a.huber', 'Getriebe prüfen', 'Hofer Landwirtschaft', Priority::Medium],
        [1, '07:30', 6.0, 6.5, 'm.berger', 'Motor Zusammenbau', 'T. Novak', Priority::High],
        [1, '10:30', 2.0, 1.5, 'd.gruber', 'Klimaservice', 'Fam. Brunner', Priority::Low],
        [1, '13:00', 2.5, 2.5, 'd.gruber', 'Stoßdämpfer', 'L. Winkler', Priority::Medium],
        [2, '07:30', 7.0, 7.0, 'a.huber', 'Karosserie', 'Gut Ebersdorf', Priority::Medium],
        [2, '07:30', 3.0, 3.0, 'm.berger', 'Pickerl §57a', 'Lagerhaus Tulln', Priority::Medium],
        [2, '10:30', 2.0, 2.0, 'd.gruber', 'Batterie', 'Gemeinde Sitzendorf', Priority::Low],
        [3, '07:30', 3.0, 3.0, 'm.berger', 'Endkontrolle', 'T. Novak', Priority::High],
        [3, '08:00', 2.0, 2.0, 'd.gruber', 'Zahnriemen', 'Fa. Ebner', Priority::High],
        [4, '08:00', 1.5, 1.5, 'a.huber', 'Reifen', 'S. Pichler', Priority::Low],
        [7, '07:30', 2.0, 2.0, 'a.huber', 'Inspektion', 'M. Berger', Priority::Medium],
        [7, '07:30', 2.5, 2.5, 'b.steiner', 'Bremsen vorne', 'L. Winkler', Priority::High],
        [7, '09:30', 1.5, 1.5, 'm.berger', 'Ölwechsel', 'Fam. Wagner', Priority::Low],
        [8, '07:30', 4.0, 4.0, 'm.berger', 'Achsvermessung', 'Fa. Leitner', Priority::Medium],
        [8, '07:30', 3.0, 3.0, 'd.gruber', 'Service', 'K. Sturm', Priority::Medium],
    ];

    /** Titel fuer die erledigten Arbeiten der Vorwochen (Ist-Zeit-Auswertung). */
    private const HISTORY_TITLES = [
        'Hydraulikschlauch tauschen', 'Service Traktor', 'Mähwerk Messerwechsel', 'Anhänger Bremsen prüfen',
        'Kabine Elektrik', 'Ölwechsel', 'Zapfwelle instandsetzen', 'Beleuchtung Anhänger',
        'Klimaanlage befüllen', 'Pflug Scharwechsel', 'Reifenwechsel', 'Pickerl §57a',
    ];

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public function load(ObjectManager $manager): void
    {
        $users = [
            'p.hofer' => $this->user($manager, 'p.hofer', 'Peter', 'Hofer', UserRole::Chef),
            'a.huber' => $this->user($manager, 'a.huber', 'Anton', 'Huber', UserRole::Worker),
            'b.steiner' => $this->user($manager, 'b.steiner', 'Bernd', 'Steiner', UserRole::Worker),
            'c.mayr' => $this->user($manager, 'c.mayr', 'Clara', 'Mayr', UserRole::Secretary),
            'd.gruber' => $this->user($manager, 'd.gruber', 'David', 'Gruber', UserRole::Worker),
            'm.berger' => $this->user($manager, 'm.berger', 'Martin', 'Berger', UserRole::Worker),
            'l.wimmer' => $this->user($manager, 'l.wimmer', 'Lukas', 'Wimmer', UserRole::Apprentice),
            // Anzeige-Konto fuer den Bildschirm in der Werkstatt: sieht alles, aendert nichts.
            'werkstatt' => $this->user($manager, 'werkstatt', '', '', UserRole::Viewer),
        ];
        $jobs = [];

        $now = new \DateTimeImmutable();
        $monday = new \DateTimeImmutable('monday this week');
        $running = [];

        foreach (self::CURRENT_WEEK as [$day, $time, $slotHours, $actualHours, $worker, $title, $customer, $priority]) {
            $start = $monday->modify(sprintf('+%d days %s', $day, $time));
            $job = $this->job($manager, $users[$worker], $title, $customer, $priority, $start, (int) ($slotHours * 60));
            $jobs[$title] ??= $job;
            $actualEnd = $start->modify(sprintf('+%d minutes', (int) ($actualHours * 60)));

            if ($actualEnd <= $now) {
                $this->track($manager, $job, $start, $actualEnd)->getJob()->complete($actualEnd);
            } elseif ($start <= $now && !isset($running[$worker])) {
                // Wird gerade bearbeitet – die Zeiterfassung laeuft noch.
                $manager->persist(new TimeEntry($users[$worker], $job, $start));
                $job->markInProgress();
                $running[$worker] = true;
            }
        }

        // Der Lehrling unterstuetzt bei einigen Auftraegen – sie stehen auch in seinem Kalender.
        foreach (['Motorschaden', 'Motor Zusammenbau', 'Getriebe prüfen', 'Achsvermessung'] as $title) {
            $jobs[$title]->setApprentice($users['l.wimmer']);
        }

        $this->absences($manager, $users, $monday, $now);
        $this->multiDay($manager, $users['b.steiner'], $monday, $now);
        $this->backlog($manager, $users);
        $this->history($manager, $users, $monday);

        // F7 – zwei offene "Brauche Arbeit"-Anfragen.
        $nextWorkday = $this->nextWorkday($now);
        $manager->persist(new WorkRequest($users['b.steiner'], $nextWorkday->setTime(7, 30), $now));
        $manager->persist(new WorkRequest($users['d.gruber'], $this->nextWorkday($nextWorkday)->setTime(13, 0), $now));

        $manager->flush();
    }

    /**
     * Mehrtaegige Arbeit (Mi 07:30 bis Do 15:00 geplant). Gearbeitet wird in
     * Abschnitten – ueber Nacht laeuft keine Zeit.
     */
    private function multiDay(ObjectManager $manager, User $worker, \DateTimeImmutable $monday, \DateTimeImmutable $now): void
    {
        $start = $monday->modify('+2 days 07:30');
        $job = (new Job())
            ->setTitle('Mähdrescher Generalüberholung')
            ->setDescription("Schneidwerk, Dreschtrommel und Hydraulik prüfen.\nErsatzteile liegen im Lager, Regal 4.")
            ->setCustomer('Gut Ebersdorf')
            ->setPriority(Priority::High)
            ->setAssignee($worker)
            ->setPlannedMinutes(960)
            ->schedule($start, $monday->modify('+3 days 15:00'));
        $manager->persist($job);

        $sections = [['+2 days 07:30', '+2 days 12:00'], ['+2 days 13:00', '+2 days 15:30'], ['+3 days 07:30', '+3 days 10:00']];
        foreach ($sections as [$from, $to]) {
            $from = $monday->modify($from);
            $to = $monday->modify($to);
            if ($to <= $now) {
                $manager->persist((new TimeEntry($worker, $job, $from))->stop($to));
                $job->markInProgress();
            }
        }
    }

    /**
     * Urlaub, Arzttermin und Berufsschule. Der Arzttermin von David Gruber
     * ueberschneidet sich absichtlich mit einem Auftrag (Konflikthinweis).
     *
     * @param array<string, User> $users
     */
    private function absences(ObjectManager $manager, array $users, \DateTimeImmutable $monday, \DateTimeImmutable $now): void
    {
        $manager->persist((new Absence($users['b.steiner'], AbsenceType::Vacation, $users['p.hofer'], $now))
            ->setDays($monday->modify('+10 days'), $monday->modify('+14 days')));
        $manager->persist((new Absence($users['d.gruber'], AbsenceType::Doctor, $users['c.mayr'], $now))
            ->setPeriod($monday->modify('+8 days 08:30'), $monday->modify('+8 days 10:00'))
            ->setNote('Kontrolle Knie, ggf. länger.'));
        $manager->persist((new Absence($users['l.wimmer'], AbsenceType::School, $users['c.mayr'], $now))
            ->setDays($monday->modify('+4 days'), $monday->modify('+4 days')));
    }

    /**
     * Aufgaben ohne Termin – stehen nur in der Aufgabenverwaltung, nicht im Kalender.
     *
     * @param array<string, User> $users
     */
    private function backlog(ObjectManager $manager, array $users): void
    {
        $tasks = [
            ['Hebebühne 2 warten lassen', 'Wartungsfirma anrufen, Termin vereinbaren.', null, Priority::Medium, null, 90],
            ['Werkzeugwand neu beschriften', null, null, Priority::Low, 'd.gruber', 60],
            ['Frontlader Hydraulikleck', 'Kunde bringt den Traktor, sobald die Ernte vorbei ist.', 'Fam. Brunner', Priority::High, 'a.huber', 180],
            ['Ersatzteile Lagerinventur', 'Regale 1–6 zählen und Fehlbestände notieren.', null, Priority::Low, 'b.steiner', 240],
        ];

        foreach ($tasks as [$title, $description, $customer, $priority, $worker, $planned]) {
            $manager->persist((new Job())
                ->setTitle($title)
                ->setDescription($description)
                ->setCustomer($customer)
                ->setPriority($priority)
                ->setPlannedMinutes($planned)
                ->setAssignee(null !== $worker ? $users[$worker] : null));
        }
    }

    /**
     * Drei Wochen erledigte Arbeiten mit realistischen Abweichungen.
     *
     * @param array<string, User> $users
     */
    private function history(ObjectManager $manager, array $users, \DateTimeImmutable $monday): void
    {
        mt_srand(40);
        $workers = array_filter($users, static fn (User $user): bool => $user->getRole()->worksInWorkshop());

        for ($week = 3; $week >= 1; --$week) {
            foreach ($workers as $user) {
                for ($day = 0; $day < 5; ++$day) {
                    $start = $monday->modify(sprintf('-%d days 07:00', 7 * $week - $day));

                    foreach ([4, 3.5] as $slotHours) {
                        $slot = (int) ($slotHours * 60);
                        $actual = $slot + 15 * mt_rand(-3, 5);
                        $title = self::HISTORY_TITLES[mt_rand(0, \count(self::HISTORY_TITLES) - 1)];

                        $job = $this->job($manager, $user, $title, 'Werkstattauftrag', Priority::Medium, $start, $slot);
                        $end = $start->modify(sprintf('+%d minutes', $actual));
                        $this->track($manager, $job, $start, $end);
                        $job->complete($end);

                        $start = $start->modify(sprintf('+%d minutes', $slot + 30));
                    }
                }
            }
        }
    }

    private function user(ObjectManager $manager, string $username, string $firstName, string $lastName, UserRole $role): User
    {
        $user = (new User())
            ->setUsername($username)
            ->setFirstName($firstName)
            ->setLastName($lastName)
            ->setRole($role);
        $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
        $manager->persist($user);

        return $user;
    }

    private function job(ObjectManager $manager, User $assignee, string $title, string $customer, Priority $priority, \DateTimeImmutable $start, int $slotMinutes): Job
    {
        $job = (new Job())
            ->setTitle($title)
            ->setCustomer($customer)
            ->setPriority($priority)
            ->setPlannedMinutes($slotMinutes)
            ->setAssignee($assignee)
            ->schedule($start, $start->modify(sprintf('+%d minutes', $slotMinutes)));
        $manager->persist($job);

        return $job;
    }

    private function track(ObjectManager $manager, Job $job, \DateTimeImmutable $start, \DateTimeImmutable $end): TimeEntry
    {
        \assert(null !== $job->getAssignee());

        $entry = (new TimeEntry($job->getAssignee(), $job, $start))->stop($end);
        $manager->persist($entry);

        return $entry;
    }

    private function nextWorkday(\DateTimeImmutable $day): \DateTimeImmutable
    {
        $next = $day->modify('+1 day');

        return (int) $next->format('N') >= 6 ? $next->modify('next monday') : $next;
    }
}
