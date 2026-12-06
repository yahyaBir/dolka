<?php

namespace App\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:user:create', description: 'Komut satırından kullanıcı oluşturur (ilk yönetici için).')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'Kullanıcı adı')
            ->addArgument('fullName', InputArgument::REQUIRED, 'Ad soyad')
            ->addOption('password', 'p', InputOption::VALUE_REQUIRED, 'Şifre (verilmezse sorulur)')
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Yönetici yetkisi ver');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $password = $input->getOption('password') ?? $io->askHidden('Şifre');
        if (!is_string($password) || mb_strlen($password) < 6) {
            $io->error('Şifre en az 6 karakter olmalı.');

            return Command::FAILURE;
        }

        $user = (new User())
            ->setUsername($input->getArgument('username'))
            ->setFullName($input->getArgument('fullName'))
            ->setPrimaryRole($input->getOption('admin') ? User::ROLE_ADMIN : User::ROLE_USER);
        $user->setPassword($this->hasher->hashPassword($user, $password));

        $violations = $this->validator->validate($user);
        if (count($violations) > 0) {
            foreach ($violations as $v) {
                $io->error($v->getPropertyPath().': '.$v->getMessage());
            }

            return Command::FAILURE;
        }

        $this->em->persist($user);
        $this->em->flush();
        $io->success(sprintf('%s (%s) oluşturuldu: %s', $user->getFullName(), $user->getUsername(), $user->getPrimaryRoleLabel()));

        return Command::SUCCESS;
    }
}
