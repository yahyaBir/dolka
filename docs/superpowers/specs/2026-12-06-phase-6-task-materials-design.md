# Faz 6 — Görev–Malzeme bağlantısı (tasarım)

## Amaç ve neden

Depodaki stok, iş yapıldıkça elle "Çıkış" yazmaya gerek kalmadan doğru kalsın. Bir göreve hangi stok kartından ne kadar
harcanacağı önceden yazılır; her malzeme onu harcayacak alt göreve bağlanır. Alt görev tamamlanınca malzeme stoktan
düşer, yeniden açılınca geri döner. Kart geçmişinde düşümün hangi proje/görev/alt görev için yapıldığı görünür.

## Hedefler

- Göreve malzeme ekleme/düzenleme/kaldırma (stok kartı, planlanan miktar, tüketen alt görev).
- Alt görev **onaylanınca** (Kontrolde → Tamamlandı, yalnızca yönetici) malzemeler "İşte kullanım" hareketiyle düşer.
- Onay ekranında yönetici **gerçek kullanılan miktarı** yazar; önerilen değer planlanan miktardır (fire/eksik kullanım).
- Stok yetmiyorsa **onay engellenir**; hangi malzemede ne kadar eksik olduğu gösterilir. Kısmi düşüm olmaz.
- Alt görev **yeniden açılınca** düşülen miktar "İade" hareketiyle stoğa geri döner, malzeme tekrar düzenlenebilir olur.
- Görev sayfasında malzeme listesi, mevcut stok ve önceden "stok yetersiz" uyarısı.

## Kapsam dışı

- Rezervasyon (planlanan miktarı stoktan ayırma) yok — plan kararı. Uyarı yalnızca anlık stoğa göre.
- Makine tipine göre malzeme şablonu (BOM), barkod — Faz 8.
- Yetersiz stokta eksiye düşmeye izin verme — şimdilik yok; kural ileride değişebilir (kullanıcı kararı), bu yüzden
  kontrol tek bir yerde durmalı.

## Kaçınılacaklar

- Stok, StockService dışında bir yerden değişmemeli; her değişim bir hareket yazmalı.
- Statü değişip stok değişmemesi (ya da tersi) asla olmamalı: onay + düşüm, yeniden açma + iade tek transaction.
- Aynı düşümün iki kez yazılması (çift tıklama, iki sekme) — mevcut iyimser kilit + satır kilidi korunmalı.

## Yaklaşımlar

1. **Onay akışına gömülü düşüm (seçilen).** `SubTaskTransitioner::apply` approve/reopen'da malzemeleri işler;
   malzemesi olan alt görevin onayı ayrı bir onay ekranından (gerçek miktarlarla) yapılır. Statü ve stok aynı
   transaction'da. Neden: tutarlılık garantisi tek yerde, mevcut "statü değişiminin tek yolu" kuralına uyuyor.
2. **Workflow olay dinleyicisi** (`workflow.subtask.completed`). Planda düşünülmüştü; ama gerçek miktarlar olaya
   taşınamıyor ve stok yetersizliğinde geçişi temiz geri almak zorlaşıyor. Elendi.
3. **Düşümü ayrı bir "Malzemeleri düş" butonuna bırakmak.** Basit ama unutulur; amaçla (stok kendiliğinden doğru) çelişir. Elendi.

Gerçek miktar konusu: kullanıcı "sen karar ver" dedi; seçilen B — onay ekranında gerçek miktar yazılır
(A: planlanan düşer, fark sayımda çıkar — elendi, stok arada yanlış kalıyor).

## Tasarım

### Veri

- **TaskMaterial** (yeni): görev, stok kartı, planlanan miktar (DECIMAL 14,3), tüketen alt görev (zorunlu, aynı göreve ait),
  not (ops.), kullanılan miktar (null = henüz düşülmedi), düşüm zamanı, düşen kullanıcı, oluşturan, oluşturma zamanı.
  Aynı alt görevde aynı kart bir kez (benzersiz: alt görev + kart) — ikinci ekleme "miktarı artırın" uyarısı verir.
- **StockMovement**: yeni isteğe bağlı `subTask` bağlantısı (ON DELETE SET NULL). Hareket geçmişinde "PRJ-…/#12 · alt görev" bağlantısı.
- Yeni migration (Faz 5'e kadarki ilk migration'ın üstüne).

### Kurallar

- Malzeme ekleme/düzenleme/kaldırma: ROLE_DEPO (yönetici de dahil). Çalışan listeyi görür, fiyat görmez (mevcut kural).
- Yalnızca aktif stok kartları eklenebilir; sonradan pasifleşen kart yine düşülebilir.
- Alt görevi Tamamlandı ya da İptal olan malzeme düzenlenemez/kaldırılamaz. (Tamamlandı → önce yeniden aç.)
- Miktar kurallarını StockService'teki gibi uygular (birim küsurat kuralı, üst sınır, > 0).
- Proje açık değilse (mevcut kural) hiçbir işlem yapılamaz.

### Onay (düşüm)

- Malzemesi **olmayan** alt görevde Onayla bugünkü gibi çalışır.
- Malzemesi **olan** alt görevde Onayla, `/alt-gorevler/{id}/onayla` ekranına gider: her malzeme için kart, planlanan,
  mevcut stok ve "kullanılan" alanı (önerilen = planlanan; 0 yazılabilir = hiç kullanılmadı). Panoda "Tamamlandı"
  sütununa bırakmak da bu ekrana yönlendirir. Genel geçiş adresine malzemeli approve gelirse reddedilir (ekrana yönlendirme mesajı).
- Gönderilince tek transaction: kartlar id sırasıyla kilitlenir (kilitlenme sırası sabit → deadlock yok), hepsinin
  yeterliliği kontrol edilir; biri bile yetmezse hiçbir şey değişmez ve ekran eksikleri gösterir. Yeterse her malzeme için
  "İşte kullanım" hareketi (alt görev bağlantılı, not: proje kodu/görev no/alt görev adı), malzemede kullanılan miktar,
  sonra statü geçişi. 0 yazılan malzeme için hareket yazılmaz, kullanılan = 0 kaydedilir.

### Yeniden açma (iade)

- Kullanılan miktarı > 0 olan her malzeme için "İade" hareketi (alt görev bağlantılı), malzemede kullanılan = null.
  Statü geçişiyle aynı transaction. İade stok yetersizliğine takılmaz (miktar artar).

### Ekranlar

- Görev sayfası: "Malzemeler" bölümü — alt göreve göre gruplu liste: kart kodu/adı, planlanan, (düşüldüyse) kullanılan,
  mevcut stok, durum rozeti (Bekliyor / Düşüldü / Stok yetersiz). Depo/yönetici için ekle/düzenle/kaldır. Mobil uyumlu.
- Alt görev sayfası: kendi malzemeleri (salt okunur kısa liste) + Onayla butonu yukarıdaki ekrana gider.
- Stok kartı hareket geçmişi: İşte kullanım/İade satırlarında alt göreve bağlantı.

### Testler

- Birim: miktar/yeterlilik kuralları.
- Fonksiyonel: yetkiler, ekle/düzenle/kaldır kuralları, onayda düşüm, gerçek miktar, yetersiz stokta hiçbir şeyin
  değişmemesi, yeniden açmada iade, çift onay, malzemesiz onayın değişmemesi, panodan yönlendirme.
- E2E: depocu malzeme ekler → çalışan işi kontrole gönderir → yönetici gerçek miktarla onaylar → stok düşer → yeniden aç → iade.

## Uygulayıcıya bırakılanlar

Ekran yerleşimi ayrıntıları (mevcut tasarım diline uygun), form/servis sınıf adları, panodaki yönlendirmenin teknik yolu.
