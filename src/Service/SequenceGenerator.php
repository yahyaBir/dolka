<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * Eşzamanlılığa dayanıklı sayaç: aynı ad için her çağrı benzersiz, artan bir sayı döner.
 *
 * "UPDATE … RETURNING" tek ifadede satırı kilitleyip artırır (PostgreSQL ve SQLite ≥ 3.35);
 * iki istek aynı anda gelse bile biri diğerini bekler, aynı numara iki kez verilmez.
 * Sonradan kaydı başarısız olan bir işlem numarada boşluk bırakabilir; bu kabul edilebilir.
 */
final class SequenceGenerator
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function next(string $name): int
    {
        // Sayaç yoksa 0'dan oluştur; başka bir istek aynı anda oluşturduysa sessizce geç.
        $this->connection->executeStatement(
            'INSERT INTO sequence_counter (name, value) VALUES (?, 0) ON CONFLICT (name) DO NOTHING',
            [$name],
        );

        $value = $this->connection->fetchOne(
            'UPDATE sequence_counter SET value = value + 1 WHERE name = ? RETURNING value',
            [$name],
        );

        if (false === $value) {
            throw new \RuntimeException(sprintf('"%s" sayacı artırılamadı.', $name));
        }

        return (int) $value;
    }
}
