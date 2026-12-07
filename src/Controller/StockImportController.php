<?php

namespace App\Controller;

use App\Entity\User;
use App\Service\StockImporter;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Excel/CSV'den toplu stok kartı (depo sorumlusu). Yükle → önizle → onayla. Yüklenen dosya onaya kadar
 * var/imports altında rastgele adla durur; oturumdaki anahtarla bulunur, aktarımdan sonra silinir.
 */
#[Route('/stok/ice-aktar')]
#[IsGranted(User::ROLE_DEPO)]
final class StockImportController extends AbstractController
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const EXTENSIONS = ['xlsx', 'xls', 'csv', 'txt'];
    private const SESSION_KEY = 'stock_import';

    public function __construct(
        private readonly StockImporter $importer,
        #[Autowire('%kernel.project_dir%/var/imports')] private readonly string $dir,
    ) {
    }

    #[Route('', name: 'app_stock_import', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('stock/import/index.html.twig');
    }

    #[Route('/sablon.xlsx', name: 'app_stock_import_template', methods: ['GET'])]
    public function template(): StreamedResponse
    {
        $book = $this->importer->template();
        $response = new StreamedResponse(static fn () => (new Xlsx($book))->save('php://output'));
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'stok-kartlari-sablon.xlsx'));

        return $response;
    }

    #[Route('/onizle', name: 'app_stock_import_preview', methods: ['POST'])]
    public function preview(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('stock_import', (string) $request->request->get('_token'))) {
            return $this->back('Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.');
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->back('Bir dosya seçin.');
        }
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, self::EXTENSIONS, true)) {
            return $this->back('Yalnızca Excel (.xlsx, .xls) ya da CSV dosyası yüklenebilir.');
        }
        if ($file->getSize() > self::MAX_BYTES) {
            return $this->back('Dosya en fazla 5 MB olabilir.');
        }

        $this->forget($request);
        $token = bin2hex(random_bytes(16));
        $file->move($this->dir, $token.'.'.$extension);
        $request->getSession()->set(self::SESSION_KEY, ['token' => $token, 'extension' => $extension, 'name' => $file->getClientOriginalName()]);

        return $this->renderPreview($request, $user);
    }

    #[Route('/aktar', name: 'app_stock_import_run', methods: ['POST'])]
    public function run(Request $request, #[CurrentUser] User $user): Response
    {
        $pending = $request->getSession()->get(self::SESSION_KEY);
        if (!$this->isCsrfTokenValid('stock_import_run', (string) $request->request->get('_token'))
            || !is_array($pending) || ($pending['token'] ?? null) !== $request->request->get('token')) {
            return $this->back('Önizleme süresi doldu. Dosyayı yeniden yükleyin.');
        }

        $read = $this->importer->read($this->path($pending), $pending['extension'], $user);
        if (!self::isClean($read)) {
            return $this->renderPreview($request, $user);
        }

        $count = $this->importer->import($read['rows'], $user);
        $this->forget($request);
        $this->addFlash('success', sprintf('%d stok kartı aktarıldı.', $count));

        return $this->redirectToRoute('app_stock_index', [], Response::HTTP_SEE_OTHER);
    }

    private function renderPreview(Request $request, User $user): Response
    {
        $pending = $request->getSession()->get(self::SESSION_KEY);
        $read = $this->importer->read($this->path($pending), $pending['extension'], $user);
        $clean = self::isClean($read);

        return $this->render('stock/import/preview.html.twig', [
            'read' => $read,
            'clean' => $clean,
            'file_name' => $pending['name'],
            'token' => $pending['token'],
            'error_rows' => array_values(array_filter($read['rows'], static fn (array $r) => [] !== $r['errors'])),
        ], new Response(null, $clean ? 200 : 422));
    }

    /** @param array{errors: list<string>, rows: list<array{errors: list<string>}>} $read */
    private static function isClean(array $read): bool
    {
        return [] === $read['errors'] && [] !== $read['rows'] && [] === array_filter($read['rows'], static fn (array $r) => [] !== $r['errors']);
    }

    /** @param array{token: string, extension: string} $pending */
    private function path(array $pending): string
    {
        return $this->dir.'/'.$pending['token'].'.'.$pending['extension'];
    }

    private function forget(Request $request): void
    {
        $pending = $request->getSession()->get(self::SESSION_KEY);
        if (is_array($pending) && preg_match('/^[a-f0-9]{32}$/', (string) ($pending['token'] ?? '')) && in_array($pending['extension'] ?? '', self::EXTENSIONS, true)) {
            @unlink($this->path($pending));
        }
        $request->getSession()->remove(self::SESSION_KEY);
    }

    private function back(string $error): Response
    {
        $this->addFlash('error', $error);

        return $this->redirectToRoute('app_stock_import', [], Response::HTTP_SEE_OTHER);
    }
}
