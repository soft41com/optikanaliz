---
dosya: yardim/sinavlar.md
menu: Sınavlar
rota: /exams, /exams/new, /exams/:id/info, /exams/:id, /exams/:id/upload, /exams/:id/review, /exams/:id/analysis/questions, /exams/:id/analysis/classes, /exams/:id/analysis/students/:studentId, /exams/:id/share
roller: school_admin, teacher, student, parent
anahtar_kelimeler: sınav, sınav oluştur, sınav bilgisi, kişiye özel optik form pdf, cevap anahtarı, kitapçık, permütasyon, form yükle, optik okuma, kamera, tarama, pdf yükle, öğrenci no, doğrulama, manuel düzeltme, açık uçlu, soru analizi, sınıf analizi, kr-20, güçlük, ayırt edicilik, çeldirici, öğrenci karnesi, hedef puan, gelişim grafiği, paylaşım
---

# Sınavlar — Uçtan Uca 6 Adımlı Sınav Yönetimi (`/exams`)

## 1. Özet ve Ne İşe Yarar?
**Sınavlar** modülü, bir sınavın oluşturulmasından kişiye özel optik formların basılmasına, cevap anahtarının girilmesinden optik okuma (OMR), görsel doğrulama, psikometrik analiz ve sonuç paylaşımına kadar tüm süreci 6 sabit adımda yönetir.

Sınav içindeyken ekranın üstünde her zaman **6 Adımlı Sabit İşlem Çubuğu** görünür:
`1. Sınav Bilgisi` → `2. Cevap Anahtarı` → `3. Form Yükle` → `4. Doğrula` → `5. Analiz` → `6. Paylaş`
İstediğiniz zaman bu üst çubuktan herhangi bir adıma doğrudan geçiş yapabilirsiniz.

---

## 2. Sınavlar Listesi (`/exams`)
- **Okul Müdürü ve Öğretmen:** Tüm sınavları arar, duruma göre (`Taslak`, `Anahtar Hazır`, `Okunuyor`, `Doğrulamada`, `Yayında`, `Arşiv`) filtreler ve **Yeni Sınav** butonuna tıklayarak sınav sihirbazını açar. Okul müdürü sınav silebilir (onay penceresiyle).
- **Öğrenci:** Yalnızca kendi katıldığı sınavları, puan/net özetini ve **Detaylı Karne** butonunu görür.
- **Veli:** Birden fazla öğrencisi varsa üstteki öğrenci seçiciden çocuğunu seçebilir ve her sınavın detaylı karnesine girebilir.

---

## 3. Yeni Sınav Oluşturma Sihirbazı (`/exams/new`)
1. **Sınavlar** sayfasında **Yeni Sınav** butonuna tıklayın (veya **Form Şablonları** sayfasında bir şablondan *"Bu Şablonla Sınav Oluştur"* seçin).
2. **Sınav Türü Seçimi:** `LGS`, `TYT`, `AYT`, `KPSS`, `Genel Deneme`, `Yazılı Sınav`, `Quiz / Tarama` veya `Özel Sınav` seçin.
   - `LGS`, `TYT`, `AYT` veya `KPSS` seçildiğinde **soru sayısı, yanlış düşüm oranı, tavan puan, uygun standart optik form şablonu ve ders bölümleri otomatik doldurulur:**
     - **LGS:** 90 soru, `0.3333` (3 yanlış 1 doğru), tavan 500, `lgs-90q-v1`
     - **TYT:** 120 soru, `0.25` (4 yanlış 1 doğru), tavan 500, `tyt-120q-v1`
     - **AYT:** 160 soru, `0.25` (4 yanlış 1 doğru), tavan 500, `ayt-160q-v1`
     - **KPSS:** 120 soru, `0.25` (4 yanlış 1 doğru), tavan 100, `kpss-120q-v1`
3. **Katılımcı Şubeler:** Sınava girecek sınıfları seçin.
4. **Ders Bölümleri (Sections):** Her dersin başlangıç–bitiş soru aralığını ve katsayısını kontrol edin. **Not:** Uygulamanın tamamında her dersin soru numarası **1'den başlayarak** gösterilir.
5. **Kitapçıklar:** Kullanılacak kitapçık türlerini (`A`, `B`, `C`, `D`) işaretleyin (`A` baz kitapçıktır).
6. **Açık Uçlu Sorular (İsteğe Bağlı):** Optik dışındaki klasik/açık uçlu sorular için başlık ve maksimum puan ekleyebilirsiniz.
7. **Sınavı Oluştur** dediğinizde doğrudan **Cevap Anahtarı** ekranına geçilir.

---

## 4. Adım 1 — Sınav Bilgisi ve Kişiye Özel Optik Form PDF (`/exams/:id/info`)

Bu sekmede sınavın adını, tarihini, türünü, durumunu, yanlış düşüm oranını, tavan puanını, optik form şablonunu ve katılımcı şubelerini güncelleyebilirsiniz.

### Boş Optik Form PDF
- Sağ üstteki **Optik Form PDF** butonu, seçili şablona göre tek sayfalık boş optik form PDF'i indirir.

### Kişiye Özel Optik Formlar (Toplu PDF)
- **Katılımcı Şubeler** bölümünde sınava girecek sınıfları seçtiğinizde toplam öğrenci sayısı otomatik hesaplanır.
- Alt şeritteki **Kişiye Özel Optik Formlar PDF (N Öğrenci)** butonuna tıkladığınızda:
  - Seçili şubelerdeki her öğrenci için **1 A4 sayfası** içeren tek bir toplu PDF dosyası (`kisiye_ozel_optik_formlar_sinav_X.pdf`) indirilir.
  - Her sayfanın **ÖĞRENCİ BİLGİLERİ (KİŞİYE ÖZEL)** kutusunda öğrencinin **Adı Soyadı, Sınıf / Şube, Öğrenci No** ve **Sınav Tarihi** yazılıdır.
  - **"Öğrenci numarası baloncuklarını otomatik kodla (Önerilen)"** kutusu işaretliyse (varsayılan açık), öğrencinin okul numarası optik formdaki 8 haneli öğrenci no baloncuklarına önceden siyah olarak kodlanır; böylece optik okumada öğrenci eşleşmesi %100 doğru yapılır.
  - Şube seçimini değiştirdikten sonra *"Bilgileri Kaydet"* demeden dahi o an seçili şubeler için PDF üretebilirsiniz.

---

## 5. Adım 2 — Cevap Anahtarı (`/exams/:id`)

1. **Kitapçık Seçimi:** Önce baz kitapçığı (`A (Baz)`) doldurun. Diğer kitapçıklar (`B`, `C`, `D`) için her sorunun **Baz Soru (Permütasyon)** numarasını girerek A kitapçığındaki karşılığını eşleştirebilirsiniz.
2. **Ders Sekmeleri:** Birden fazla ders varsa üstteki ders butonlarıyla ders bazlı filtreleyin; her ders **1. sorudan** başlar.
3. **Cevap Girme Yöntemleri:**
   - **Tek tek tıklama:** Her soru satırındaki `A, B, C, D, E` yuvarlak butonlarına tıklayın.
   - **Toplu Yapıştırma:** Üstteki kutuya `ABCDEABCDE...` şeklinde şık dizisi yapıştırıp **Doldur** butonuna basın (seçili derste 1. sorudan başlayarak doldurur).
   - **Excel ile Yükleme:** **Excel Şablonu** indirip cevapları ve isteğe bağlı `kazanim_kodu` sütununu doldurduktan sonra **Excel Yükle** ile içe aktarın.
   - **Optik Formdan Cevap Anahtarı Okutma:** **3. Form Yükle** ekranında "Cevap Anahtarı Modu" ile doldurulmuş bir optik formu okutarak da anahtarı kaydedebilirsiniz.
4. **MEB / ÖSYM Kazanım Eşleştirme:** Her sorunun **MEB Kazanım** açılır listesinden o sınav türüne (LGS/TYT/AYT/KPSS) uygun ders başlıkları altında gruplanmış sabit kazanımı seçin.
5. **Soru İptali ve Puan:** Sorunun puanını değiştirebilir veya **Aktif / İptal Edildi** butonuyla hatalı soruyu iptal edebilirsiniz (iptal edilen sorular tüm öğrencilere göre değerlendirmeden düşülür).
6. Son olarak sağ üstten **Cevap Anahtarını Kaydet** butonuna tıklayın.

---

## 6. Adım 3 — Form Yükle ve Optik Okuma (`/exams/:id/upload`)

Optik okuma tamamen tarayıcınız içinde (Web Worker + yüksek doğruluklu perspektif düzeltme motoru ile) çalışır.

### Form Yükleme Yöntemleri
1. **Dosya Sürükle-Bırak veya Seç:** Tekli/çoklu **JPG, PNG** görüntüleri veya **çok sayfalı tarayıcı PDF** dosyalarını yükleyebilirsiniz. Çok sayfalı PDF'lerde her sayfa otomatik olarak ayrı bir öğrenci formu olarak ayrıştırılır ve okunur.
2. **Kamera ile Tarama:** Telefon veya web kamerasıyla formu doğrudan çekip okutabilirsiniz.
3. **Cevap Anahtarı Modu:** Bu seçenek açılırsa taranan form öğrenci sonucu yerine seçili kitapçığın cevap anahtarı olarak okunur.

### Öğrenci Numarası Akıllı Okuma Kuralı
- Optik formlardaki **Öğrenci Numarası** alanı **8 haneden** oluşur.
- Öğrenci okul numarasını (ör. `1250`) **sola dayalı, sağa dayalı veya ortada** kodlamış olabilir. Sistem başında ve sonunda boş bırakılan (kodlanmayan) sütunları yok sayar ve yalnızca kodlanmış hanelerden gerçek öğrenci numarasını çıkarır.

### Çevrimdışı (Offline) Kuyruk
- Tarama sırasında internet bağlantısı kesilirse veya sayfayı yenilerseniz, okunan formlar tarayıcının yerel **IndexedDB** kuyruğunda güvenle saklanır ve sayfa açıldığında otomatik geri yüklenir.
- Okumalar tamamlandığında **Sonuçları Kaydet ve Doğrulamaya Geç** butonuna tıklayarak **4. Doğrula** adımına geçin.

---

## 7. Adım 4 — Optik Okuma Doğrulama (`/exams/:id/review`)

Bu ekranda okunan her formun taranmış görseli (yakınlaştırma/uzaklaştırma destekli) ve okunan tüm yanıtları yan yana gösterilir.

- **Okunan Tüm Yanıtlar Görünür:** Varsayılan olarak formdaki **tüm sorular** (işaretli, boş, çift işaretli, belirsiz) ders ve sütun sırasına göre listelenir.
- **Sütun Bazlı Soru Sıralaması:** Sorular soldan sağa değil, optik formdaki gibi **yukarıdan aşağıya sütun sütun** sıralanır (ör. 1. sütunda 1-2-3-4, 2. sütunda 5-6-7-8 şeklinde).
- **Hızlı Filtreler:** `Tümü`, `İşaretli`, `Boş`, `Sorunlu` (çift işaretleme `MULTI` veya belirsiz `UNCERTAIN`) ve ders filtresi kullanılabilir. Ayrıca yalnızca sorunlu formları listelemek için **"Sadece Sorunlu Formlar"** açılabilir.
- **Manuel Düzeltme:** Herhangi bir sorunun şıkkına tıklayarak cevabı anında değiştirebilir veya boş bırakabilirsiniz.
- **Öğrenci Eşleştirme:** Öğrenci numarası okunamamışsa sağdaki arama kutusundan öğrencinin adını/numarasını seçip formu öğrenciye bağlayabilirsiniz.
- **Açık Uçlu Soru Puanı:** Sınavda açık uçlu soru tanımlıysa aynı ekranda öğrencinin açık uçlu puanlarını girebilirsiniz.
- **Kaydet ve Onayla:** Değişiklikleri kaydettiğinizde puanlar otomatik yeniden hesaplanır ve **5. Analiz** adımına geçebilirsiniz.

---

## 8. Adım 5 — Analiz Ekranları (`/exams/:id/analysis/*`)

Analiz sekmesi 3 derin görünümden oluşur:

### A. Soru Bazlı Analiz (`/exams/:id/analysis/questions`)
- Her soru ders bazlı 1'den başlayan numarasıyla listelenir.
- **Madde Güçlük İndeksi (`p`):** Sorunun doğru yapılma oranı (0.00 çok zor – 1.00 çok kolay).
- **Ayırt Edicilik İndeksi (`D`):** Üst %27 ile alt %27 grubun farkı (`D < 0.20` zayıf ayırt edicilik, negatif `D` hatalı cevap anahtarı uyarısı verir!).
- **Çeldirici Dağılımı:** A, B, C, D, E ve Boş oranları grafikle gösterilir; yanlış bir şık doğru şıktan çok seçildiyse **Cevap Anahtarı Uyarısı** üretilir.
- İlgili soruya bağlı **MEB/ÖSYM Kazanım** kodu ve açıklaması görüntülenir.

### B. Sınıf & Kalite Analizi (`/exams/:id/analysis/classes`)
- **KR-20 Güvenirlik Katsayısı**, ortalama, medyan, standart sapma, en yüksek/en düşük puan.
- **Şube Karşılaştırma Grafikleri** ve **Ders Bazlı Isı Haritası (Heatmap)**.
- **Kazanım Başarı Analizi:** Okul genelinde başarının düşük olduğu (`< %55`) ve **tekrar edilmesi gereken konular/kazanımlar** öncelik sırasıyla listelenir.
- **Risk Grubu Öğrenciler:** Desteğe ihtiyaç duyan öğrenciler erken uyarı olarak gösterilir.

### C. Öğrenci Sınav Karnesi (`/exams/:id/analysis/students/:studentId`)
- Öğrencinin puanı, neti, okul ve şube sırası, yüzdelik dilimi.
- **Ders Bazlı Doğru / Yanlış / Boş / Net** tablosu.
- **Kritik Hatalar:** Sınıfın büyük çoğunluğunun doğru yaptığı ama öğrencinin kaçırdığı yüksek getirili sorular.
- **Zayıf Kazanımlar:** Öğrencinin `%70` altında başarı gösterdiği kazanımlar ve otomatik **Yorum Motoru** tavsiyeleri.
- **Gelişim Grafiği & Hedef Belirleme:** Öğrencinin geçmiş sınavlardaki trendi ve kendi hedef puan/net kaydı.
- **PDF Karne İndir:** Öğrenciye özel QR kodlu PDF karne tek tıkla indirilir.

---

## 9. Adım 6 — Paylaşım (`/exams/:id/share`)
- Sınav sonuçlarını güvenli bağlantılar, QR kod, SMS veya e-posta ile velilere/öğrencilere göndermek için kullanılır. Detaylı kullanım için [SMS ve Paylaşım](./sms-ve-paylasim.md) rehberine bakın.

---

## 10. Sık Sorulan Sorular ve Sorun Giderme

- **Soru: Optik form yüklerken bazı satırlar okunmuyor veya yanlış okunuyor, ne yapmalıyım?**
  - Formun 4 köşesindeki **siyah hizalama karelerinin** fotoğraf/taramada tamamen görünür olduğundan emin olun. Formu katlamadan, gölgesiz ve düz bir zeminde çekin veya 150–300 DPI tarayıcı PDF'i yükleyin. Emin olunmayan satırları **4. Doğrula** ekranından tek tıkla düzeltebilirsiniz.
- **Soru: Kişiye özel optik form PDF butonu pasif görünüyor.**
  - Önce **Sınav Bilgisi** sekmesinde en az bir **Katılımcı Şube** seçin ve seçili şubelerde kayıtlı öğrenci bulunduğundan emin olun.
- **Soru: Cevap anahtarında sadece belirli bir dersin cevaplarını toplu yapıştırabilir miyim?**
  - Evet. Üstteki ders sekmesinden ilgili dersi seçin, ardından toplu yapıştırma kutusuna o dersin şıklarını yazıp **Doldur** butonuna basın; yalnızca seçili ders 1. sorudan başlayarak doldurulur.
- **Soru: Öğretmenim, neden bazı öğrencilerin detaylı karnesini göremiyorum?**
  - Öğretmenler okul genelindeki sınav sonuçlarını görebilir; ancak öğrenci bazlı detaylı karnelere yalnızca Okul Müdürü tarafından kendilerine atanmış sınıflardaki öğrenciler için erişebilirler.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Form Şablonları](./form-sablonlari.md)
- [Kazanımlar (LGS, TYT, AYT, KPSS)](./kazanimlar.md)
- [SMS ve Paylaşım](./sms-ve-paylasim.md)
- [Raporlar ve Dışa Aktarma](./raporlar.md)
