<?php

namespace App\Form\DataTransformer;

use App\Util\Quantity;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Metin kutusundaki Türkçe sayıyı ("2,5", "1.234,50") bcmath biçimine ("2.500") çevirir ve tersi.
 * Boş değer null olur. Geçersiz girişte alan "invalid_message" hatasını gösterir.
 *
 * @implements DataTransformerInterface<string, string>
 */
final class DecimalTransformer implements DataTransformerInterface
{
    public function __construct(private readonly int $scale = Quantity::SCALE)
    {
    }

    public function transform(mixed $value): string
    {
        if (null === $value || '' === $value) {
            return '';
        }

        return Quantity::format((string) $value, $this->scale);
    }

    public function reverseTransform(mixed $value): ?string
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }
        $parsed = Quantity::fromInput((string) $value, $this->scale);
        if (null === $parsed) {
            throw new TransformationFailedException(sprintf('"%s" bir sayı değil.', (string) $value));
        }

        return $parsed;
    }
}
