<?php

namespace App\Command;

use App\Entity\League;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Bootstrap accounts until the super-admin UI exists:
 *   bin/console app:user:create root secret --super
 *   bin/console app:user:create kemin-admin secret --league=kemin
 */
#[AsCommand(name: 'app:user:create', description: 'Create a super admin or a league admin')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED)
            ->addArgument('password', InputArgument::REQUIRED)
            ->addOption('super', null, InputOption::VALUE_NONE, 'Grant ROLE_SUPER_ADMIN')
            ->addOption('league', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'League slug(s) to manage');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = (new User())->setUsername($input->getArgument('username'));
        $user->setPassword($this->hasher->hashPassword($user, $input->getArgument('password')));
        $user->setRoles([$input->getOption('super') ? User::ROLE_SUPER_ADMIN : User::ROLE_LEAGUE_ADMIN]);

        foreach ($input->getOption('league') as $slug) {
            $league = $this->em->getRepository(League::class)->findOneBy(['slug' => $slug]);
            if (!$league) {
                $io->error(sprintf('League "%s" not found.', $slug));

                return Command::FAILURE;
            }
            $user->addLeague($league);
        }

        $this->em->persist($user);
        $this->em->flush();
        $io->success(sprintf('User "%s" created.', $user->getUsername()));

        return Command::SUCCESS;
    }
}
