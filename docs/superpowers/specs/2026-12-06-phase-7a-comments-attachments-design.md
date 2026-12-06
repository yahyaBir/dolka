# Faz 7a — Yorumlar, dosya ekleri ve uygulama içi bildirimler (tasarım)

> Kullanıcı notu: uygulamayı henüz kendisi denemedi; en sonda kontrol edip değişiklik isteyecek.
> Bu yüzden kurallar tek yerde (servis/ayar) tutulur ki sonradan kolay değişsin.

## Amaç ve neden

Jira'daki gibi iş üzerinde konuşmak ve belgeyi işin yanında tutmak: teknik çizim (PDF), malzeme listesi (Excel),
teklif/şartname (Word) ilgili görev ya da alt görevde dursun; ekip yorumla haberleşsin, `@kişi` ile birini çağırsın
ve o kişi uygulamayı açınca bunu görsün.

## Hedefler

- Görev ve alt göreve dosya yükleme, indirme/görüntüleme, silme.
- Görev ve alt göreve yorum yazma, düzenleme, silme.
- Yorumda `@kullaniciadi` ile anma → anılan kişiye uygulama içi bildirim.
- Bildirim zili: okunmamış sayısı (yan menü + mobil üst çubuk), bildirim listesi, tıklayınca ilgili yoruma gitme ve okundu sayılma, "tümünü okundu yap".

## Kapsam dışı (şimdilik)

- E-posta / telefon bildirimi (kullanıcıların e-postası yok; kullanıcı "şimdilik uygulama içi" dedi).
- Anlık (Mercure) güncelleme — zil sayısı dakikada bir tazelenir.
- Atanan kişiye "işine yorum yazıldı" bildirimi, aktivite geçmişi, gösterge paneli (Faz 7'nin diğer kısmı).
- Yorumda dosya ekleme, biçimlendirme (markdown), tepki/emoji.
- Dosya sürümleme, dosya adı düzenleme.

## Kaçınılacaklar

- Yüklenen dosyaya giriş yapmadan ya da URL tahmin ederek erişilebilmesi.
- Zararlı içerik çalıştırma: dosyalar `public/` dışında saklanır, yalnız izinli türler kabul edilir, HTML/SVG/EXE asla.
- Bildirim gürültüsü: kendini anma, aynı yorumu düzenlerken aynı kişiyi tekrar anma bildirim üretmez.

## Yaklaşımlar

1. **Sunucu tarafı sayfalar + Turbo (seçilen).** Yorum formu sayfanın altında; düzenleme yerinde (Turbo Frame);
   `@` için küçük Stimulus açılır listesi; zil sayısı dakikada bir Turbo Frame ile tazelenir; dosyalar normal yükleme formu.
   Ek sunucu yok, mevcut desenle aynı.
2. **Mercure ile anlık.** Ayrı bir sunucu kurulup canlıda çalıştırılması gerekir; 15 kişi için bir dakikalık gecikmeye değmez. Elendi (ileride 1'in üstüne eklenebilir).
3. **Live Component.** Dosya yükleme ve `@` listesi zahmetli, mevcut formlar böyle yazılmadı. Elendi.

Kullanıcı 1'i seçti.

## Kullanıcının kararları

- Dosya türleri: PDF, Excel, Word "gibi".
- Yorum düzenleme ve silme olsun; kişi anma bildirimi olsun.
- Bildirim şimdilik yalnızca uygulama içi.

## Tasarım

### Nereye bağlı

Yorum ve ek ya **göreve** ya **alt göreve** aittir (Jira'da alt görev ayrı bir iş gibi). Veride her ikisi de `task` (zorunlu)
ve `subTask` (boş olabilir) tutar: alt göreve ait kayıtta ikisi de dolu, göreve ait kayıtta `subTask` boş.
Görev sayfası yalnızca görevin kendi kayıtlarını, alt görev sayfası yalnızca kendi kayıtlarını gösterir.

### Veri

- **Comment**: task, subTask?, author (User, silinirse SET NULL → "Silinmiş kullanıcı"), body (metin, 1–5000 karakter),
  createdAt, editedAt?. Silme gerçek silmedir.
- **Attachment**: task, subTask?, uploadedBy (SET NULL), originalName (255), storedPath (benzersiz, `yyyy/mm/<uuid>.<uzantı>`),
  mimeType, size (bayt), createdAt.
- **Notification**: recipient (User, CASCADE), actor (User, SET NULL), type (`mention`; ileride başka türler), comment (CASCADE),
  createdAt, readAt?. İndeks (recipient, readAt).
- Yeni migration.

### Dosya kuralları

- Giriş yapmış herkes yükleyebilir (çalışan sahadan fotoğraf ekleyebilsin); yükleyen kişi ya da yönetici silebilir (benim kararım).
  Silmede dosya diskten de kaldırılır.
- İzinli uzantılar: `pdf, doc, docx, xls, xlsx, csv, jpg, jpeg, png` (fotoğraf: sahada çekilen resim — benim kararım).
  Uzantı **ve** sunucunun saptadığı MIME türü birlikte kontrol edilir. Liste tek bir sabitte durur.
- En büyük boyut: **20 MB** (benim kararım). Tek seferde birden çok dosya seçilebilir (en çok 10).
- Saklama: `var/uploads/attachments/` (yapılandırılabilir parametre `app.upload_dir`), `public/` dışında.
- İndirme: `/ekler/{id}` — giriş yapmış herkes. PDF ve resim tarayıcıda açılır (inline), diğerleri indirilir; dosya adı orijinal ad.
  `X-Content-Type-Options: nosniff`.
- PHP yükleme sınırı: geliştirme sunucusu ve E2E komutlarına `-d upload_max_filesize=20M -d post_max_size=210M`; README'de belirtilir.
  Sınırı aşan istek "dosya çok büyük" mesajı verir (sessizce boş form değil).

### Yorum kuralları

- Herkes (giriş yapmış) yorum yazar; proje kapalı olsa da yazılabilir (konuşma sürer — benim kararım).
- Kendi yorumunu düzenler/siler; yönetici herkesinkini. Düzenlenen yorumda "düzenlendi" ibaresi.
- Gövde düz metin: HTML kaçırılır, satır sonları korunur, `@kullaniciadi` geçerli bir kullanıcıysa adıyla vurgulanır
  (bağlantısız rozet), bağlantılar (http/https) tıklanabilir.

### Anma ve bildirim

- Ayrıştırma: `@` + kullanıcı adı karakterleri (`[a-z0-9._-]`, büyük/küçük harf duyarsız), aktif kullanıcılarla eşleşir.
- Yorum kaydında anılan her kişi (yazar hariç) için bir `mention` bildirimi. Düzenlemede yalnızca **yeni** anılanlara bildirim
  gider; çıkarılan anmanın bildirimi kalır.
- `@` listesi: yorum kutusunda `@` yazınca aktif kullanıcıların listesi (ad soyad + kullanıcı adı) süzülerek açılır;
  ok tuşları/dokunma ile seçilir, `@kullaniciadi ` eklenir. Liste sayfaya gömülü (15 kişi; ayrı arama adresi gerekmez).
- Zil: yan menüde "Bildirimler" bağlantısı + okunmamış sayısı rozeti; mobil üst çubukta zil simgesi + rozet. Sayı dakikada bir tazelenir.
- `/bildirimler`: en yeni önce, okunmamışlar vurgulu; "X seni #12 Şasi imalatı'nda andı" + yorumun ilk ~120 karakteri + zaman.
  Tıklayınca okundu olur ve yorumun bulunduğu sayfaya, yorumun hizasına (`#yorum-{id}`) gider. "Tümünü okundu yap".

### Ekranlar

- Görev ve alt görev sayfası: "Dosyalar" bölümü (liste: tür simgesi, ad, boyut, yükleyen, tarih; yükle formu; sil) ve
  "Yorumlar" bölümü (eskiden yeniye; en altta yeni yorum kutusu). Mobil uyumlu.

### Testler

- Birim: anma ayrıştırma, dosya türü/boyut kuralları.
- Fonksiyonel: yükle/indir/sil yetkileri, izinsiz tür ve büyük dosya reddi, girişsiz indirme engeli, yorum yaz/düzenle/sil
  yetkileri, anma bildirimi (kendini anma yok, düzenlemede yalnız yeniler), bildirim listesi/okundu/tümünü okundu, zil sayısı.
- E2E: yönetici PDF yükler ve yorumda çalışanı anar → çalışan zilde 1 görür, tıklar, yoruma gider, sayı 0 olur → çalışan yanıtlar.

## Uygulayıcıya bırakılanlar

Sınıf/şablon adları, simgeler, yerleşim ayrıntıları (mevcut tasarım diline uygun), zil tazeleme tekniği (Turbo Frame + kısa Stimulus).
