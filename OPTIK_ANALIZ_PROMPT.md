# PROJE: OptikAnaliz – Optik Form Okuma ve Detaylı Sınav Analiz Platformu

> Bu dosya Antigravity agent'ına verilecek ana proje belgesidir. Agent, kodlamaya başlamadan önce bu belgeyi tamamen okumalı, bir **uygulama planı (Implementation Plan)** çıkarmalı ve aşağıdaki **Fazlar** bölümündeki sırayla ilerlemelidir. Her faz sonunda çalışır durumda bir çıktı bırakılmalı ve kabul kriterleri kontrol edilmelidir.

---

## 1. PROJE ÖZETİ

Okullarda ve dershanelerde yapılan sınavların optik formlarını (PDF veya JPG) yükleyerek otomatik okuyan, cevap anahtarıyla karşılaştıran, **soru bazlı ve dağılımlı detaylı analiz** üreten ve sonuçları **SMS ile paylaşılabilir güvenli linkler** üzerinden öğrenci/veliye ulaştıran bir web uygulaması (PWA).

**Hedef kullanıcılar:** Okul yöneticisi, öğretmen, öğrenci, veli.

**Dil:** Arayüz ve tüm metinler **Türkçe** (i18n altyapısı kurulmalı, ileride İngilizce eklenebilmeli). Kod, değişken ve veritabanı isimleri **İngilizce**.

---

## 2. TEKNOLOJİ YIĞINI (ZORUNLU)

| Katman | Teknoloji |
|---|---|
| Frontend | **Vue 3** (Composition API, `<script setup>`), **Vite**, **Vue Router**, **Pinia** |
| Stil | **Tailwind CSS** (v3 veya v4), koyu/açık tema desteği |
| Grafikler | **Chart.js** + `vue-chartjs` (radar, bar, line, doughnut, scatter, heatmap için uygun eklenti) |
| Backend | **PHP 8.2+** (framework yok; temiz, katmanlı, PSR-4 autoload, Composer) |
| Veritabanı erişimi | **Medoo** (PDO üzerinden) |
| Veritabanı | **MySQL 8 / MariaDB 10.6+** (utf8mb4) |
| Görüntü işleme (OMR) | **OpenCV.js (WASM)** + **Web Worker** (tarayıcıda çalışır) |
| PDF işleme | **pdf.js** (PDF sayfalarını canvas'a render etmek için) |
| PWA | **vite-plugin-pwa** (manifest, service worker, çevrimdışı önbellek) |
| Yerel depolama | **IndexedDB (Dexie.js)** – yarım kalan yüklemeler ve çevrimdışı kuyruk için |
| PDF/Excel çıktı | Sunucuda **mPDF** veya **Dompdf**, **PhpSpreadsheet** |
| SMS | **Netgsm** (birincil), sağlayıcı soyutlaması ile Mutlucell/İletimerkezi eklenebilir olmalı |
| Kimlik doğrulama | JWT (access + refresh) **veya** güvenli PHP session + CSRF; tercih agent'a ait, plana yazılmalı |

**Kural:** Gereksiz bağımlılık eklenmeyecek. Her eklenen paket plan dosyasında gerekçesiyle listelenecek.

---

## 3. MİMARİ KARARLAR

### 3.1 OMR (Optik Okuma) Nerede Çalışır?

PHP, görüntü işleme için uygun değildir. Bu nedenle okuma işlemi **istemci tarafında (tarayıcıda) OpenCV.js ile** yapılır:

1. Kullanıcı JPG/PNG/PDF yükler (çoklu dosya, sürükle-bırak, telefon kamerasından çekim).
2. PDF ise `pdf.js` ile her sayfa yüksek çözünürlüklü canvas'a çevrilir (1 sayfa = 1 öğrenci formu).
3. Web Worker içinde OpenCV.js formu okur ve **yapılandırılmış JSON** üretir.
4. Kullanıcı sonuçları **doğrulama ekranında** görür, belirsiz işaretleri düzeltir.
5. Onaylanan JSON + orijinal dosya PHP API'ye gönderilir; sunucu doğrular, kaydeder ve analizi hesaplar.

> Alternatif olarak, ileride sunucu tarafı Python/OpenCV servisi eklenebilecek şekilde **OMR motoru bir arayüz (interface) ile soyutlanmalıdır**: `OmrEngine.read(image, template) -> OmrResult`.

### 3.2 Form Şablon Sistemi

Farklı optik formları desteklemek için **JSON tabanlı form şablonu** kullanılır:

```json
{
  "id": "std-100q-v1",
  "name": "Standart 100 Soru Formu",
  "page": { "width": 210, "height": 297, "unit": "mm" },
  "anchors": [ { "id": "TL", "x": 10, "y": 10 }, { "id": "TR", "x": 200, "y": 10 }, { "id": "BL", "x": 10, "y": 287 }, { "id": "BR", "x": 200, "y": 287 } ],
  "fields": [
    { "type": "student_no", "digits": 8, "origin": {"x": 20, "y": 30}, "bubbleGap": {"x": 6, "y": 5} },
    { "type": "booklet", "options": ["A","B","C","D"], "origin": {"x": 100, "y": 30} },
    { "type": "answers", "from": 1, "to": 100, "options": ["A","B","C","D","E"], "blocks": [ ... ] }
  ],
  "thresholds": { "marked": 0.45, "blank": 0.18, "doubleDiff": 0.12 }
}
```

Gereksinimler:
- Uygulama ile birlikte **kendi standart formumuzu PDF olarak üreten bir araç** gelmeli (şablondan yazdırılabilir optik form PDF'i, köşe işaretleri ve zamanlama çizgileriyle).
- **Şablon editörü (görsel):** Yönetici, örnek bir form görseli yükleyip baloncuk bloklarının üzerine dikdörtgen çizerek yeni şablon tanımlayabilmeli.
- Birden fazla şablon kayıtlı olabilmeli; her sınav bir şablona bağlanır.

### 3.3 OMR Algoritma Adımları (Web Worker)

1. Gri tonlama → Gauss bulanıklaştırma → uyarlamalı eşikleme (adaptive threshold).
2. Köşe hizalama işaretlerinin tespiti (kontur analizi, kare/alan/oran filtresi).
3. Perspektif dönüşümü ile formu normalize boyuta getirme.
4. Şablondaki koordinatlara göre her baloncuk için **doluluk oranı** hesaplama (maske içi koyu piksel / toplam piksel).
5. Eşik değerleriyle durum belirleme: `MARKED`, `BLANK`, `MULTI` (çoklu işaret), `UNCERTAIN` (belirsiz).
6. Öğrenci numarası, kitapçık türü, şube gibi alanların çözülmesi.
7. Her alan için **güven skoru (confidence)** üretimi.
8. Kalite kontrol: bulanıklık (Laplacian varyansı), düşük ışık, eksik köşe tespiti → kullanıcıya "Yeniden çekin/yükleyin" uyarısı.
9. Eğik/ters çevrilmiş sayfa için otomatik döndürme denemesi (0°, 90°, 180°, 270°).

Çıktı örneği:

```json
{
  "pageIndex": 0,
  "quality": { "blur": 0.92, "alignment": "ok" },
  "studentNo": { "value": "20240117", "confidence": 0.99 },
  "booklet": { "value": "A", "confidence": 0.97 },
  "answers": [
    { "q": 1, "marked": "B", "state": "MARKED", "confidence": 0.98 },
    { "q": 2, "marked": null, "state": "BLANK", "confidence": 0.95 },
    { "q": 3, "marked": ["A","C"], "state": "MULTI", "confidence": 0.6 }
  ]
}
```

### 3.4 Doğrulama (Düzeltme) Ekranı

- Formun görseli ile okunan cevaplar yan yana gösterilir.
- `MULTI` ve `UNCERTAIN` olanlar **kırmızı/turuncu vurgulanır**, tek tıkla düzeltilir.
- Öğrenci numarası okunamadıysa listeden eşleştirme yapılır (isim arama).
- Toplu işlemde "yalnızca sorunlu formları göster" filtresi bulunur.
- Düzeltme geçmişi (kim, ne zaman, neyi değiştirdi) loglanır.

---

## 4. KULLANICI ROLLERİ VE YETKİLER

| Rol | Yetkiler |
|---|---|
| **Süper Admin** | Tüm okullar, sistem ayarları, SMS sağlayıcı ayarları |
| **Okul Yöneticisi** | Kendi okulu: öğretmen/öğrenci/sınıf yönetimi, tüm sınav analizleri, SMS kotası, raporlar |
| **Öğretmen** | Kendi dersleri/sınıfları: sınav oluşturma, form yükleme, analiz, SMS gönderme |
| **Öğrenci** | Yalnızca kendi sonuçları, kendi soru bazlı analizi, gelişim grafiği |
| **Veli** | Bağlı olduğu öğrencinin sonuçları (SMS linki veya giriş ile) |

- Rol tabanlı erişim kontrolü (RBAC) hem **Vue Router guard'larında** hem de **PHP middleware'inde** uygulanmalı. Sadece frontend kontrolü yeterli sayılmaz.
- Çok kiracılı (multi-tenant) yapı: her tablo `school_id` ile izole edilir.

---

## 5. VERİTABANI ŞEMASI (MySQL)

Aşağıdaki tablolar başlangıç şemasıdır; agent gerekli indeks, yabancı anahtar ve ek alanları ekleyebilir. Tüm tablolarda `created_at`, `updated_at` bulunur. Migration dosyaları sıralı numaralandırılarak `database/migrations/` altında tutulur, ayrıca örnek veri (`seeds`) hazırlanır.

```
schools(id, name, city, logo, sms_quota, settings_json)
users(id, school_id, role, name, surname, email, phone, password_hash, is_active, last_login_at)
students(id, school_id, user_id NULL, student_no, name, surname, class_id, phone_student, phone_parent1, phone_parent2, kvkk_consent_at)
parents(id, school_id, user_id, student_id, relation)
classes(id, school_id, grade, section, academic_year_id)
academic_years(id, school_id, name, start_date, end_date, is_current)
subjects(id, school_id, name, code)
teachers_classes_subjects(id, teacher_id, class_id, subject_id)

outcomes(id, school_id, subject_id, grade, code, title)          -- kazanımlar (MEB)
form_templates(id, school_id, name, definition_json, preview_image)

exams(id, school_id, academic_year_id, name, exam_type, exam_date, template_id,
      question_count, wrong_penalty_ratio, scoring_json, status, created_by)
exam_sections(id, exam_id, subject_id, from_q, to_q, coefficient)
exam_booklets(id, exam_id, code)                                  -- A, B, C, D
exam_questions(id, exam_id, booklet_id, q_no, subject_id, outcome_id NULL,
               correct_option, points, is_cancelled, accepted_options_json)
exam_classes(exam_id, class_id)

uploads(id, exam_id, original_name, stored_path, mime, page_count, status, uploaded_by)
exam_results(id, exam_id, student_id, booklet_id, upload_id, page_no,
             correct_count, wrong_count, blank_count, net, score, rank_school, rank_class, 
             confidence_avg, needs_review, reviewed_by, reviewed_at)
exam_answers(id, result_id, q_no, marked_option, state, is_correct, confidence)

share_links(id, result_id, student_id, token_hash, short_code, expires_at,
            max_views, view_count, sent_via, created_at)
sms_logs(id, school_id, recipient_phone, message, provider, provider_msg_id, status, cost, sent_at)
audit_logs(id, school_id, user_id, action, entity, entity_id, old_json, new_json, ip, created_at)
notifications(id, user_id, title, body, read_at)
```

**İndeks önerileri:** `exam_answers(result_id, q_no)`, `exam_results(exam_id, student_id)`, `share_links(token_hash)`, `students(school_id, student_no)` (unique).

---

## 6. SINAV YAŞAM DÖNGÜSÜ

1. **Sınav oluştur:** ad, tür (TYT/AYT/LGS/deneme/yazılı/quiz/özel), tarih, sınıflar, şablon, soru sayısı, ders bölümleri, yanlış-doğru oranı (örn. 4 yanlış 1 doğruyu götürür), puan hesaplama formülü.
2. **Cevap anahtarı gir:** elle, toplu yapıştırma (`ABCDE...`), Excel/CSV içe aktarma veya **cevap anahtarı formunu yükleyerek** otomatik okuma. Kitapçık türlerine göre (A/B/C/D) ayrı anahtar ve soru eşleştirme tablosu.
3. **Soru-kazanım eşleştirme:** her soruya ders, konu ve kazanım bağlanabilir.
4. **Formları yükle:** PDF/JPG, çoklu dosya.
5. **OMR okuma + doğrulama.**
6. **Kaydet ve analiz hesapla.**
7. **Soru iptali / çoklu doğru cevap:** sonradan soru iptal edilirse veya ek doğru şık kabul edilirse tüm sonuçlar **otomatik yeniden hesaplanır** (geçmiş kaydı tutulur).
8. **Yayınla:** öğrenci/veli erişimi açılır, SMS gönderilir.

---

## 7. ANALİZ MODÜLLERİ (EN KRİTİK BÖLÜM)

### 7.1 Soru Bazlı Analiz (Zorunlu)

Her soru için:
- **Şık dağılımı:** A/B/C/D/E/Boş/Çoklu işaret sayıları ve yüzdeleri (bar grafik; doğru şık vurgulu).
- **Doğru / yanlış / boş sayı ve oranı.**
- **Güçlük indeksi (p):** doğru yapanların oranı. Etiket: Çok zor (<0.20), Zor, Orta, Kolay, Çok kolay (>0.80).
- **Ayırt edicilik indeksi (D):** üst %27 ile alt %27 grubu arasındaki doğru oranı farkı. Ayrıca nokta-çift serili korelasyon (point-biserial).
- **Çeldirici analizi:** hangi yanlış şık beklenenden çok seçilmiş, hiç seçilmeyen çeldiriciler.
- **Soru bazında sınıf/şube karşılaştırması:** hangi şube bu soruda daha başarılı (heatmap).
- **Soru kalite uyarıları:** negatif ayırt edicilik, anahtar hatası şüphesi (başarılı öğrencilerin çoğu başka bir şıkkı işaretlemiş) → "Cevap anahtarını kontrol edin" uyarısı.

### 7.2 Öğrenci Bazlı Analiz

- Doğru/yanlış/boş, net, puan, okul/sınıf/şube sırası, yüzdelik dilim.
- **Ders bazlı net** ve radar grafik.
- **Soru soru karne:** her soruda öğrencinin cevabı, doğru cevap, sınıfın o soruyu yapma oranı. ("Sınıfın %85'inin yaptığı soruyu yanlış yapmış" gibi kritik soruların işaretlenmesi.)
- **Kazanım bazlı başarı:** eksik kazanımlar listesi ve öncelik sırası.
- **Gelişim grafiği:** önceki sınavlarla net/puan/sıra trendi.
- **Hedef takibi:** öğrencinin belirlediği hedef puana göre ilerleme.
- Yorum motoru: kural tabanlı otomatik metin ("Matematikte son 3 sınavda düzenli artış var", "Boş bırakma oranı yüksek: risk almaya cesaretlendirin").

### 7.3 Sınıf / Şube / Okul Analizi

- Ortalama, medyan, standart sapma, en yüksek/en düşük, **puan dağılım histogramı**, çan eğrisi.
- Şubeler arası karşılaştırma tablosu ve grafiği.
- **Ders bazlı ve kazanım bazlı başarı haritası** (ısı haritası).
- En başarılı / en çok gelişen / en çok düşen öğrenciler.
- Riskli öğrenci listesi (ardışık düşüş, yüksek devamsızlık + düşük başarı vb.).

### 7.4 Öğretmen Analizi

- Kendi ders ve sınıflarının sınav bazlı karşılaştırması.
- Zayıf kalan kazanımlar için **"tekrar edilmesi gereken konular"** listesi.
- Sınav kalite raporu: güvenilirlik (**KR-20 / Cronbach α**), ortalama güçlük, ortalama ayırt edicilik, SEM.

### 7.5 Karşılaştırma ve Trend

- Aynı sınıfın farklı sınavları, aynı sınavın farklı şubeleri, farklı yıllar arası karşılaştırma.
- Çoklu sınav seçip **birleşik karne** üretme.

### 7.6 Dışa Aktarma

- **PDF karne** (öğrenci bazlı, okul logolu, grafikli) – tekli ve **toplu (zip)**.
- **Excel**: ham sonuçlar, soru analizi, şube karşılaştırma.
- Yazdırmaya uygun sınıf sonuç listesi.

---

## 8. SMS İLE PAYLAŞILABİLİR SONUÇ LİNKLERİ

- Her öğrenci sonucu için **tahmin edilemez token** üretilir (en az 32 byte rastgele, `random_bytes`). Veritabanında **yalnızca hash** saklanır.
- Kısa link formatı: `https://alanadi.com/s/Ab3xK9`
- Link ayarları: **geçerlilik süresi**, **maksimum görüntüleme sayısı**, isteğe bağlı **doğrulama** (öğrenci no son 4 hanesi veya doğum yılı ile ek koruma).
- Link açıldığında girişsiz, mobil uyumlu, hafif bir **sonuç sayfası** gösterilir: özet, ders netleri, soru bazlı tablo, sınıf ortalamasıyla karşılaştırma, PDF indirme.
- **SMS gönderim ekranı:** sınav seçilir → alıcılar (öğrenci/veli/ikisi) seçilir → mesaj şablonu düzenlenir (`{ad}`, `{sinav}`, `{net}`, `{link}` değişkenleri) → **önizleme ve karakter/SMS adedi/maliyet hesabı** → onay → toplu gönderim kuyruğu.
- Gönderim **arka plan kuyruğu** ile yapılır (cron + `sms_queue` tablosu), hata durumunda yeniden deneme, durum takibi (iletildi/başarısız), teslim raporu (DLR) webhook'u.
- Telefon doğrulama/normalizasyon (+90 formatı), mükerrer gönderim engeli, günlük limit, okul bazlı SMS kotası.
- Link erişim logu: kim, ne zaman, kaç kez açtı (veli okudu mu raporu).
- KVKK: SMS içinde ad-soyad ve not yazılmaz; yalnızca link ve genel bilgi.

Örnek şablon: `Sayin veli, {ad} adli ogrencinin {sinav} sonucu hazir: {link}`

---

## 9. EK ÖZELLİKLER (Agent'ın uygulaması beklenir)

Aşağıdaki özellikler öncelik sırasına göre fazlara dağıtılmalıdır:

**Sınav ve Okuma**
1. Telefon kamerasından doğrudan form tarama (PWA, canlı kılavuz çerçeve, otomatik çekim).
2. Toplu yükleme ilerleme çubuğu, arka planda işleme, sayfa yenilense de devam eden kuyruk.
3. Aynı sınavda **birden fazla kitapçık türü** ve otomatik soru permütasyonu.
4. Yazılı sınav / açık uçlu soru puanı giriş modülü (optik + manuel puanın birleşimi).
5. Cevap anahtarı hatası tespitinde otomatik uyarı ve toplu yeniden hesaplama.
6. Tekrar yükleme / çift okuma tespiti (aynı öğrenci iki kez yüklendi mi).

**Analiz**
7. Kazanım bazlı hedef/başarı haritası ve **kişiye özel çalışma önerisi**.
8. Öğrenci için "hangi sorulara yatırım yapmalıyım" (kolay sorulardaki hatalar öncelikli).
9. Net hesaplama simülatörü ("5 boşu doğru yapsaydın puanın kaç olurdu").
10. Karşılaştırmalı sınıf sıralaması, anonim sıralama modu (isimsiz görünüm seçeneği).
11. Deneme sınavı serisi için **toplu gelişim raporu**.
12. Yapay zekâ destekli özet yorum (opsiyonel, `AI_PROVIDER` ayarıyla açılıp kapanabilir; öğrenci verisi anonimleştirilerek gönderilir).

**İletişim ve Paylaşım**
13. E-posta ile gönderim (SMTP), WhatsApp paylaşım linki.
14. Uygulama içi bildirimler ve yeni sonuç bildirimi (Web Push).
15. Veli bilgilendirme geçmişi (hangi sonuç ne zaman gönderildi/okundu).
16. QR kodlu karne (PDF üzerinde sonuç sayfasına gider).

**Yönetim**
17. Excel ile toplu öğrenci/sınıf/öğretmen içe aktarma (hata raporlu önizleme).
18. Eğitim-öğretim yılı yönetimi, sınıf yükseltme (yıl sonu geçişi).
19. Detaylı **denetim kaydı** ve KVKK araçları (veri silme, anonimleştirme, aydınlatma metni onayı).
20. Yedekleme / geri yükleme ekranı, sistem sağlık sayfası.
21. Okul bazlı marka ayarları (logo, renk).
22. Dashboard: son sınavlar, bekleyen incelemeler, SMS kotası, uyarılar.

**Deneyim**
23. Koyu tema, tam mobil uyumluluk, klavye ile hızlı düzeltme kısayolları.
24. Çevrimdışı çalışma: form okuma çevrimdışı yapılır, bağlantı gelince senkronize edilir.
25. Erişilebilirlik (WCAG AA), yazdırma stilleri.

---

## 10. API TASARIMI (PHP + Medoo)

**Klasör yapısı (backend):**

```
backend/
├─ public/index.php            # tek giriş noktası (front controller)
├─ src/
│  ├─ Core/        (Router, Request, Response, Middleware, Container, Validator)
│  ├─ Controllers/ (Auth, Exam, Upload, Result, Analysis, Student, Sms, Share, Report ...)
│  ├─ Services/    (AnalysisService, ScoringService, SmsService, ShareLinkService, PdfService, ExcelService)
│  ├─ Repositories/(Medoo kullanan veri erişim katmanı)
│  ├─ Middleware/  (AuthMiddleware, RoleMiddleware, CsrfMiddleware, RateLimitMiddleware, TenantMiddleware)
│  └─ Providers/Sms/ (SmsProviderInterface, NetgsmProvider, MockProvider)
├─ config/         (.env okuma, database, app)
├─ database/       (migrations, seeds)
├─ storage/        (uploads, logs, cache, reports)
├─ cron/           (sms_queue.php, recalc.php, cleanup.php)
└─ composer.json
```

**Örnek uç noktalar** (REST, JSON, `/api/v1`):

```
POST   /auth/login | /auth/refresh | /auth/logout
GET    /exams            POST /exams       GET /exams/{id}       PUT /exams/{id}
PUT    /exams/{id}/answer-key
POST   /exams/{id}/uploads                 (dosya yükleme)
POST   /exams/{id}/results/bulk            (OMR çıktısını kaydet)
PUT    /results/{id}/answers               (düzeltme)
POST   /exams/{id}/recalculate
POST   /exams/{id}/questions/{q}/cancel
GET    /exams/{id}/analysis/questions      (soru bazlı)
GET    /exams/{id}/analysis/students | /classes | /outcomes | /quality
GET    /students/{id}/analysis             GET /students/{id}/trend
POST   /exams/{id}/share/generate
POST   /sms/preview | /sms/send            GET /sms/logs
GET    /public/s/{code}                    (girişsiz sonuç sayfası verisi)
GET    /exams/{id}/export/excel | /pdf
```

**Medoo kullanım kuralları:**
- Tüm sorgular Medoo'nun parametre bağlama özelliğiyle yapılır; **ham SQL birleştirme yasaktır**.
- Karmaşık analiz sorguları için `$database->query()` ile **hazırlanmış (prepared) SQL** kullanılabilir; sonuçlar Service katmanında işlenir.
- Büyük analizler önce SQL'de toplanır (GROUP BY), PHP'de döngüyle yapılmaz. Sık okunan analiz sonuçları `analysis_cache` tablosunda önbelleğe alınır, sınav verisi değişince geçersiz kılınır.
- Her yanıt tutarlı formatta: `{ "success": true, "data": {...}, "meta": {...} }` / hata için `{ "success": false, "error": { "code": "...", "message": "..." } }`.

---

## 11. FRONTEND YAPISI

```
frontend/src/
├─ api/            (axios örneği, interceptor'lar, endpoint modülleri)
├─ stores/         (auth, exam, upload, ui)
├─ router/         (guard'lar, role meta)
├─ views/          (Dashboard, Exams, ExamDetail, UploadWizard, ReviewResults,
│                   QuestionAnalysis, StudentAnalysis, ClassAnalysis, Students,
│                   Templates, SmsCenter, Reports, Settings, PublicResult)
├─ components/     (charts/, tables/, forms/, omr/, layout/, ui/)
├─ workers/        (omr.worker.js, pdf.worker.js)
├─ omr/            (engine.js, templateParser.js, quality.js)
├─ composables/    (useCamera, useOmr, useToast, useDebounce, useOfflineQueue)
├─ i18n/           (tr.json)
└─ assets/
```

UI beklentileri:
- Tailwind ile tutarlı bir tasarım sistemi (renk paleti, bileşen varyantları), **mobil öncelikli** (mobile-first).
- Büyük tablolarda **sanal kaydırma**, sunucu taraflı sayfalama, sıralama ve filtreleme.
- Yükleme, boş durum ve hata durumları için iskelet (skeleton) ve açıklayıcı mesajlar.
- Sihirbaz (wizard) akışı: **Sınav Bilgisi → Cevap Anahtarı → Form Yükle → Doğrula → Analiz → Paylaş**.
- Grafiklerde erişilebilir renk paleti, tooltip, PNG olarak indirme.

---

## 12. GÜVENLİK VE KVKK (PAZARLIKSIZ)

- Parola: `password_hash` (Argon2id/bcrypt), parola sıfırlama akışı, hesap kilitleme.
- Tüm girdiler sunucuda doğrulanır; çıktılar kaçışlanır (XSS), CSRF koruması, CORS beyaz liste.
- Dosya yükleme: MIME ve uzantı doğrulama, **magic byte** kontrolü, boyut limiti, rastgele dosya adı, yükleme klasörü web kökü **dışında**; dosyalar yetkili endpoint üzerinden sunulur.
- Rate limiting: giriş, SMS gönderimi ve public link uç noktaları.
- Public sonuç linkleri: hash'li token, süre/görüntüleme limiti, brute-force engeli, `noindex` meta etiketi.
- Çok kiracılı izolasyon: her sorguda `school_id` zorunlu (Repository katmanında merkezi olarak uygulanır).
- Hassas veriler (telefon) için maskeleme ve gerektiğinde şifreli saklama.
- Denetim kaydı, KVKK aydınlatma metni onayı, veri silme/anonimleştirme, saklama süresi politikası.
- `.env` ile yapılandırma; sırlar repoya girmez. Hata ayrıntıları üretimde kullanıcıya gösterilmez.
- HTTPS zorunlu (kamera erişimi için de gereklidir); güvenlik başlıkları (CSP, HSTS, X-Frame-Options).

---

## 13. PERFORMANS VE KALİTE

- 500 öğrencilik bir sınav yüklemesi tarayıcıyı dondurmadan tamamlanmalı (Worker + kuyruk + ilerleme).
- Analiz uç noktaları 500 öğrenci × 100 soru için **< 2 saniye** yanıt vermeli (indeks + önbellek).
- OpenCV.js yalnızca gerektiğinde **lazy-load** edilir ve service worker ile önbelleğe alınır.
- Backend için **PHPUnit** testleri (özellikle ScoringService ve AnalysisService), frontend için **Vitest** (OMR yardımcı fonksiyonları, store'lar).
- OMR için **test görsel seti** ve doğruluk raporu (hedef: iyi koşullarda ≥ %99 baloncuk doğruluğu).
- ESLint + Prettier, PSR-12 (PHP-CS-Fixer).
- README, kurulum rehberi, `.env.example`, API dokümantasyonu (OpenAPI/Swagger dosyası).

---

## 14. FAZLAR (SIRAYLA UYGULANACAK)

**Faz 0 – Plan:** Bu belgeyi analiz et; mimari, klasör yapısı, paket listesi ve riskleri içeren Implementation Plan'ı üret. Onay iste.

**Faz 1 – Temel Altyapı:** Repo yapısı, Vite+Vue+Tailwind kurulumu, PHP front controller, Medoo bağlantısı, migration'lar, seed verisi, kimlik doğrulama, RBAC, çok kiracılı yapı, temel layout.

**Faz 2 – Kayıt Yönetimi:** Okul/sınıf/öğrenci/öğretmen/ders CRUD, Excel ile toplu içe aktarma, eğitim yılı.

**Faz 3 – Sınav ve Cevap Anahtarı:** Sınav sihirbazı, kitapçık türleri, cevap anahtarı girişi (elle/yapıştır/Excel), soru-kazanım eşleştirme.

**Faz 4 – OMR Motoru:** Şablon sistemi + standart form PDF üretici, OpenCV.js Worker, PDF/JPG işleme, kalite kontrol, doğrulama ekranı, kamera ile tarama, test görsel seti.

**Faz 5 – Puanlama ve Analiz:** ScoringService, soru/öğrenci/sınıf/öğretmen analizleri, grafikler, kalite raporu, yeniden hesaplama, önbellek.

**Faz 6 – Paylaşım:** Share link servisi, public sonuç sayfası, SMS merkezi, kuyruk/cron, SMS logları, e-posta, QR.

**Faz 7 – Raporlar:** PDF karne (tekli/toplu), Excel çıktıları, yazdırma çıktıları.

**Faz 8 – PWA ve Çevrimdışı:** Manifest, service worker, çevrimdışı okuma kuyruğu, Web Push.

**Faz 9 – Sağlamlaştırma:** Güvenlik taraması, performans optimizasyonu, testler, KVKK araçları, yedekleme, dokümantasyon, yayınlama (deploy) rehberi.

---

## 15. AGENT ÇALIŞMA KURALLARI

1. Her faz başında kısa bir **görev listesi (task list)** oluştur, bitince işaretle.
2. Her faz sonunda **çalıştır, test et ve kısa bir özet** ver (yapılanlar, bilinen sorunlar, sonraki adım).
3. Belirsiz bir noktada varsayım yapıp **plan dosyasına yaz**; kritik kararlarda (örn. JWT mi session mı) seçeneklerin artı/eksilerini belirt.
4. Gerçek kişisel veri kullanma; seed ve test verisi **tamamen sahte** olmalı.
5. Tüm geliştirme **yerel XAMPP/Laragon ortamında** (PHP 8.2, MySQL) çalışacak şekilde kurgulanmalı; kurulum adımları README'de olmalı.
6. Mevcut kodu gereksiz yere yeniden yazma; küçük, geri alınabilir değişiklikler yap.
7. Kullanıcıya görünen tüm metinler Türkçe, hata mesajları anlaşılır ve yönlendirici olmalı.
8. Tarayıcı testinde: kamera akışı, PDF yükleme, doğrulama ekranı ve public sonuç sayfası **görsel olarak doğrulanmalı** (ekran görüntüsü artifact'i).

---

## 16. KABUL KRİTERLERİ (ÖZET)

- [ ] Öğretmen bir sınav oluşturup cevap anahtarı girebiliyor.
- [ ] Çoklu JPG/PDF yüklenip formlar otomatik okunuyor; belirsiz işaretler düzeltilebiliyor.
- [ ] Soru bazlı analiz (şık dağılımı, güçlük, ayırt edicilik, çeldirici, şube karşılaştırma) çalışıyor.
- [ ] Öğrenci kendi hesabıyla soru soru karnesini ve gelişim grafiğini görüyor.
- [ ] Sınıf/okul/öğretmen analiz ekranları ve kalite raporu (KR-20) hazır.
- [ ] SMS ile gönderilen link, girişsiz ve mobil uyumlu sonuç sayfasını açıyor; süre/limit kontrolleri çalışıyor.
- [ ] PDF karne ve Excel dışa aktarma çalışıyor.
- [ ] PWA olarak telefona yüklenebiliyor, kamera ile form taranabiliyor.
- [ ] Yetki kontrolleri hem frontend hem backend'de uygulanıyor; okullar birbirinin verisini göremiyor.
- [ ] KVKK araçları, denetim kaydı ve güvenlik önlemleri devrede.
- [ ] README, `.env.example`, migration/seed ve test dosyaları teslim edildi.

---

**Başla:** Önce Faz 0'ı tamamla ve Implementation Plan'ı sun.
