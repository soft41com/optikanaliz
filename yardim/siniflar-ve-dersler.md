---
dosya: yardim/siniflar-ve-dersler.md
menu: Sınıflar ve Dersler
rota: /classes
roller: school_admin
anahtar_kelimeler: sınıf, şube, ders, ders ekle, excel ders içe aktar, öğretmen, öğretmen ekle, öğretmen atama, sınıf atama, çoklu seçim, aktif pasif
---

# Sınıflar, Dersler ve Öğretmenler (`/classes`)

## 1. Özet ve Ne İşe Yarar?
**Sınıflar ve Dersler** sayfası, okulunuzun akademik yapısını yöneten 3 ana sekmeden oluşur:
1. **Sınıflar** (şubeler ve sınıfa çoklu öğretmen ataması)
2. **Dersler** (ders tanımları ve Excel ile toplu ders içe aktarma)
3. **Öğretmenler** (öğretmen hesapları ve öğretmene çoklu sınıf ataması)

> **Not:** Eğitim yılları ve yıl sonu sınıf yükseltme işlemleri **Ayarlar → Eğitim Yılları & Yükseltme** sekmesine taşınmıştır ([ayarlar.md](./ayarlar.md)). Veli tanımlama işlemleri ise **Öğrenciler** sayfasındadır ([ogrenciler.md](./ogrenciler.md)).

---

## 2. Kimler Erişebilir?
- Bu sayfaya yalnızca **Okul Müdürü (`school_admin`)** (ve müdür olarak giriş yapan Süper Admin) erişebilir.

---

## 3. Sekme 1 — Sınıflar

### Sınıf Ekleme ve Silme
1. Üst formdan **Sınıf Düzeyi** (1–12) ve **Şube Adı** (ör. `A`, `B`, `Fen-1`) girip **Ekle** butonuna basın.
2. Toplu sınıf eklemek için **Excel İçe Aktar** butonunu kullanarak şablonu indirip yükleyebilirsiniz.
3. Sınıf silmek için satırdaki **Sil** butonuna tıklayın ve onay penceresinden onaylayın.

### Sınıfa Çoklu Öğretmen Atama
1. Her sınıf kartının / satırının üzerindeki **Öğretmen Ata** butonuna tıklayın.
2. Açılan pencerede arama kutusunu kullanarak veya listeden **birden fazla öğretmeni aynı anda işaretleyin** (çoklu seçim).
3. **Kaydet** butonuna tıkladığınızda seçilen tüm öğretmenler o sınıfa atanır; işareti kaldırılan öğretmenlerin o sınıfla bağı kaldırılır.
4. Atanan öğretmenler sınıf satırında etiket (rozet) olarak hemen görünür.

---

## 4. Sekme 2 — Dersler

### Tekil Ders Ekleme
- **Ders Adı** (ör. `Matematik`) ve kısa **Ders Kodu** (ör. `MAT`) alanlarını doldurup **Ekle** butonuna tıklayın.

### Excel ile Toplu Ders İçe Aktarma
1. **Dersler** sekmesindeki **Excel İçe Aktar** butonuna tıklayın.
2. **Örnek Şablonu İndir** (`optikanaliz_subjects_sablon.xlsx`) ile Excel şablonunu indirin.
3. Şablondaki `ders_adi` ve `ders_kodu` sütunlarını doldurup dosyayı yükleyin.
4. Önizleme ekranında geçerli satırları kontrol edip **Kaydet** deyin (aynı `ders_kodu` varsa ders adı güncellenir, yeni ise eklenir).

---

## 5. Sekme 3 — Öğretmenler

### Yeni Öğretmen Hesabı Oluşturma
1. **Ad**, **Soyad**, **Telefon Numarası** *(giriş için kullanılır ve aynı okulda benzersizdir)*, isteğe bağlı **E-posta** ve **Şifre** bilgilerini girip **Öğretmen Ekle** butonuna tıklayın.
2. Öğretmen bu telefon numarası ve şifreyle sisteme giriş yapabilir.

### Öğretmene Çoklu Sınıf Atama
1. İlgili öğretmenin satırındaki **Sınıf Ata** butonuna tıklayın.
2. Açılan pencerede öğretmenin sorumlu olacağı **birden fazla sınıfı aynı anda işaretleyip** **Kaydet** deyin.
3. **Yetki Etkisi:** Bir öğretmen okulun genel sınav özetlerini görebilir; ancak **öğrenci bazlı detaylı sınav karnelerini ve öğrenci listesini** yalnızca burada kendisine atanmış sınıflardaki öğrenciler için görebilir!

### Öğretmeni Aktif / Pasif Yapma
- Satırdaki **Pasif Yap / Aktif Yap** düğmesiyle görevden ayrılan bir öğretmenin sisteme girişini verilerini silmeden anında durdurabilir veya yeniden açabilirsiniz.

---

## 6. Sık Sorulan Sorular

- **Soru: Bir sınıfa birden fazla öğretmen atayabilir miyim?**
  - Evet. Hem **Sınıflar** sekmesinde bir sınıfa birden fazla öğretmen, hem de **Öğretmenler** sekmesinde bir öğretmene birden fazla sınıf çoklu seçimle atanabilir; iki ekran birbirini anlık günceller.
- **Soru: Öğretmen hesabı oluştururken "telefon numarası kayıtlı" uyarısı veriyor.**
  - Aynı okul içinde aynı telefon numarasıyla ikinci bir öğretmen/öğrenci/müdür hesabı açılamaz. Öğretmen farklı bir okulda kayıtlıysa kendi okulunuzda sorunsuz ekleyebilirsiniz; öğretmen girişte okul seçerek her iki okulda da çalışabilir.
- **Soru: Yeni eğitim yılı açıp öğrencileri bir üst sınıfa nasıl geçiririm?**
  - Bu işlem **Ayarlar → Eğitim Yılları & Yükseltme** sekmesindedir. Bakınız: [Ayarlar](./ayarlar.md).

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./genel.md)
- [Öğrenciler ve Veliler](./ogrenciler.md)
- [Ayarlar (Eğitim Yılları & Sınıf Yükseltme)](./ayarlar.md)
- [Sınavlar](./sinavlar.md)
