---
dosya: yardim/kontrol-paneli.md
menu: Kontrol Paneli
rota: /
roller: super_admin, school_admin, teacher, student, parent
anahtar_kelimeler: kontrol paneli, ana sayfa, dashboard, özet, istatistik, kpi, lisans tarihi, son sınavlar, çocuk seçimi, hızlı işlemler
---

# Kontrol Paneli (`/`)

## 1. Özet ve Ne İşe Yarar?
**Kontrol Paneli**, sisteme giriş yaptıktan sonra açılan ana özet ekranıdır. Kullanıcının rolüne göre en önemli metrikleri (KPI kartlarını), hızlı işlem kısayollarını ve güncel sınav listelerini tek bakışta sunar.

---

## 2. Kimler Erişebilir ve Neler Görür?

Her rol kendi yetki kapsamına özel bir Kontrol Paneli görür:

### A. Süper Admin (`super_admin`)
- **Üst Özet Kartları:**
  - **Toplam Okul** (ve aktif okul sayısı)
  - **Yaklaşan / Dolan Lisans** sayısı
  - **Toplam Öğrenci** (tüm okullar)
  - **Toplam Sınav** (platform geneli)
- **Hızlı İşlem:** **Okullar & Lisanslar** (`/schools`) butonuna tek tıkla geçiş.

### B. Okul Müdürü (`school_admin`)
- **Üst Bilgi Şeridi:** Okul adı ve mevcut **Lisans Bitiş Tarihi** görünür.
- **Üst Özet Kartları:**
  - **Kayıtlı Öğrenci Sayısı**
  - **Aktif Şube (Sınıf) Sayısı**
  - **Sınav Sayısı**
  - **Doğrulama Bekleyen** (okunmuş ancak incelenmesi gereken optik sonuç sayısı)
- **Hızlı İşlem Butonları:** Yeni Sınav Oluştur (`/exams/new`), Optik Form Şablonları (`/templates`), Öğrenciler (`/students`) ve Raporlar (`/reports`).
- **Son Sınavlar Tablosu:** Sınav durumu (Taslak, Anahtar Hazır, Okunuyor, Doğrulamada, Yayında, Arşiv) ve tek tıkla sınav adımlarına geçiş.

### C. Öğretmen (`teacher`)
- **Üst Özet Kartları:**
  - **Okul Sınavları** (genel sonuç erişimi)
  - **Atandığım Sınıf** (yetkili olduğu şube sayısı)
  - **Atandığım Öğrenci** (detaylı karne görebildiği öğrenci sayısı)
  - **Doğrulama Bekleyen** optik formlar
- **Kapsam Notu:** Öğretmen okulun genel sınav istatistiklerini görür; öğrenci bazlı detaylı karnelere ise yalnızca kendisine atanmış sınıflardaki öğrenciler için erişir.

### D. Öğrenci (`student`)
- **Üst Özet Kartları:**
  - **Katıldığım Sınav**
  - **Ortalama Puan**
  - **En Yüksek Puan**
  - **Ortalama Net**
- **Sınavlarım Listesi:** Katıldığı tüm sınavların puanı, neti ve **"Detaylı Karne"** bağlantısı (`/exams/:id/analysis/students/:studentId`).

### E. Veli (`parent`)
- **Üst Özet Kartları:**
  - **Bağlı Öğrenci** sayısı
  - **Toplam Sınav Sonucu** sayısı
- **Öğrenci Filtresi (Çoklu Çocuk Desteği):** Velinin birden fazla öğrencisi varsa üstteki öğrenci seçici ile **"Tümü"** veya belirli bir öğrenciyi seçerek o çocuğa ait tüm sınav sonuçlarını ve detaylı karnelerini görüntüleyebilir.

---

## 3. Sık Sorulan Sorular

- **Soru: "Doğrulama Bekleyen" sayısı ne anlama gelir?**
  - Optik okuyucu ile taranmış ancak öğrenci numarası eşleşmeyen, çift işaretleme veya belirsiz okuma içeren formların sayısını gösterir. İlgili sınavın **4. Doğrula** adımından kontrol edilip onaylanması gerekir.
- **Soru: Veliyim, iki çocuğum da bu okulda okuyor ama sadece birini görüyorum.**
  - Okul Müdürünüzün **Öğrenciler** sayfasında ikinci öğrencinin satırından **Veli Ekle / Bağla** işlemiyle mevcut telefon numaranızı ikinci öğrenciye de bağlaması gerekir. Bağlandıktan sonra iki çocuğunuz da Kontrol Paneli ve Sınavlar ekranında listelenir.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./genel.md)
- [Sınavlar (6 Adımlı Süreç)](./sinavlar.md)
- [Öğrenciler ve Veli Bağlama](./ogrenciler.md)
- [Okullar ve Lisanslar](./okullar.md)
