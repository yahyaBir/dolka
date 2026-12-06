<?php

namespace App\Entity;

use App\Enum\AttributeType;
use App\Util\Quantity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Kategoriye özel teknik özellik alanı: örn. Sac → "Kalınlık" (sayı, mm), "Kalite" (seçim: DKP, Paslanmaz 304…).
 * Stok kartındaki değerler bu alanın id'si ile saklanır; ad değişse de değerler korunur.
 */
#[ORM\Entity]
#[ORM\Table(name: 'category_attribute')]
class CategoryAttribute
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'attributes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Category $category = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Alan adı boş olamaz.')]
    #[Assert\Length(max: 60)]
    private string $name = '';

    #[ORM\Column(length: 10, enumType: AttributeType::class)]
    private AttributeType $type = AttributeType::Number;

    /** Sayı alanlarında birim: mm, inç, bar, V… */
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $unit = null;

    /** @var list<string> Seçim listesi seçenekleri. */
    #[ORM\Column(type: Types::JSON)]
    private array $choices = [];

    #[ORM\Column]
    private bool $required = false;

    #[ORM\Column]
    private int $position = 0;

    public function __construct(string $name = '', AttributeType $type = AttributeType::Number)
    {
        $this->name = trim($name);
        $this->type = $type;
    }

    public function getId(): ?int { return $this->id; }

    public function getCategory(): ?Category { return $this->category; }
    public function setCategory(?Category $category): static { $this->category = $category; return $this; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }

    public function getType(): AttributeType { return $this->type; }
    public function setType(AttributeType $type): static { $this->type = $type; return $this; }

    public function getUnit(): ?string { return $this->unit; }
    public function setUnit(?string $unit): static { $this->unit = $unit ? trim($unit) : null; return $this; }

    /** @return list<string> */
    public function getChoices(): array { return $this->choices; }

    /** @param iterable<string> $choices boş ve tekrar edenler atılır */
    public function setChoices(iterable $choices): static
    {
        $clean = [];
        foreach ($choices as $choice) {
            $choice = trim((string) $choice);
            if ('' !== $choice && !in_array($choice, $clean, true)) {
                $clean[] = $choice;
            }
        }
        $this->choices = $clean;

        return $this;
    }

    /** Formda tek metin alanı: her satır bir seçenek. */
    public function getChoicesText(): string { return implode("\n", $this->choices); }
    public function setChoicesText(?string $text): static { return $this->setChoices(preg_split('/\R/u', (string) $text) ?: []); }

    public function isRequired(): bool { return $this->required; }
    public function setRequired(bool $required): static { $this->required = $required; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }

    /** Değeri ekranda gösterir: "2 mm", "Paslanmaz 304". */
    public function format(mixed $value): string
    {
        if (null === $value || '' === $value) {
            return '—';
        }
        if (AttributeType::Number === $this->type) {
            $value = Quantity::format((string) $value);
        }

        return trim($value.' '.($this->unit ?? ''));
    }

    #[Assert\Callback]
    public function validateChoices(ExecutionContextInterface $context): void
    {
        if (AttributeType::Choice === $this->type && count($this->choices) < 2) {
            $context->buildViolation('Seçim listesi için en az 2 seçenek yazın (her satıra bir tane).')
                ->atPath('choicesText')
                ->addViolation();
        }
    }
}
