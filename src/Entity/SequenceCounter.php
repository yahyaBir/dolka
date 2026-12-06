<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Adlandırılmış sayaçlar (örn. "project_code:2026", "task_number:15").
 * Yalnızca App\Service\SequenceGenerator üzerinden, atomik SQL ile artırılır;
 * eşzamanlı isteklerde aynı numaranın iki kez verilmesini önler.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'sequence_counter')]
class SequenceCounter
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 80)]
        private string $name,
        #[ORM\Column]
        private int $value = 0,
    ) {
    }

    public function getName(): string { return $this->name; }
    public function getValue(): int { return $this->value; }
}
