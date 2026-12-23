---
dosya: yardim/raporlar.md
menu: Raporlar
rota: /reports
roller: school_admin, teacher
anahtar_kelimeler: rapor, pdf karne, toplu zip, excel indir, sınıf sonuç listesi, birleşik karne, çoklu sınav, gelişim raporu, yazdır, dışa aktar
---

# Raporlar ve Dışa Aktarma (`/reports`)

## 1. Özet ve Ne İşe Yarar?
**Raporlar** sayfası, tamamlanan sınavlara ait analizleri **Excel, tekli/toplu QR kodlu PDF karne (ZIP), yazdırılabilir sınıf sonuç listesi** ve **çoklu sınav birleşik gelişim raporu** biçimlerinde dışa aktarmanızı sağlar.

---

## 2. Kimler Erişebilir?
- **Okul Müdürü (`school_admin`)** ve **Öğretmen (`teacher`)** raporlar sayfasına erişebilir.
- *(Öğrenci ve veliler kendi bireysel PDF karnelerini **Sınavlar → Detaylı Karne** ekranındaki **PDF Karne İndir** butonundan indirirler.)*

---

## 3. Tekli Sınav Dışa Aktarma Paketleri

Üstteki **Sınav Seçin** açılır listesinden ilgili sınavı seçtikten sonra 3 hazır dışa aktarma paketini indirebilirsiniz:

### A. Excel Analiz Paketi (`.xlsx`)
- **İçeriği (3 Sekmeli Çalışma Kitabı):**
  1. **Ham Sonuçlar:** Öğrenci no, ad-soyad, şube, kitapçık, ders bazlı doğru/yanlış/boş/net, toplam puan, okul ve şube sıralaması.
  2. **Soru Analizi:** Her soru için ders bazlı soru numarası, genel soru numarası, MEB/ÖSYM kazanım kodu, doğru şık, doğru yapılma yüzdesi, güçlük (`p`), ayırt edicilik (`D`) ve şık dağılımları.
  3. **Şube Karşılaştırma & KR-20:** Şube ortalamaları, standart sapmalar ve sınav güvenirlik metrikleri.
- **Kullanımı:** **Excel İndir** butonuna tıklayın; dosya doğrudan bilgisayarınıza iner.

### B. Toplu PDF Karneler (`.zip`)
- Sınava giren **her öğrenci için ayrı bir PDF karne** üretilir ve tek bir `.zip` arşivi olarak indirilir.
- Her PDF karnede okul marka rengi/başlığı, öğrencinin ders netleri, sıralaması, soru bazlı yanıtları, zayıf kazanımları, otomatik rehberlik yorumu ve online sonuç sayfasına giden **QR kod** bulunur.
- **Kullanımı:** **Toplu ZIP İndir** butonuna tıklayın.

### C. Sınıf Sonuç Listesi (`.pdf`)
- Okul panosu, idare dosyası veya öğretmenler odası için yazdırmaya uygun, puan sırasına göre düzenlenmiş toplu okul/şube sonuç çizelgesini PDF olarak indirir.
- **Kullanımı:** **Sonuç Listesi PDF İndir** butonuna tıklayın.

---

## 4. Çoklu Sınav Birleşik Karne & Gelişim Raporu

Birden fazla deneme sınavının (ör. *1. TYT*, *2. TYT*, *3. TYT*) sonuçlarını tek tabloda karşılaştırmak ve öğrencilerin kümülatif ortalamasını görmek için:

1. Sayfanın altındaki **Çoklu Sınav Birleşik Karne & Gelişim Raporu** bölümünde karşılaştırmak istediğiniz **en az 2 sınavın** üzerine tıklayarak seçin.
2. **Birleşik Rapor Üret** butonuna tıklayın.
3. Öğrencilerin seçili tüm sınavlardaki puanları, katıldığı sınav sayısı ve genel ortalaması sıralı tablo halinde listelenir.
4. **Yazdır** butonuna tıklayarak raporu doğrudan yazıcıdan çıkarabilir veya PDF olarak kaydedebilirsiniz.

---

## 5. Sık Sorulan Sorular

- **Soru: "Rapor oluşturulamadı (sonuç olmayabilir)" uyarısı alıyorum.**
  - Seçtiğiniz sınavda henüz onaylanmış öğrenci sonucu bulunmuyor olabilir. İlgili sınavın **3. Form Yükle** ve **4. Doğrula** adımlarını tamamlayıp sonuçları kaydettiğinizden emin olun.
- **Soru: Sadece tek bir öğrencinin PDF karnesini nereden indirebilirim?**
  - **Sınavlar → 5. Analiz → Öğrenci Karnesi** ekranına girip sağ üstteki **PDF Karne İndir** butonunu kullanabilirsiniz.
- **Soru: Kişiye özel optik cevap kağıdı (boş/kodlu) PDF nereden indirilir?**
  - Bu raporlar sayfasından değil, **Sınavlar → 1. Sınav Bilgisi** sekmesindeki **Kişiye Özel Optik Formlar PDF** butonundan indirilir.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Sınavlar (Analiz ve Bireysel Karne)](./sinavlar.md)
- [SMS ve Paylaşım](./sms-ve-paylasim.md)
