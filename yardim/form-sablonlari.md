---
dosya: yardim/form-sablonlari.md
menu: Form Şablonları
rota: /templates
roller: super_admin, school_admin, teacher
anahtar_kelimeler: form şablonu, optik form, lgs şablon, tyt şablon, ayt şablon, kpss şablon, 4 şıklı, 5 şıklı, 100 soru, görsel şablon editörü, sürükle bırak, boyutlandır, pdf indir, okula özel şablon, sistem şablonu
---

# Form Şablonları (`/templates`)

## 1. Özet ve Ne İşe Yarar?
**Form Şablonları** modülü, sınavlarda kullanılacak yazdırılabilir A4 optik cevap formlarını yönetir. Sistemde Türkiye'deki tüm ana sınav formatlarına hazır **Genel Sistem Şablonları** bulunur; ayrıca kurumlar kendi özel optik formlarını **Görsel Şablon Editörü** ile çizebilirler.

---

## 2. Kimler Ne Yapabilir? (Yetki Kuralları)

- **Süper Admin (`super_admin`):**
  - Oluşturduğu şablonlar **Genel Sistem Şablonu** olur ve **tüm okullar** tarafından görülüp kullanılabilir.
  - Sistem şablonlarını yalnızca Süper Admin silebilir.
- **Okul Müdürü (`school_admin`):**
  - Tüm Genel Sistem Şablonlarını görüntüler, PDF indirir ve sınavlarında kullanır; ancak **sistem şablonlarını silemez**.
  - **Özel Şablon Çiz** ile kendi okuluna özel şablonlar oluşturabilir ve silebilir. **Okula özel şablonları diğer okullar kesinlikle göremez.**
- **Öğretmen (`teacher`):**
  - Sistem şablonlarını ve kendi okulunun özel şablonlarını görüntüler, yazdırılabilir PDF indirebilir ve şablonla yeni sınav başlatabilir (şablon ekleme/silme yapamaz).

---

## 3. Hazır Genel Sistem Şablonları

Kategori filtrelerinden (**Tümü**, **LGS**, **TYT**, **AYT**, **KPSS**, **Standart / Özel**) şablonları hızla süzebilirsiniz:

| Şablon Adı | Kodu | Soru Sayısı | Şık | Düzen / Ders Blokları |
| :--- | :--- | :---: | :---: | :--- |
| **LGS Standart Optik Formu** | `lgs-90q-v1` | 90 | 4 (`A–D`) | Türkçe (1–20), İnkılap Tarihi (1–10), Din Kültürü (1–10), Yabancı Dil (1–10), Matematik (1–20), Fen Bilimleri (1–20) |
| **TYT Standart Optik Formu** | `tyt-120q-v1` | 120 | 5 (`A–E`) | Türkçe (1–40), Sosyal Bilimler (1–20), Temel Matematik (1–40), Fen Bilimleri (1–20) |
| **AYT Standart Optik Formu** | `ayt-160q-v1` | 160 | 5 (`A–E`) | Edebiyat–Sosyal 1 (1–40), Sosyal Bilimler 2 (1–40), Matematik (1–40), Fen Bilimleri (1–40) |
| **KPSS Standart Optik Formu** | `kpss-120q-v1` | 120 | 5 (`A–E`) | Türkçe GY (1–30), Matematik GY (1–30), Tarih GK (1–27), Coğrafya GK (1–18), Vatandaşlık (1–9), Güncel Bilgiler (1–6) |
| **Standart 100 Soru Formu (A4)** | `std-100q-v1` | 100 | 5 (`A–E`) | 4 blok × 25 soru (`1–25`, `26–50`, `51–75`, `76–100`) |
| **Standart 100 Soru Formu (A4 · 4 Şıklı)** | `std-100q-4opt-v1` | 100 | 4 (`A–D`) | 4 blok × 25 soru (`1–25`, `26–50`, `51–75`, `76–100`) |

> **Önemli Not:** Ders bazlı şablonlarda (LGS, TYT, AYT, KPSS) her dersin soru numarası **1'den başlar** ve tüm formlarda 8 haneli **Öğrenci Numarası**, `A–D` **Kitapçık Türü**, 4 köşe siyah hizalama işareti ve sol kenar yön algılama çizgileri bulunur.

### Kart Üzerindeki İşlemler
- **PDF İndir:** Şablonun milimetrik hassasiyetle üretilmiş, baskıya hazır A4 PDF dosyasını indirir.
- **Bu Şablonla Sınav Oluştur:** Doğrudan **Yeni Sınav Sihirbazı**'nı o şablon ve sınav türü ön-seçili olarak açar.
- **Sil:** Yalnızca silme yetkiniz olan şablonlarda görünür ve onay penceresi açar.

---

## 4. Görsel Şablon Editörü (Özel Şablon Çizme)

Sağ üstteki **Özel Şablon Çiz** butonuna tıklayarak kendi özel optik formunuzu (ör. 40 soruluk yazılı, 60 soruluk tarama veya matbaadan basılmış dış bir formun koordinat haritası) oluşturabilirsiniz:

1. **Temel Bilgiler:** Şablon Adı, benzersiz Şablon Kodu ve Sınav Türü (`LGS`, `TYT`, `AYT`, `KPSS`, `Özel`) alanlarını doldurun.
2. **Örnek Form Görseli (İsteğe Bağlı):** Dışarıdan basılı bir optik formunuz varsa **Örnek Form Görseli Yükle** ile A4 tuvalinin arkasına referans görsel koyabilirsiniz.
3. **Çizim Aracı Seçimi:**
   - **Öğrenci No Bloğu** (8 hane × 0–9)
   - **Kitapçık Bloğu** (`A–D`)
   - **Cevap Bloğu** (soru ve şık satırları)
4. **Çizme, Taşıma ve Boyutlandırma:**
   - **Yeni blok çizmek:** Tuvalde boş bir alana tıklayıp sürükleyin.
   - **Konum taşıma:** Çizilmiş herhangi bir bloğun gövdesine tıklayıp istediğiniz yere sürükleyin.
   - **Boyutlandırma:** Bloğu seçtiğinizde çevresinde beliren **8 kenar/köşe tutamacından** sürükleyerek enini ve boyunu ayarlayın.
   - **Klavye ile hassas hizalama:** Seçili blokta **Ok Tuşları** bloğu `1 mm`, **Shift + Ok Tuşları** ise `5 mm` kaydırır; `Delete` / `Backspace` seçili bloğu siler.
   - **Milimetre (mm) Özellik Paneli:** Sağ panelden seçili bloğun başlığını, `X`, `Y`, `Genişlik`, `Yükseklik` değerlerini doğrudan milimetre olarak girebilirsiniz.
5. **Şıklar ve Eşik Değerleri:** Şıkları (ör. `A,B,C,D` veya `A,B,C,D,E`), blok başına soru sayısını ve OMR okuma eşiklerini ayarlayın, ardından **Şablonu Kaydet** butonuna tıklayın.

---

## 5. Sık Sorulan Sorular

- **Soru: Sistem şablonlarında neden Sil butonu görünmüyor?**
  - `LGS`, `TYT`, `AYT`, `KPSS` ve Standart şablonlar tüm okulların ortak kullandığı sistem şablonlarıdır; yalnızca Süper Admin tarafından silinebilir. Okul yöneticileri kendi oluşturdukları özel şablonları silebilirler.
- **Soru: Oluşturduğumuz özel şablonu başka okullar görebilir mi?**
  - Hayır. Okul yöneticisinin oluşturduğu şablonlar yalnızca kendi okuluna özeldir ve diğer okullardan tamamen izoledir.
- **Soru: Kişiye özel (öğrenci adı yazılı) optik form PDF nereden alınır?**
  - Kişiye özel öğrenci formları şablonlar sayfasından değil, **Sınavlar → Sınav Bilgisi** sekmesindeki **Kişiye Özel Optik Formlar PDF** butonundan alınır. Bakınız: [Sınavlar](./sinavlar.md).

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Sınavlar (Kişiye Özel Form PDF ve OMR Tarama)](./sinavlar.md)
- [Kazanımlar](./kazanimlar.md)
