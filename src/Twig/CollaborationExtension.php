<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/** Yorum, dosya eki ve bildirim ekranları için Twig yardımcıları. */
final class CollaborationExtension
{
    /** {{ attachment.size|file_size }} → "820 B", "14 KB", "2,4 MB" */
    #[AsTwigFilter('file_size')]
    public function fileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024).' KB';
        }

        return number_format($bytes / 1024 / 1024, 1, ',', '.').' MB';
    }
}
