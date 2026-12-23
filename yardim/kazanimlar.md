---
dosya: yardim/kazanimlar.md
menu: Kazanımlar
rota: /outcomes
roller: super_admin, school_admin, teacher
anahtar_kelimeler: kazanım, meb kazanım, ösym, müfredat, sabit veri, lgs kazanım, tyt kazanım, ayt kazanım, kpss kazanım, ünite, ders, konu analizi, neden silinmiyor
---

# Kazanımlar — Sabit Müfredat Kataloğu (`/outcomes`)

## 1. Özet ve Ne İşe Yarar?
**Kazanımlar** sayfası, güncel MEB (Talim ve Terbiye Kurulu Başkanlığı) ve ÖSYM sınav kapsamlarına göre hazırlanmış **sabit (salt okunur) müfredat kazanım kataloğunu** sunar. Tüm okullar ve öğretmenler aynı standart kazanım kodlarını kullanır; böylece sınav cevap anahtarlarında ve kazanım başarı analizlerinde tam tutarlılık sağlanır.

---

## 2. Kimler Erişebilir?
- **Süper Admin (`super_admin`)**, **Okul Müdürü (`school_admin`)** ve **Öğretmen (`teacher`)** kataloğu görüntüleyebilir ve arama yapabilir.
- Kazanımlar **Sabit Müfredat Verisi** olduğu için ekleme, düzenleme, silme veya Excel ile değiştirme yapılamaz.

---

## 3. Ana Başlıklar ve Güncel Müfredat Kapsamı (Toplam 358 Kazanım)

Sayfanın üstünde **4 ana sınav başlığı** kartlar halinde yer alır:

| Ana Başlık | Kapsam | Ders Sayısı | Kazanım Sayısı | Örnek Kodlar |
| :--- | :--- | :---: | :---: | :--- |
| **LGS** | 8. Sınıf MEB (Türkçe, Matematik, Fen Bilimleri, T.C. İnkılap Tarihi ve Atatürkçülük, Din Kültürü ve Ahlak Bilgisi, İngilizce) | 6 | 86 | `LGS.TR.01`, `LGS.MAT.02`, `LGS.FEN.03` |
| **TYT** | YKS 1. Oturum (Türkçe, Temel Matematik, Geometri, Fizik, Kimya, Biyoloji, Tarih, Coğrafya, Felsefe, Din Kültürü) | 10 | 103 | `TYT.TR.03`, `TYT.MAT.10`, `TYT.FIZ.04` |
| **AYT** | YKS 2. Oturum (Matematik, Geometri, Fizik, Kimya, Biyoloji, Türk Dili ve Edebiyatı, Tarih, Coğrafya, Felsefe Grubu, Din Kültürü) | 10 | 108 | `AYT.MAT.09`, `AYT.KIM.06`, `AYT.EDE.05` |
| **KPSS** | Genel Yetenek – Genel Kültür (Türkçe, Matematik ve Geometri, Tarih, Coğrafya, Vatandaşlık Bilgisi, Güncel Bilgiler) | 6 | 61 | `KPSS.TR.05`, `KPSS.TAR.08`, `KPSS.VAT.04` |

---

## 4. Sayfanın Kullanımı

1. **Sınav Türü Seçimi:** Üstteki **LGS**, **TYT**, **AYT** veya **KPSS** kartlarından birine tıklayın.
2. **Ders Filtreleme:** Sol sütundaki ders listesinden **Tüm Dersler** veya belirli bir dersi (ör. *Matematik*, *Fen Bilimleri*, *Vatandaşlık Bilgisi*) seçin; her dersin yanında kaç kazanım içerdiği gösterilir.
3. **Anlık Arama:** Arama kutusuna kazanım kodu (ör. `AYT.MAT.10`), ünite adı (ör. `Türev`, `Kader İnancı`) veya açıklama kelimesi yazarak sonuçları anında daraltabilirsiniz.
4. **Ünite ve Kazanım Görünümü:** Sağ panelde kazanımlar **Ders → Ünite / Konu → Kazanım Kodu, Sınıf Düzeyi ve Kazanım Açıklaması** hiyerarşisiyle okunaklı biçimde listelenir.

---

## 5. Kazanımların Sınav ve Analizlerde Kullanımı

1. **Cevap Anahtarı Eşleştirme:** Bir sınavın **2. Cevap Anahtarı** ekranında her sorunun yanındaki **MEB Kazanım** seçicisinden ilgili kazanımı seçebilirsiniz. Sınavın türü (`LGS`, `TYT`, `AYT`, `KPSS`) ne ise o sınav türüne ait kazanımlar ders başlıklarına göre gruplanarak otomatik önüne gelir.
2. **Excel Cevap Anahtarı ile Eşleştirme:** Cevap anahtarını Excel ile yüklerken `kazanim_kodu` sütununa doğrudan buradaki kodları (ör. `LGS.MAT.05`, `TYT.TR.03`) yazabilirsiniz.
3. **Kazanım Analizleri:**
   - **Sınıf & Kalite Analizi:** Okul genelinde `%55` altında kalınan zayıf kazanımlar **"Tekrar Edilmesi Gereken Konular"** olarak otomatik listelenir.
   - **Öğrenci Karnesi:** Öğrencinin `%70` altında başarı gösterdiği kazanımlar **Zayıf Kazanımlar** bölümünde ve PDF karnesinde gösterilir.

---

## 6. Sık Sorulan Sorular

- **Soru: Neden kazanım ekleme, düzenleme, silme veya Excel içe aktarma butonu yok?**
  - Kazanımlar güncel MEB/ÖSYM müfredatına göre hazırlanmış **sabit sistem verisidir**. Tüm okullarda standart ve hatasız analiz üretebilmek için salt okunur olarak sunulur.
- **Soru: Genel Deneme veya Yazılı Sınav oluşturduğumda hangi kazanımları seçebilirim?**
  - Sınav türü `LGS`, `TYT`, `AYT` veya `KPSS` dışında (`deneme`, `yazili`, `quiz`, `ozel`) seçildiyse cevap anahtarındaki kazanım seçicisinde tüm 4 sınav türünün kazanımları `Sınav Türü · Ders` başlıkları altında birlikte listelenir.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Sınavlar (Cevap Anahtarı ve Kazanım Analizi)](./sinavlar.md)
- [Form Şablonları](./form-sablonlari.md)
