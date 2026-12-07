<?php

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Dosya eklerinin kuralları ve saklanması. İzinli türler, boyut ve adet sınırı burada, tek yerde durur.
 * Dosyalar public/ dışında (app.upload_dir) saklanır; yalnızca AttachmentController üzerinden, girişle indirilir.
 */
final class AttachmentStorage
{
    /** Uzantı => sunucunun içerikten saptayabileceği MIME türleri. */
    public const ALLOWED = [
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public const MAX_BYTES = 20 * 1024 * 1024;
    public const MAX_FILES = 10;
    public const TOO_LARGE = 'Dosya çok büyük (en fazla 20 MB).';

    /** İndirmede gönderilecek tür (saptanan tür yerine uzantıya göre sabit, güvenli tür). */
    private const SERVE_AS = [
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    public function __construct(
        #[Autowire('%app.upload_dir%')]
        private readonly string $uploadDir,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Dosya kurallara uyuyorsa null, uymuyorsa kullanıcıya gösterilecek Türkçe hata. */
    public static function validate(UploadedFile $file): ?string
    {
        if (in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
            return self::TOO_LARGE;
        }
        if (!$file->isValid()) {
            return sprintf('"%s" yüklenemedi, tekrar deneyin.', $file->getClientOriginalName());
        }

        $name = $file->getClientOriginalName();
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$extension])) {
            return sprintf('"%s": bu dosya türüne izin verilmiyor. İzinli türler: PDF, Word, Excel, CSV, JPG, PNG.', $name);
        }
        if ((int) $file->getSize() > self::MAX_BYTES) {
            return sprintf('"%s": %s', $name, self::TOO_LARGE);
        }
        if ((int) $file->getSize() === 0) {
            return sprintf('"%s" boş bir dosya.', $name);
        }
        if (!in_array($file->getMimeType(), self::ALLOWED[$extension], true)) {
            return sprintf('"%s": dosyanın içeriği .%s uzantısıyla uyuşmuyor.', $name, $extension);
        }

        return null;
    }

    /** Dosyayı diske taşır ve kaydını oluşturur (flush çağıranın işidir). */
    public function store(UploadedFile $file, Task $task, ?SubTask $subTask, User $user): Attachment
    {
        $now = $this->clock->now();
        $extension = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        $relative = $now->format('Y/m').'/'.bin2hex(random_bytes(16)).'.'.$extension;
        $size = (int) $file->getSize();

        $file->move(dirname($this->uploadDir.'/'.$relative), basename($relative));

        $attachment = new Attachment($task, $subTask, $user, $this->cleanName($file->getClientOriginalName()), $relative, self::SERVE_AS[$extension], $size, $now);
        $this->em->persist($attachment);

        return $attachment;
    }

    public function path(Attachment $attachment): string
    {
        return $this->uploadDir.'/'.$attachment->getStoredPath();
    }

    /** Kaydı ve diskteki dosyayı siler. */
    public function remove(Attachment $attachment): void
    {
        $path = $this->path($attachment);
        $this->em->remove($attachment);
        $this->em->flush();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** Dosya adındaki yol ve kontrol karakterlerini temizler (gösterim ve indirme adı için). */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? 'dosya';

        return '' === trim($name) ? 'dosya' : trim($name);
    }
}
