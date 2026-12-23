---
dosya: yardim/ayarlar.md
menu: Ayarlar
rota: /settings
roller: school_admin
anahtar_kelimeler: ayarlar, okul profili, marka rengi, kvkk metni, eğitim yılı, aktif yıl, sınıf yükseltme, mezuniyet, sms sağlayıcı ayarları, kvkk anonimleştirme, denetim kaydı, audit log, sistem sağlığı, yedekleme, backup
---

# Ayarlar, Eğitim Yılları ve KVKK (`/settings`)

## 1. Özet ve Ne İşe Yarar?
**Ayarlar** sayfası, okul yöneticisinin kurumsal kimlik, eğitim-öğretim yılları, yıl sonu sınıf yükseltme, SMS sağlayıcı yapılandırması, KVKK veri koruma araçları, denetim kayıtları ve sistem yedekleme işlemlerini yönettiği merkezdir.

---

## 2. Kimler Erişebilir?
- Bu sayfaya yalnızca **Okul Müdürü (`school_admin`)** (ve müdür olarak giriş yapan Süper Admin) erişebilir.

---

## 3. Sekme 1 — Okul Marka & KVKK Metni
- **Okul Adı** ve **Şehir** bilgilerini güncelleyin.
- **Ana Marka Rengi:** PDF öğrenci karnelerinde ve okul başlıklarında kullanılan kurumsal rengi seçin.
- **KVKK Aydınlatma Metni:** Öğrenci/veli paylaşım ekranlarında gösterilen 6698 sayılı KVKK bilgilendirme metnini düzenleyip **Kaydet** butonuna tıklayın.

---

## 4. Sekme 2 — Eğitim Yılları & Yükseltme

### Yeni Eğitim Yılı Ekleme ve Aktif Yapma
1. **Eğitim Yılı Adı** (ör. `2026-2027`), **Başlangıç Tarihi** ve **Bitiş Tarihi** alanlarını doldurup **Eğitim Yılı Ekle** butonuna basın.
2. Listeden istediğiniz yılı **Aktif Yap** butonuyla güncel çalışma yılı olarak belirleyin. Yeni açılan sınıflar ve sınavlar aktif eğitim yılına bağlanır.

### Yıl Sonu Otomatik Sınıf Yükseltme
Yeni eğitim yılına geçerken öğrencileri tek tek taşımak yerine toplu sınıf yükseltme yapabilirsiniz:
1. **Kaynak Eğitim Yılı** (eski yıl) ve **Hedef Eğitim Yılı** (yeni yıl) seçin.
2. **Son Sınıf Düzeyi (Mezuniyet Sınırı):** Lise için `12`, ortaokul için `8` girin.
3. **Yükseltmeyi Başlat** butonuna tıklayın ve onay penceresinden onaylayın.
4. **Ne Olur?**
   - Son sınıftaki öğrenciler (ör. 12. sınıflar) mezun durumuna alınır.
   - Diğer tüm öğrenciler (ör. 9-A → 10-A, 10-B → 11-B) hedef eğitim yılında otomatik oluşturulan üst sınıf şubelerine taşınır.
   - Özet bildirimde kaç yeni sınıf açıldığı, kaç öğrencinin yükseltildiği ve kaç öğrencinin mezun edildiği gösterilir.

---

## 5. Sekme 3 — SMS Sağlayıcı Ayarları
- Okulunuzun kendi **Netgsm, VatanSMS, İleti Merkezi veya Verimor** hesabını buradan da (veya **SMS ve Paylaşım** sayfasından) yapılandırabilir ve test SMS'i gönderebilirsiniz. Detaylı kurulum adımları için [SMS ve Paylaşım](./sms-ve-paylasim.md) rehberine bakın.

---

## 6. Sekme 4 — KVKK Veri Araçları
6698 sayılı Kişisel Verilerin Korunması Kanunu kapsamında veri silme/anonimleştirme taleplerini yönetir:
1. Açılır listeden ilgili öğrenciyi seçin ve **Anonimleştir** butonuna tıklayın.
2. Onay penceresinde işlemi onaylayın.
3. **Ne Olur? (Geri Alınamaz):**
   - Öğrencinin ad, soyad ve tüm telefon numaraları kalıcı olarak anonimleştirilir.
   - Öğrenciye ait aktif paylaşım linkleri iptal edilir.
   - Okulun geçmiş genel sınav istatistikleri bozulmadan korunur.
4. Alt tabloda gerçekleştirilen tüm KVKK taleplerinin tarihçesi listelenir.

---

## 7. Sekme 5 — Denetim Kaydı (Audit Log)
- Okulunuzda hangi kullanıcının, hangi tarihte, hangi IP adresinden hangi kritik işlemi yaptığı (sınav oluşturma/silme, cevap anahtarı güncelleme, öğrenci ekleme/silme, toplu PDF üretimi, SMS gönderimi, KVKK anonimleştirme vb.) değiştirilemez kayıt olarak listelenir.

---

## 8. Sekme 6 — Sistem Sağlığı & Yedekleme
- **Sistem Sağlığı:** Veritabanı bağlantısı, depolama alanı ve temel servislerin canlı durumunu gösterir.
- **Yedekleme (Backup):** **Yeni Yedek Oluştur** butonuna tıklayarak okulunuza ait yapılandırılmış veri yedeğini (sınıflar, dersler, öğrenciler, sınavlar vb.) oluşturabilir ve alınan yedeklerin listesini takip edebilirsiniz.

---

## 9. Sık Sorulan Sorular

- **Soru: Yıl sonu sınıf yükseltme yapınca eski yılın sınav sonuçları silinir mi?**
  - Hayır. Eski eğitim yılındaki tüm sınavlar, cevaplar ve karneler arşivde eksiksiz korunur; yalnızca öğrenciler yeni yıldaki üst şubelerine taşınır.
- **Soru: KVKK anonimleştirme işlemi geri alınabilir mi?**
  - Hayır. KVKK gereği kişisel veriler kalıcı olarak temizlenir; bu nedenle işlem öncesi uyarı onay penceresi açılır.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./genel.md)
- [Sınıflar ve Dersler](./siniflar-ve-dersler.md)
- [SMS ve Paylaşım](./sms-ve-paylasim.md)
- [Öğrenciler ve Veliler](./ogrenciler.md)
