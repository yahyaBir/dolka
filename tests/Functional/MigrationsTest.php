<?php

namespace App\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Migration'lar boş bir PostgreSQL veritabanını entity eşlemeleriyle birebir aynı şemaya getirmeli
 * ve geri alındığında uygulama tablosu bırakmamalı. (Canlı sunucu şemayı yalnızca migration'larla kurar.)
 */
final class MigrationsTest extends KernelTestCase
{
    private Connection $conn;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->conn = $this->em->getConnection();

        if (!$this->conn->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            self::markTestSkipped('Migration\'lar PostgreSQL için yazıldı.');
        }

        $this->conn->executeStatement('DROP SCHEMA public CASCADE');
        $this->conn->executeStatement('CREATE SCHEMA public');
    }

    protected function tearDown(): void
    {
        // Sonraki veritabanı testleri tam şemaya güvenir (tabloları yalnızca boşaltırlar).
        if (isset($this->conn) && $this->conn->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            $this->migrate('latest');
        }

        parent::tearDown();
    }

    public function testMigrationsBuildSchemaMatchingTheEntities(): void
    {
        $this->migrate('latest');

        $tool = new SchemaTool($this->em);
        $diff = array_values(array_filter(
            $tool->getUpdateSchemaSql($this->em->getMetadataFactory()->getAllMetadata()),
            static fn (string $sql) => !str_contains($sql, 'doctrine_migration_versions'), // migration'ların kendi takip tablosu
        ));

        self::assertSame([], $diff, "Migration'lar ile entity eşlemeleri arasında fark var:\n".implode("\n", $diff));
    }

    public function testMigrationsCanBeRolledBackCompletely(): void
    {
        $this->migrate('latest');
        $this->migrate('first');

        $tables = $this->conn->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");

        self::assertSame(['doctrine_migration_versions'], $tables);
    }

    private function migrate(string $version): void
    {
        // Migration yapılandırması bir çalıştırmadan sonra dondurulur; her çalıştırma taze bir kernel ister.
        self::ensureKernelShutdown();
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->conn = $this->em->getConnection();

        $app = new Application(self::$kernel);
        $tester = new CommandTester($app->find('doctrine:migrations:migrate'));
        $tester->execute(['version' => $version], ['interactive' => false]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }
}
