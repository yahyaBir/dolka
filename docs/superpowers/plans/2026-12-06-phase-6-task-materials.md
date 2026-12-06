# Faz 6 — Görev–Malzeme Bağlantısı Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Göreve malzeme bağlanır; alt görev onaylanınca gerçek kullanılan miktar stoktan düşer, yeniden açılınca iade edilir.

**Architecture:** Yeni `TaskMaterial` entity'si; `StockMovement`'a isteğe bağlı `subTask` bağlantısı. Stok değişimi yine yalnızca
`StockService` üzerinden (`consumeMaterials`, `returnMaterials`). `SubTaskTransitioner::apply` approve/reopen'da bu metotları
statü geçişiyle **aynı DB transaction'ında** çağırır. Malzemeli onay ayrı bir ekrandan (`/alt-gorevler/{id}/onayla`) yapılır.

**Tech Stack:** Symfony 7.4, Doctrine ORM 3 / DBAL 4 (PostgreSQL 15, `use_savepoints: true`), Twig + Stimulus, Tailwind v4, PHPUnit 12, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-06-phase-6-task-materials-design.md`

## Global Constraints

- Arayüz metinleri Türkçe; commit mesajları İngilizce Conventional Commits (`feat(task)`, `feat(stock)`, `test(task)`…), dal `feature/phase-6-task-materials`.
- Miktarlar `string` + `bcmath`, `App\Util\Quantity::SCALE` (3); kullanıcı girdisi `Quantity::fromInput` (Türkçe "12,5" kabul).
- Stok miktarını StockService dışında değiştirme yok; her değişim bir `StockMovement`.
- Yetersiz stokta onay **engellenir**; yeterlilik kontrolü tek yerde (`StockService::consumeMaterials`) — kural ileride değişebilir.
- Fiyatlar yalnızca ROLE_DEPO/ROLE_ADMIN'e görünür (mevcut kural). Malzeme yönetimi ROLE_DEPO (admin hiyerarşiyle dahil).
- Her şema değişikliği bir migration ile; `MigrationsTest` yeşil kalmalı.
- Her görev sonunda: `php -d xdebug.mode=off bin/phpunit` yeşil.

## Review Focus

1. Onay ekranı açıkken malzeme listesi değişir (eklenir/kaldırılır) → gönderim reddedilir ("Malzeme listesi değişti, sayfayı yenileyin"), hiçbir şey düşmez. — Task 4 testi `testListChangedSinceThePageWasOpenedIsRejected`.
2. Aynı onay iki kez gönderilir (çift tıklama / iki sekme) → stok bir kez düşer, ikinci istek hata mesajı alır. — Task 4 testi `testDoubleApprovalDeductsOnce`.
3. Kullanılan miktar Türkçe ondalıklı ("12,5") ya da "adet" biriminde küsuratlı → ilki kabul, ikincisi alan hatası. — Task 4 testi `testUsedQuantityParsingRules`.
4. Malzemeli alt görev genel geçiş adresinden (eski sekme/pano) onaylanmaya çalışılır → reddedilir, onay ekranına yönlendirme mesajı. — Task 4 testi `testGenericApproveRouteRefusesSubTasksWithMaterials`.
5. Çalışan (ROLE_USER) malzeme ekleme/düzenleme/onay adreslerine gider → 403; görev sayfasında fiyat görmez. — Task 3 testi `testWorkerCannotManageMaterials`.

---

### Task 1: Veri modeli + migration

**Files:**
- Create: `src/Entity/TaskMaterial.php`, `src/Repository/TaskMaterialRepository.php`, `migrations/Version2026120615xxxx.php` (doctrine:migrations:diff ile)
- Modify: `src/Entity/StockMovement.php` (yeni son ctor parametresi), `src/Entity/Task.php` (materials koleksiyonu)
- Test: `tests/Unit/Entity/TaskMaterialTest.php`

**Interfaces:**
- Produces:
  - `TaskMaterial::__construct(Task $task, StockItem $item, SubTask $subTask, string $plannedQuantity, User $createdBy, \DateTimeImmutable $createdAt)`
  - getters `getTask() getItem() getSubTask() getPlannedQuantity(): string getNote(): ?string getUsedQuantity(): ?string getConsumedAt() getConsumedBy()`; `setPlannedQuantity(string)`, `setSubTask(SubTask)`, `setNote(?string)`
  - `isConsumed(): bool` (usedQuantity !== null), `isEditable(): bool` (tüketilmemiş ve alt görev Done/Cancelled değil)
  - `markConsumed(string $used, User $by, \DateTimeImmutable $at): void`, `markReturned(): void` (used/at/by = null)
  - Tablo `task_material`, benzersiz `uniq_task_material_subtask_item (sub_task_id, item_id)`; FK task ON DELETE CASCADE, sub_task ON DELETE CASCADE, item RESTRICT.
  - `Task::getMaterials(): Collection<TaskMaterial>` (OneToMany, mappedBy task, orderBy id)
  - `TaskMaterialRepository::findBySubTask(SubTask): list<TaskMaterial>` (id sırası), `findPendingBySubTask(SubTask)` (usedQuantity IS NULL)
  - `StockMovement::__construct(..., \DateTimeImmutable $createdAt, ?SubTask $subTask = null)`, `getSubTask(): ?SubTask`; FK ON DELETE SET NULL, index `idx_stock_movement_subtask`.

- [ ] **Step 1:** Unit test `TaskMaterialTest`: `testNewMaterialIsPendingAndEditable`, `testConsumedMaterialIsNotEditable`, `testMarkReturnedMakesItPendingAgain`, `testMaterialOfDoneOrCancelledSubTaskIsNotEditable` (alt görev marking `done`/`cancelled` ile).
- [ ] **Step 2:** Çalıştır, FAIL (sınıf yok).
- [ ] **Step 3:** Entity'leri yaz; `php bin/console doctrine:migrations:diff`, üretileni gözden geçir (açıklama ekle, down'da `DROP TABLE IF EXISTS task_material CASCADE` + sütun düşürme), `doctrine:migrations:migrate`, `doctrine:schema:validate` OK.
- [ ] **Step 4:** `bin/phpunit tests/Unit/Entity/TaskMaterialTest.php tests/Functional/MigrationsTest.php` PASS.
- [ ] **Step 5:** Commit `feat(task): add task materials and link stock movements to subtasks`.

### Task 2: StockService — tüketim ve iade

**Files:**
- Modify: `src/Service/StockService.php`
- Create: `src/Exception/InsufficientStockException.php`
- Test: `tests/Functional/Stock/MaterialConsumptionTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `StockService::consumeMaterials(SubTask $subTask, array $used, User $user): void` — `$used`: `array<int materialId, string quantity>` (saklama biçimi, ≥ 0). Kendi transaction'ı (iç içe çağrıda savepoint). Sıra: ilgili kartları **id artan** sırayla PESSIMISTIC_WRITE kilitle + refresh → **tüm** yetersizlikleri topla; varsa hiçbir şeyi değiştirmeden `InsufficientStockException` at → yoksa her >0 miktar için `MovementType::Consumption` hareketi (change = −used, subTask bağlantılı, not = `"{task.key} · {subTask.title}"`, 255'e kırpılmış), her malzemeye `markConsumed`.
  - `StockService::returnMaterials(SubTask $subTask, User $user): void` — tüketilmiş her malzeme için used > 0 ise `MovementType::Return` (+used, subTask bağlantılı, aynı not), sonra `markReturned`.
  - `InsufficientStockException extends \InvalidArgumentException`, `getShortages(): list<array{material: TaskMaterial, available: string, needed: string}>`; mesaj: `Stok yetersiz: {kod} {ad} — gereken {x} {birim}, mevcut {y} {birim}` satırları.

- [ ] **Step 1:** Testler: `testConsumptionDeductsEachMaterialAndLinksMovementToSubTask` (2 malzeme, stok 10/5 → kullanılan 4/5 → 6/0; hareket türü Consumption, `getSubTask()` dolu), `testZeroUsedWritesNoMovementButMarksConsumed`, `testAnyShortageChangesNothing` (biri yetmiyor → iki kart da değişmedi, hareket sayısı aynı, hiçbir malzeme consumed değil, exception iki eksikliği değil yalnızca yetmeyeni listeler), `testReturnRestoresStockAndMakesMaterialsPending`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Uygula (mevcut `transactional`/`record` yeniden kullanılır; `record`'a `?SubTask` parametresi eklenir).
- [ ] **Step 4:** PASS + tüm `tests/Functional/Stock` PASS.
- [ ] **Step 5:** Commit `feat(stock): consume and return task materials`.

### Task 3: Malzeme yönetimi ekranları

**Files:**
- Create: `src/Controller/TaskMaterialController.php`, `src/Form/TaskMaterialType.php`, `templates/task/_materials.html.twig`, `templates/task_material/{new,edit}.html.twig`
- Modify: `templates/task/show.html.twig` (Malzemeler bölümü, alt görevlerin altında), `templates/subtask/show.html.twig` (salt okunur liste)
- Test: `tests/Functional/Planning/TaskMaterialManagementTest.php`

**Interfaces:**
- Consumes: Task 1.
- Produces rotalar (tümü `#[IsGranted(ROLE_DEPO)]`, proje açık değilse flash hata + görev sayfasına dönüş):
  - `app_task_material_new` GET/POST `/gorevler/{id}/malzemeler/yeni`
  - `app_task_material_edit` GET/POST `/malzemeler/{id}/duzenle`
  - `app_task_material_delete` POST `/malzemeler/{id}/kaldir` (CSRF `task_material_delete_{id}`)
- Form alanları: `item` (yalnız aktif kartlar, kategoriye göre gruplu, etiket `KOD · ad (birim)`), `subTask` (yalnız bu görevin Done/Cancelled olmayan alt görevleri), `plannedQuantity` (metin, `Quantity::fromInput`, > 0, birim küsurat kuralı, `StockService::MAX_QUANTITY`), `note` (ops., 255).
- Aynı alt görev + kart varsa form hatası: "Bu kart bu alt görevde zaten var; miktarını düzenleyin."
- `isEditable()` false olan malzemede düzenle/kaldır → flash hata "Tamamlanmış ya da iptal edilmiş alt görevin malzemesi değiştirilemez."
- `_materials.html.twig`: alt göreve göre gruplu satırlar: kart kodu (stok kartına bağlantı), ad, planlanan, kullanılan (varsa), mevcut stok, rozet: `Düşüldü` (consumed) / `Stok yetersiz` (pending ve planlanan > mevcut) / `Bekliyor`. Liste boşsa "Henüz malzeme eklenmedi." Mobilde kart görünümü (mevcut tablo/kart desenini izle).

- [ ] **Step 1:** Testler: `testDepoAddsMaterial`, `testDuplicateItemOnSameSubTaskIsRejected`, `testInactiveItemIsNotOffered`, `testSubTaskFromAnotherTaskIsRejected`, `testFractionalQuantityRejectedForPieceUnit`, `testConsumedMaterialCannotBeEditedOrRemoved`, `testWorkerCannotManageMaterials` (3 rota 403; görev sayfasında malzeme görünür, fiyat metni yok), `testShortageBadgeShown`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Uygula.
- [ ] **Step 4:** PASS; `npm run tailwind`/`php bin/console tailwind:build` sonrası görev sayfasını masaüstü + mobil ekran görüntüsüyle kontrol et.
- [ ] **Step 5:** Commit `feat(task): manage task materials`.

### Task 4: Onay ekranı ve onayda düşüm

**Files:**
- Modify: `src/Service/SubTaskTransitioner.php`, `src/Controller/SubTaskTransitionController.php` (değişmez; servis reddeder), `src/Twig/WorkflowExtension.php` / `SubTaskTransitioner::dropTargets`, `templates/subtask/_actions.html.twig`, `templates/board/_card.html.twig`, `assets/controllers/board_controller.js`
- Create: `src/Controller/SubTaskApprovalController.php`, `templates/subtask/approve.html.twig`
- Test: `tests/Functional/Work/SubTaskApprovalTest.php`

**Interfaces:**
- Consumes: Task 2 (`consumeMaterials`, `InsufficientStockException`).
- Produces:
  - `SubTaskTransitioner::apply(SubTask $subTask, string $transition, User $user, ?string $note = null, ?array $usedQuantities = null): void`. approve + bekleyen malzeme var + `$usedQuantities === null` → `TransitionNotAllowedException('Bu alt görevin malzemeleri var; onay ekranından kullanılan miktarları girerek onaylayın.')`. `$usedQuantities` anahtarları bekleyen malzeme id'leriyle birebir aynı değilse → `TransitionNotAllowedException('Malzeme listesi değişti. Sayfayı yenileyip tekrar deneyin.')`. Mevcut kontrollerden sonra: transaction başlat → `consumeMaterials` → workflow apply + kayıtlar → flush → commit; hata → rollback ve yeniden at (`InsufficientStockException` olduğu gibi geçer).
  - `SubTaskTransitioner::requiresApprovalScreen(SubTask): bool` (approve mümkün ve bekleyen malzeme var).
  - `dropTargets()` girdisine `screen: bool` eklenir; `_card.html.twig` `screen` ise url = `app_subtask_approve`; `board_controller.js` `target.screen` ise kartı geri alıp `Turbo.visit(target.url)`.
  - `_actions.html.twig`: approve için `requiresApprovalScreen` ise form yerine `app_subtask_approve` bağlantısı (aynı buton görünümü).
  - Rota `app_subtask_approve` GET/POST `/alt-gorevler/{id}/onayla` (ROLE_ADMIN). GET: malzemeler tablosu (kart, planlanan, mevcut stok, `used[{materialId}]` alanı varsayılan planlanan). POST: CSRF `subtask_approve_{id}`; her alan `Quantity::fromInput`, ≥ 0, birim küsurat kuralı (alan hatası, 422 ile yeniden göster); geçerse `apply(..., 'approve', ..., usedQuantities)`; başarı → görev sayfası + flash `"{başlık}": tamamlandı, malzemeler stoktan düşüldü.`; `InsufficientStockException` → ekran 422 ve eksikler listesi; `TransitionNotAllowedException` → flash + alt görev sayfası.

- [ ] **Step 1:** Testler: `testApproveWithoutMaterialsUnchanged`, `testApproveScreenDeductsUsedQuantities` (planlanan 10, yazılan "12,5" kg → stok −12,5, malzeme used 12.500, alt görev Done, görev statüsü yenilendi), `testShortageBlocksApprovalAndChangesNothing` (alt görev Review'da kalır, stok ve hareket sayısı aynı, sayfada "Stok yetersiz"), `testUsedQuantityParsingRules`, `testListChangedSinceThePageWasOpenedIsRejected`, `testDoubleApprovalDeductsOnce`, `testGenericApproveRouteRefusesSubTasksWithMaterials`, `testWorkerCannotOpenApproveScreen`, `testBoardCardPointsDoneColumnToApproveScreen` (kartın `data-targets` JSON'unda done → `/alt-gorevler/{id}/onayla`, `screen: true`).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Uygula.
- [ ] **Step 4:** PASS; mevcut `SubTaskTransitionerTest` ve `tests/Functional/Work` PASS.
- [ ] **Step 5:** Commit `feat(task): approve subtasks with the materials they used`.

### Task 5: Yeniden açmada iade + hareket geçmişi bağlantısı

**Files:**
- Modify: `src/Service/SubTaskTransitioner.php` (reopen), `templates/stock/item/show.html.twig` (hareket satırı)
- Test: `tests/Functional/Work/SubTaskApprovalTest.php` (ek testler)

**Interfaces:**
- Consumes: Task 2 `returnMaterials`, Task 4 transaction yapısı.
- Produces: reopen → aynı transaction'da `returnMaterials` sonra geçiş. Hareket geçmişinde `subTask` varsa not yanında `alt görev` sayfasına bağlantı (`app_subtask_show`).

- [ ] **Step 1:** Testler: `testReopenReturnsConsumedStock` (Return hareketi, stok geri, malzeme bekliyor + düzenlenebilir), `testReopenAfterZeroUsageWritesNoMovement`, `testMovementHistoryLinksToSubTask`.
- [ ] **Step 2:** FAIL.  - [ ] **Step 3:** Uygula.  - [ ] **Step 4:** PASS.
- [ ] **Step 5:** Commit `feat(task): return materials to stock when a subtask is reopened`.

### Task 6: Uçtan uca akış ve doğrulama

**Files:**
- Create: `tests/e2e/task-materials.spec.ts`
- Modify: `README.md` (gerekirse kısa not), plan/spec değişmez.

- [ ] **Step 1:** E2E: depocu görev sayfasında malzeme ekler (stok 20 kg) → çalışan İşlerim'den başla + kontrole gönder → yönetici onay ekranında 12,5 yazar → kart stoğu 7,5 kg, geçmişte "İşte kullanım" → yeniden aç (sebep) → stok 20 kg, "İade" satırı. İkinci senaryo: stok yetersiz → onay ekranında "Stok yetersiz", alt görev Kontrolde kalır. Mobil projede görev sayfasının malzeme bölümü taşmıyor.
- [ ] **Step 2:** `npx playwright test` tümü PASS; `php -d xdebug.mode=off bin/phpunit` tümü PASS; `doctrine:schema:validate` OK.
- [ ] **Step 3:** Masaüstü + mobil ekran görüntüleri (görev sayfası, onay ekranı, yetersiz stok) kullanıcıya gönderilir.
- [ ] **Step 4:** Commit `test(task): add an end-to-end flow for task materials`.
