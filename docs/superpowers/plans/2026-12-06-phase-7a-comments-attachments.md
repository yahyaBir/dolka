# Faz 7a — Yorumlar, Dosya Ekleri, Bildirimler Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Görev/alt göreve yorum ve dosya eki; yorumda `@kullaniciadi` anma ile uygulama içi bildirim ve zil.

**Architecture:** Üç yeni entity (`Comment`, `Attachment`, `Notification`), her biri `task` (zorunlu) + `subTask` (boş olabilir).
Kurallar servislerde: `AttachmentStorage` (tür/boyut/saklama), `MentionParser` (ayrıştırma), `CommentService` (yaz/düzenle/sil + bildirim).
Ekranlar sunucu tarafı Twig + Turbo; ortak parçalar `_partials/comments.html.twig`, `_partials/attachments.html.twig` hem görev hem alt görev sayfasında.

**Tech Stack:** Symfony 7.4, Doctrine ORM 3 (PostgreSQL 15), Twig + Stimulus/Turbo, Tailwind v4, PHPUnit 12, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-06-phase-7a-comments-attachments-design.md`

## Global Constraints

- Arayüz Türkçe; commit İngilizce Conventional Commits (`feat(task)`, `test(task)`, `chore(infra)`); dal `feature/phase-7-comments-attachments`.
- İzinli uzantılar `pdf, doc, docx, xls, xlsx, csv, jpg, jpeg, png`; en büyük 20 MB; tek seferde en çok 10 dosya — `AttachmentStorage` sabitlerinde, tek yerde.
- Dosyalar `%kernel.project_dir%/var/uploads/attachments` (parametre `app.upload_dir`; test ortamında `%kernel.project_dir%/var/test-uploads`), `public/` dışında.
- Yorum gövdesi 1–5000 karakter, düz metin; HTML kaçırılır.
- Anma deseni `@([a-z0-9._-]+)` (büyük/küçük harf duyarsız), yalnız aktif kullanıcılar; yazar kendini anarsa bildirim yok.
- Yetki: herkes (ROLE_USER) yorum yazar ve dosya yükler; kendi yorumunu/dosyasını düzenler/siler; ROLE_ADMIN hepsini.
- Her şema değişikliği migration ile; `MigrationsTest` yeşil kalır. Her görev sonunda `php -d xdebug.mode=off bin/phpunit` yeşil.

## Review Focus

1. Dosya uzantısı izinli ama içerik başka tür (ör. `.pdf` adlı HTML) → reddedilir. — Task 2 `testContentNotMatchingExtensionIsRejected`.
2. PHP `post_max_size` aşıldığında istek gövdesi boş gelir → sessiz boş form yerine "Dosya çok büyük" mesajı. — Task 2 `testOversizedPostShowsTooLargeMessage`.
3. Başkasının yorumunu/dosyasını düzenleme-silme adreslerine doğrudan POST (çalışan) → 403, değişiklik yok. — Task 2 `testWorkerCannotDeleteOthersFile`, Task 3 `testWorkerCannotEditOrDeleteOthersComment`.
4. Yorumda HTML/script (`<script>`) ve `@` ile var olmayan/pasif kullanıcı → kaçırılmış metin olarak görünür, bildirim yok. — Task 3 `testBodyIsEscapedAndUnknownMentionsIgnored`.
5. Bildirimin yorumu silinince → bildirim de gider, zil sayısı düşer; başkasının bildirimini okundu yapma isteği → 404. — Task 4 `testDeletingCommentRemovesItsNotifications`, `testCannotOpenSomeoneElsesNotification`.

---

### Task 1: Veri modeli + migration

**Files:** Create `src/Entity/{Comment,Attachment,Notification}.php`, `src/Repository/{Comment,Attachment,Notification}Repository.php`, migration (diff). Test `tests/Unit/Entity/CollaborationModelTest.php`.

**Interfaces — Produces:**
- `Comment::__construct(Task $task, ?SubTask $subTask, User $author, string $body, \DateTimeImmutable $at)`; `getTask() getSubTask() getAuthor(): ?User getBody() getCreatedAt() getEditedAt()`; `edit(string $body, \DateTimeImmutable $at): void` (editedAt set); `isOwnedBy(User): bool`.
- `Attachment::__construct(Task $task, ?SubTask $subTask, User $uploadedBy, string $originalName, string $storedPath, string $mimeType, int $size, \DateTimeImmutable $at)`; getters; `isOwnedBy(User): bool`; `isInline(): bool` (pdf/jpeg/png MIME).
- `Notification::__construct(User $recipient, ?User $actor, string $type, Comment $comment, \DateTimeImmutable $at)`; `TYPE_MENTION = 'mention'`; `isRead() markRead(\DateTimeImmutable)`.
- Repos: `CommentRepository::findForTask(Task)` (subTask NULL, eskiden yeniye), `findForSubTask(SubTask)`; aynı ikisi `AttachmentRepository`'de (yeniden eskiye); `NotificationRepository::countUnread(User): int`, `findForUser(User, int $limit = 50)`, `markAllRead(User, \DateTimeImmutable): int`.
- FK: task/subTask CASCADE; author/uploadedBy/actor SET NULL; recipient CASCADE; comment CASCADE. İndeks notification(recipient_id, read_at).

- [ ] Test: `testCommentEditSetsEditedAt`, `testOwnership`, `testAttachmentInlineOnlyForPdfAndImages`, `testNotificationMarkRead`. FAIL → yaz → migration diff + gözden geçir (açıklama, down `DROP TABLE IF EXISTS … CASCADE`) → migrate/prev/migrate, schema:validate → PASS (+ MigrationsTest) → commit `feat(task): add comments, attachments and notifications models`.

### Task 2: Dosya ekleri

**Files:** Create `src/Service/AttachmentStorage.php`, `src/Controller/AttachmentController.php`, `templates/_partials/attachments.html.twig`; modify `config/services.yaml` (parametre), `config/packages/test/…` ya da `when@test` parametresi, `templates/task/show.html.twig`, `templates/subtask/show.html.twig`, controller'lar (listeyi ver), `README.md`, `playwright.config.ts` (webServer `-d upload_max_filesize=20M -d post_max_size=210M`). Test `tests/Unit/Service/AttachmentStorageTest.php`, `tests/Functional/Collaboration/AttachmentTest.php`.

**Interfaces — Produces:**
- `AttachmentStorage::ALLOWED` (uzantı => izinli MIME listesi), `MAX_BYTES = 20 * 1024 * 1024`, `MAX_FILES = 10`.
- `AttachmentStorage::validate(UploadedFile $file): ?string` (Türkçe hata ya da null) — uzantı (küçük harf) izinli mi, `$file->getMimeType()` (içerikten) o uzantının listesinde mi, boyut ≤ MAX, yükleme hatası (`UPLOAD_ERR_INI_SIZE` → "Dosya çok büyük (en fazla 20 MB).").
- `AttachmentStorage::store(UploadedFile, Task, ?SubTask, User): Attachment` (diske taşı `yyyy/mm/<uuid>.<uzantı>`, persist), `path(Attachment): string`, `remove(Attachment): void` (entity + dosya).
- Rotalar: `app_attachment_upload` POST `/gorevler/{id}/ekler` ve `/alt-gorevler/{id}/ekler` (iki rota, aynı işleyici; CSRF `attachment_upload`), `app_attachment_download` GET `/ekler/{id}` (`BinaryFileResponse`, inline/attachment, orijinal ad, `nosniff`), `app_attachment_delete` POST `/ekler/{id}/sil` (CSRF `attachment_delete_{id}`; sahip ya da admin, değilse 403). Yükleme sonrası geri dönüş: ilgili sayfa `#dosyalar`.
- Boş gövdeli POST (`post_max_size` aşımı: `$request->request->count() === 0 && CONTENT_LENGTH > 0`) → flash "Dosya çok büyük (en fazla 20 MB)."

- [ ] Testler: unit `testAllowedTypesAccepted`, `testDisallowedExtensionRejected` (`.exe`, `.svg`, `.html`), `testContentNotMatchingExtensionIsRejected` (HTML içerik `.pdf` adıyla); fonksiyonel `testUploadPdfToTaskAndDownloadInline`, `testUploadToSubTaskShowsOnlyThere`, `testWordFileDownloadsAsAttachment`, `testAnonymousCannotDownload` (girişe yönlenir), `testOwnerAndAdminCanDelete` (dosya diskten de silinir), `testWorkerCannotDeleteOthersFile`, `testOversizedPostShowsTooLargeMessage`, `testTooManyFilesRejected`. Testlerde dosyalar `tests/Fixtures/files/` altında küçük örnekler (gerçek PDF başlığı `%PDF-1.4`, docx için gerçek küçük zip/docx). FAIL → uygula → PASS → commit `feat(task): attach files to tasks and subtasks`.

### Task 3: Yorumlar ve anma

**Files:** Create `src/Service/MentionParser.php`, `src/Service/CommentService.php`, `src/Controller/CommentController.php`, `src/Twig/CommentExtension.php` (filtre `comment_body`), `templates/_partials/comments.html.twig`, `templates/comment/_item.html.twig`, `templates/comment/edit.html.twig`, `assets/controllers/mention_controller.js`; modify görev/alt görev sayfaları. Test `tests/Unit/Service/MentionParserTest.php`, `tests/Functional/Collaboration/CommentTest.php`.

**Interfaces — Produces:**
- `MentionParser::usernames(string $body): list<string>` (küçük harf, tekil, sırayla); `MentionParser::resolve(string $body): list<User>` (aktif, eşleşen).
- `CommentService::add(Task $task, ?SubTask $subTask, User $author, string $body): Comment`; `edit(Comment, string $body): void`; `delete(Comment): void`. add/edit bildirim yaratır (Task 4'teki `NotificationService::mentioned(Comment, list<User> $users)` — Task 3'te CommentService bu çağrıyı yapar; Task 4 servisi doldurur. Task 3'te `NotificationService` sınıfı minimal: `mentioned()` bildirim persist eder).
- Gövde doğrulama: trim; boş → "Yorum boş olamaz."; > 5000 → "Yorum en fazla 5000 karakter olabilir."
- Rotalar: `app_comment_add` POST `/gorevler/{id}/yorumlar` ve `/alt-gorevler/{id}/yorumlar` (CSRF `comment_add`), `app_comment_edit` GET/POST `/yorumlar/{id}/duzenle` (Turbo Frame `yorum-{id}` içinde form), `app_comment_delete` POST `/yorumlar/{id}/sil` (CSRF `comment_delete_{id}`). Sahip ya da admin değilse 403. Geri dönüş: sayfa `#yorum-{id}`.
- `comment_body` filtresi: kaçır → bağlantı (http/https, `rel="noopener"`) → aktif kullanıcı anmalarını `<span class="mention">Ad Soyad</span>` → nl2br.
- Yorum kutusu: `data-controller="mention"`, `data-mention-users-value` = aktif kullanıcılar JSON `[{u: kullaniciadi, n: Ad Soyad}]`; `@` sonrası süzülen liste (en çok 8), ↑/↓/Enter/Esc, dokunma; seçince `@kullaniciadi ` yazılır.

- [ ] Testler: unit `testParsesUsernamesCaseInsensitiveUnique`, `testIgnoresEmailLikeText` (`ali@firma.com` anma değil: `@` öncesi harf/rakam varsa sayılmaz); fonksiyonel `testWorkerCommentsOnTaskAndSubTask`, `testEmptyAndTooLongRejected`, `testOwnerEditsShowsEdited`, `testAdminCanDeleteAnyComment`, `testWorkerCannotEditOrDeleteOthersComment`, `testBodyIsEscapedAndUnknownMentionsIgnored`, `testMentionCreatesNotificationButNotForSelf`, `testEditNotifiesOnlyNewlyMentioned`, `testCommentFormCarriesActiveUsersForMentions`. FAIL → uygula → PASS → commit `feat(task): comment on tasks and mention people`.

### Task 4: Bildirim zili ve listesi

**Files:** Create/complete `src/Service/NotificationService.php`, `src/Controller/NotificationController.php`, `src/Twig/NotificationExtension.php` (`unread_notifications()`), `templates/notification/index.html.twig`, `templates/notification/_bell.html.twig`, `assets/controllers/refresh_frame_controller.js`; modify `templates/base.html.twig` (yan menüde "Bildirimler" + rozet, mobil üst çubukta zil), `_partials/icon.html.twig` (`bell`). Test `tests/Functional/Collaboration/NotificationTest.php`.

**Interfaces — Produces:**
- Rotalar (ROLE_USER): `app_notification_index` GET `/bildirimler`; `app_notification_open` GET `/bildirimler/{id}` (sahibi değilse 404; okundu yap; yorumun sayfasına `#yorum-{commentId}` yönlendir); `app_notification_read_all` POST `/bildirimler/tumunu-oku` (CSRF); `app_notification_bell` GET `/bildirimler/zil` (yalnız `<turbo-frame id="zil">` parçası).
- Zil parçası: `<turbo-frame id="zil" data-controller="refresh-frame" data-refresh-frame-src-value="/bildirimler/zil" data-refresh-frame-interval-value="60000">` — Stimulus her 60 sn `frame.reload()`; sekme gizliyken atlar.
- Liste satırı: "{aktör} seni {görev anahtarı} {başlık}{ · alt görev} içinde andı", yorumun ilk 120 karakteri (düz metin), göreli zaman; okunmamış vurgulu.

- [ ] Testler: `testBellShowsUnreadCount` (yan menü rozeti "2"), `testOpenMarksReadAndRedirectsToComment`, `testReadAllClearsCount`, `testCannotOpenSomeoneElsesNotification`, `testDeletingCommentRemovesItsNotifications`, `testBellFragmentEndpoint` (yalnız frame). FAIL → uygula → PASS → commit `feat(task): notify mentioned people in the app`.

### Task 5: Uçtan uca + doğrulama

**Files:** Create `tests/e2e/collaboration.spec.ts`, `tests/e2e/files/cizim.pdf` (küçük gerçek PDF).

- [ ] E2E: yönetici görev açar, `cizim.pdf` yükler (listede görünür, bağlantı `/ekler/` ile açılır), yorumda `@e2e.usta` yazar (açılır listeden seçerek) → çalışan girişte zilde 1 görür, Bildirimler'e girer, tıklar, yoruma iner (`#yorum-`), zil 0 → çalışan yanıt yazar, kendi yorumunu düzenler ("düzenlendi"), siler.
- [ ] `npx playwright test` (tamamı) ve `php -d xdebug.mode=off bin/phpunit` PASS; masaüstü + mobil ekran görüntüleri (görev sayfası dosyalar+yorumlar, `@` listesi açık, bildirim listesi) kullanıcıya gönderilir.
- [ ] Commit `test(task): add an end-to-end flow for comments and files`.
