# Faz 7b — Gösterge paneli ve etkinlik geçmişi

Kullanıcı 2026-12-07'de "soru sormadan bitir, sonra değiştiririz" dedi; aşağıdaki kararlar bu yüzden benim. Hepsi tek yerden değişir.

## Etkinlik geçmişi (ActivityLog)

- Tek tablo `activity_log`: tarih, yapan kişi (silinirse NULL), tür (`project.created` …), proje (CASCADE),
  görev ve alt görev (SET NULL: kayıt silinse de geçmiş kalır), `summary` (hazır Türkçe cümle), `detail` (not / yorum özeti).
- Kayıtlar **tek bir Doctrine onFlush dinleyicisinde** (`App\Doctrine\ActivityRecorder`) üretilir. Controller'lara dokunulmaz;
  ileride eklenen her yazma yolu da kendiliğinden kaydedilir.
- Yakalananlar: proje/görev/alt görev ekleme ve düzenleme (değişen alanların Türkçe adlarıyla), proje durumu,
  alt görev sorumlusu, alt görev statüsü (StatusChange kaydından, notuyla), yorum yazma, dosya ekleme/silme,
  malzeme ekleme/kaldırma. Görev statüsü hesaplandığı için kaydedilmez; yorum düzenleme/silme kaydedilmez (gürültü).
- Cümleler ek almayan kalıpta yazılır ("Sorumlu: Kesim → Ali Usta"): Türkçe ünlü uyumuyla uğraşmamak için.
- Yapan kişi: varlığın kendi alanı (yorum yazarı, dosyayı yükleyen, statüyü değiştiren…), yoksa oturumdaki kullanıcı, o da yoksa "Sistem".
- Gösterim: proje sayfası (son 20), görev sayfası (görev + alt görevleri, son 20), panoda yöneticiye son 10,
  yöneticiye `/etkinlik` sayfası (50'şer sayfa, proje ve kişi süzgeci).

## Gösterge paneli

- Herkes: açık işlerim (vardı).
- Yönetici: onay bekleyenler, gecikenler (vardı) + **aktif projelerin ilerlemesi**, **departman yükü**
  (departman başına açık alt görev: yapılacak / devam / beklemede / kontrolde + geciken), **kritik stoklar**, **son etkinlikler**.
- Depo sorumlusu: **kritik stoklar** ve **açık sayımlar**.
