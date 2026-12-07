<?php

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\AttachmentStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Görev / alt görev dosya ekleri. Giriş yapmış herkes yükler ve görür; yükleyen ya da yönetici siler.
 * Kurallar (tür, boyut, adet) AttachmentStorage'da.
 */
final class AttachmentController extends AbstractController
{
    public function __construct(
        private readonly AttachmentStorage $storage,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/gorevler/{id}/ekler', name: 'app_attachment_upload_task', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function uploadToTask(Request $request, Task $task, #[CurrentUser] User $user): RedirectResponse
    {
        return $this->upload($request, $task, null, $user, $this->generateUrl('app_task_show', ['id' => $task->getId()]));
    }

    #[Route('/alt-gorevler/{id}/ekler', name: 'app_attachment_upload_subtask', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function uploadToSubTask(Request $request, SubTask $subTask, #[CurrentUser] User $user): RedirectResponse
    {
        return $this->upload($request, $subTask->getTask(), $subTask, $user, $this->generateUrl('app_subtask_show', ['id' => $subTask->getId()]));
    }

    #[Route('/ekler/{id}', name: 'app_attachment_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function download(Attachment $attachment): Response
    {
        $path = $this->storage->path($attachment);
        if (!is_file($path)) {
            throw $this->createNotFoundException('Dosya bulunamadı.');
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $attachment->getMimeType());
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->setContentDisposition(
            $attachment->isInline() ? ResponseHeaderBag::DISPOSITION_INLINE : ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $attachment->getOriginalName(),
            $this->asciiFallback($attachment->getOriginalName()),
        );

        return $response;
    }

    #[Route('/ekler/{id}/sil', name: 'app_attachment_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Attachment $attachment, #[CurrentUser] User $user): RedirectResponse
    {
        if (!$attachment->isOwnedBy($user) && !$this->isGranted(User::ROLE_ADMIN)) {
            throw $this->createAccessDeniedException('Bu dosyayı yalnızca yükleyen kişi ya da yönetici silebilir.');
        }

        $back = $this->pageOf($attachment);
        if (!$this->isCsrfTokenValid('attachment_delete_'.$attachment->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.');
        } else {
            $name = $attachment->getOriginalName();
            $this->storage->remove($attachment);
            $this->addFlash('success', sprintf('"%s" silindi.', $name));
        }

        return $this->redirect($back.'#dosyalar', Response::HTTP_SEE_OTHER);
    }

    private function upload(Request $request, Task $task, ?SubTask $subTask, User $user, string $back): RedirectResponse
    {
        $back .= '#dosyalar';
        // post_max_size aşılınca PHP gövdeyi atar: alan da dosya da gelmez, yalnızca Content-Length vardır.
        if (0 === $request->request->count() && 0 === $request->files->count() && (int) $request->server->get('CONTENT_LENGTH') > 0) {
            $this->addFlash('error', AttachmentStorage::TOO_LARGE);

            return $this->redirect($back, Response::HTTP_SEE_OTHER);
        }
        if (!$this->isCsrfTokenValid('attachment_upload', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.');

            return $this->redirect($back, Response::HTTP_SEE_OTHER);
        }

        $files = array_values(array_filter((array) $request->files->all('files'), static fn ($f) => $f instanceof UploadedFile));
        if ([] === $files) {
            $this->addFlash('error', 'Yüklemek için en az bir dosya seçin.');
        } elseif (count($files) > AttachmentStorage::MAX_FILES) {
            $this->addFlash('error', sprintf('Tek seferde en çok %d dosya yükleyebilirsiniz.', AttachmentStorage::MAX_FILES));
        } else {
            // Önce hepsi kontrol edilir: biri bile kurala uymazsa hiçbiri kaydedilmez.
            $errors = array_filter(array_map(AttachmentStorage::validate(...), $files));
            if ([] !== $errors) {
                $this->addFlash('error', implode(' ', $errors));
            } else {
                foreach ($files as $file) {
                    $this->storage->store($file, $task, $subTask, $user);
                }
                $this->em->flush();
                $this->addFlash('success', 1 === count($files) ? sprintf('"%s" yüklendi.', $files[0]->getClientOriginalName()) : sprintf('%d dosya yüklendi.', count($files)));
            }
        }

        return $this->redirect($back, Response::HTTP_SEE_OTHER);
    }

    private function pageOf(Attachment $attachment): string
    {
        return null !== $attachment->getSubTask()
            ? $this->generateUrl('app_subtask_show', ['id' => $attachment->getSubTask()->getId()])
            : $this->generateUrl('app_task_show', ['id' => $attachment->getTask()->getId()]);
    }

    /** Content-Disposition'ın eski tarayıcılar için ASCII adı ("Şasi çizimi.pdf" → "Sasi cizimi.pdf"). */
    private function asciiFallback(string $name): string
    {
        $ascii = strtr($name, ['ş' => 's', 'Ş' => 'S', 'ı' => 'i', 'İ' => 'I', 'ğ' => 'g', 'Ğ' => 'G', 'ü' => 'u', 'Ü' => 'U', 'ö' => 'o', 'Ö' => 'O', 'ç' => 'c', 'Ç' => 'C']);
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $ascii) ?? 'dosya';

        return str_replace(['/', '\\', '%', '"'], '_', $ascii);
    }
}
