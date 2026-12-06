<?php

namespace App\Tests\Support;

use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\MachineType;
use App\Entity\StockItem;
use App\Enum\AttributeType;
use App\Enum\Unit;
use App\Service\StockService;
use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Service\ProjectCodeGenerator;
use App\Service\TaskStatusCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fonksiyonel testlerin ortak tabanı: her testten önce boş bir şema kurar
 * ve kullanıcı oluşturmak için yardımcılar sağlar.
 */
abstract class DatabaseTestCase extends WebTestCase
{
    protected const PASSWORD = 'secret123';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->resetDatabase();
    }

    /** Şema bu PHPUnit çalıştırmasında kuruldu mu (PostgreSQL'de her testte yeniden kurmak yerine tablolar boşaltılır). */
    private static bool $schemaReady = false;

    private function resetDatabase(): void
    {
        $conn = $this->em->getConnection();
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($this->em);

        if (!$conn->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $tool->dropSchema($meta);
            $tool->createSchema($meta);

            return;
        }

        if (!self::$schemaReady) {
            // Önceki çalıştırmalardan (ya da migration'lardan) kalan her şeyi sil, şemayı entity'lerden kur.
            $conn->executeStatement('DROP SCHEMA public CASCADE');
            $conn->executeStatement('CREATE SCHEMA public');
            $tool->createSchema($meta);
            self::$schemaReady = true;

            return;
        }

        $tables = array_unique(array_map(
            static fn ($m) => $conn->quoteSingleIdentifier($m->getTableName()),
            array_filter($meta, static fn ($m) => !$m->isMappedSuperclass && !$m->isEmbeddedClass),
        ));
        $conn->executeStatement('TRUNCATE '.implode(', ', $tables).' RESTART IDENTITY CASCADE');
    }

    protected function makeUser(string $username, string $role = User::ROLE_USER, bool $active = true, string $password = self::PASSWORD): User
    {
        $user = (new User())
            ->setUsername($username)
            ->setFullName(ucfirst($username).' Test')
            ->setPrimaryRole($role)
            ->setActive($active);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /**
     * Herhangi bir entity'yi veritabanından taze okur (kimlik haritası temizlenir).
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function reload(object $entity): object
    {
        $this->em->clear();

        return $this->em->getRepository($entity::class)->find($entity->getId());
    }

    /** @param array<string, array{0: AttributeType, 1?: ?string, 2?: list<string>, 3?: bool}> $attributes ad => [tür, birim, seçenekler, zorunlu] */
    protected function makeCategory(string $name = 'Sac', string $prefix = 'SAC', array $attributes = [], Unit $unit = Unit::Piece): Category
    {
        $category = (new Category($name, $prefix))->setDefaultUnit($unit);
        foreach ($attributes as $attrName => $def) {
            $category->addAttribute(
                (new CategoryAttribute($attrName, $def[0]))
                    ->setUnit($def[1] ?? null)
                    ->setChoices($def[2] ?? [])
                    ->setRequired($def[3] ?? false),
            );
        }
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    /** Kartı StockService ile oluşturur (kod + açılış hareketi). */
    protected function makeStockItem(Category $category, string $name = 'DKP sac 2mm', string $quantity = '0', ?User $by = null, ?callable $configure = null): StockItem
    {
        $by ??= $this->makeUser('depocu'.bin2hex(random_bytes(3)), User::ROLE_DEPO);
        $item = (new StockItem($category, $by))->setName($name);
        if (null !== $configure) {
            $configure($item);
        }
        static::getContainer()->get(StockService::class)->create($item, $quantity, $by);

        return $item;
    }

    protected function makeMachineType(string $name = 'Rotary Line', bool $active = true): MachineType
    {
        $type = (new MachineType($name))->setActive($active);
        $this->em->persist($type);
        $this->em->flush();

        return $type;
    }

    protected function makeProject(User $createdBy, string $name = 'Test Projesi', ProjectStatus $status = ProjectStatus::Planning): Project
    {
        $project = (new Project($createdBy))->setName($name)->setCustomer('Test Müşteri')->setStatus($status);
        static::getContainer()->get(ProjectCodeGenerator::class)->assign($project);
        $this->em->persist($project);
        $this->em->flush();

        return $project;
    }

    protected function makeTask(Project $project, string $title = 'Şasi imalatı', ?User $createdBy = null): Task
    {
        $task = (new Task($project, $createdBy ?? $project->getCreatedBy()))->setTitle($title);
        $this->em->persist($task);
        $this->em->flush();

        return $task;
    }

    /** $status workflow'u atlayarak doğrudan yazılır (yalnızca test hazırlığı için). */
    protected function makeSubTask(Task $task, ?User $assignee = null, string $title = 'Kesim', WorkStatus $status = WorkStatus::Todo): SubTask
    {
        $sub = (new SubTask($task))->setTitle($title)->setAssignee($assignee);
        $sub->setMarking($status->value);
        static::getContainer()->get(TaskStatusCalculator::class)->refresh($task);
        $this->em->persist($sub);
        $this->em->flush();

        return $sub;
    }

    /** Alt göreve (ve onun görevine) malzeme bağlar. $planned saklama biçiminde ("10" / "2.500"). */
    protected function makeMaterial(SubTask $subTask, StockItem $item, string $planned = '1', ?User $by = null): TaskMaterial
    {
        $material = new TaskMaterial($subTask->getTask(), $item, $subTask, $planned, $by ?? $subTask->getTask()->getCreatedBy(), new \DateTimeImmutable());
        $this->em->persist($material);
        $this->em->flush();

        return $material;
    }

    /** Servis testlerinde workflow guard'larının (is_granted, user) göreceği oturum. */
    protected function actAs(User $user): void
    {
        static::getContainer()->get('security.token_storage')->setToken(
            new UsernamePasswordToken($user, 'main', $user->getRoles()),
        );
    }

    protected function passwordMatches(User $user, string $plain): bool
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $plain);
    }
}
