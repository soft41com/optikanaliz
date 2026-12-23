---
dosya: yardim/sms-ve-paylasim.md
menu: SMS ve Paylaşım
rota: /sms, /exams/:id/share, /s/:code
roller: school_admin, teacher
anahtar_kelimeler: sms, netgsm, vatansms, iletimerkezi, verimor, sms ayarları, api anahtarı, başlık, gönderici adı, paylaşım linki, qr kod, veli sonuç linki, toplu sms, sms kuyruğu, sms kayıtları, e-posta gönder, doğum yılı doğrulama
---

# SMS ve Sonuç Paylaşımı (`/sms` ve `/exams/:id/share`)

## 1. Özet ve Ne İşe Yarar?
**SMS ve Paylaşım** modülü, sınav sonuçlarını velilere ve öğrencilere **güvenli internet bağlantısı (link), QR kod, toplu SMS veya e-posta** aracılığıyla ulaştırmanızı sağlar.

Her okul **kendi SMS aboneliğini** (Netgsm, VatanSMS, İleti Merkezi veya Verimor) uygulamaya bağlayarak doğrudan kendi hesabından SMS gönderir; platformda ayrıca bir SMS kotası sınırı yoktur.

---

## 2. Kimler Erişebilir?
- **Okul Müdürü (`school_admin`):** Sol menüdeki **SMS ve Paylaşım** (`/sms`) sayfasının tüm sekmelerine (`Paylaşım & SMS Gönder`, `SMS Kayıtları`, `SMS Sağlayıcı Ayarları`) tam erişir.
- **Öğretmen (`teacher`):** Sınav içindeki **6. Paylaş** (`/exams/:id/share`) sekmesinden paylaşım linki üretip gönderim yapabilir; okulun SMS API kimlik bilgilerini yalnızca Okul Müdürü düzenler.

---

## 3. Okula Özel SMS Sağlayıcı Ayarları (Kurulum)

**SMS ve Paylaşım → SMS Sağlayıcı Ayarları** (veya **Ayarlar → SMS Sağlayıcı Ayarları**) sekmesinden okulunuzun kendi SMS hesabını tanımlayabilirsiniz:

### Desteklenen SMS Firmaları ve Gerekli Bilgiler
1. **Netgsm (REST v2):**
   - Kullanıcı Kodu (Usercode / 850'li numara veya abone no)
   - Şifre / API Parolası
   - Onaylı Gönderici Başlığı (MsgHeader)
2. **VatanSMS (API v1):**
   - API ID
   - API Key
   - Onaylı Gönderici Adı (Sender)
   - Mesaj Türü (`normal` / `turkce`)
3. **İleti Merkezi (API v1):**
   - API Key (Public Key)
   - API Hash (Secret / Hash)
   - Onaylı Gönderici Başlığı (Sender)
4. **Verimor (SMS API v2):**
   - Kullanıcı Adı (90850... / kullanıcı kodu)
   - Şifre
   - Onaylı Gönderici Başlığı (Source Addr)
5. **Test / Simülasyon (`mock`):** Gerçek SMS harcamadan sistem akışını denemek için kullanılır.

### Güvenlik ve Test
- Girdiğiniz tüm API şifreleri ve anahtarları veritabanında **AES-256-GCM** şifrelemesiyle saklanır; ekrana tekrar getirildiğinde maskelenerek (`••••`) gösterilir.
- Ayarları kaydettikten sonra **Test SMS Gönder / Bağlantıyı Test Et** butonuyla kendi telefonunuza tek bir deneme mesajı göndererek yapılandırmanızın çalıştığını doğrulayabilirsiniz.

---

## 4. Güvenli Sonuç Paylaşım Linkleri ve QR Kod Üretme

1. Üstteki seçiciden paylaşmak istediğiniz **Sınavı** seçin.
2. **Paylaşım Link Ayarları:**
   - **Geçerlilik Süresi (Gün):** Linkin kaç gün aktif kalacağı (varsayılan: `14` gün).
   - **Maksimum Görüntüleme:** Bir linkin en fazla kaç kez açılabileceği (varsayılan: `50`).
   - **Doğrulama Modu:**
     - `Yok (Doğrudan Açılır)` — linke tıklayan doğrudan karneyi görür.
     - `Öğrenci No` veya `Doğum Yılı` — veli linki açtığında öğrencinin numarasını veya doğum yılını girerek kimliğini doğrular (`/s/:code`).
   - **Sınavı Yayına Al:** İşaretliyse sınav durumu otomatik `Yayında` olur.
3. **Paylaşım Linklerini Üret** butonuna tıkladığınızda sınava giren her öğrenci için benzersiz, tahmin edilemez güvenli bir bağlantı üretilir.
4. Listedeki her öğrenci satırında:
   - **Kopyala** ile linki panoya kopyalayabilir (ör. WhatsApp'tan göndermek için),
   - **QR Kod** butonuna tıklayarak öğrencinin QR kodunu görüntüleyip indirebilirsiniz.

---

## 5. Toplu SMS Önizleme ve Gönderme

1. **Alıcı Hedefi:** `Veli` (1. veli telefonu), `Öğrenci` veya `Her İkisi` seçeneğini belirleyin.
2. **Mesaj Şablonu:** Aşağıdaki dinamik değişkenleri kullanabilirsiniz:
   - `{ad}` — Öğrencinin adı
   - `{soyad}` — Öğrencinin soyadı
   - `{sinav}` — Sınav adı
   - `{puan}` — Öğrencinin puanı
   - `{net}` — Öğrencinin toplam neti
   - `{link}` — Öğrencinin benzersiz sonuç linki
   - *Örnek:* `Sayin veli, {ad} adli ogrencinin {sinav} sonucu hazir: {link}`
3. **SMS Önizle** butonuna tıklayarak kaç kişiye gideceğini, eksik telefon numaralarını ve örnek mesaj metnini kontrol edin.
4. **SMS Gönder** butonuna tıklayıp onay penceresinde onaylayın. Mesajlar kuyruğa alınır ve seçili SMS sağlayıcınız üzerinden gönderilir.

---

## 6. SMS Gönderim Kayıtları (Loglar)
- **SMS Kayıtları** sekmesinde gönderilen her SMS'in alıcı telefonu, mesaj içeriği, durumu (`Kuyrukta`, `Gönderildi`, `İletildi`, `Hatalı`), sağlayıcı yanıtı ve tarih-saat bilgisi takip edilir.

---

## 7. Veli / Öğrenci Paylaşım Linkini Nasıl Açar? (`/s/:code`)
- Veli veya öğrenci kendisine gelen linke tıkladığında **giriş yapmaya gerek kalmadan** mobil uyumlu sonuç ekranı açılır.
- Eğer doğrulama modu aktifse istenen bilgiyi (doğum yılı veya öğrenci no) girer.
- Doğrulama sonrası sınav puanı, netler, ders bazlı başarı tablosu ve kazanım önerileri ekranda görüntülenir.

---

## 8. Sık Sorulan Sorular

- **Soru: SMS gönderirken "SMS sağlayıcı yapılandırılmadı" hatası alıyorum.**
  - **SMS Sağlayıcı Ayarları** sekmesine giderek kullandığınız firmanın (Netgsm, VatanSMS, İleti Merkezi veya Verimor) bilgilerini girin, **Aktif** yapın ve kaydedin.
- **Soru: Bazı velilere SMS gitmedi, neden?**
  - Öğrencinin kaydında geçerli bir veli telefon numarası (`phone_parent1`) girilmemiş olabilir veya ilgili sınav için henüz paylaşım linki üretilmemiştir. **SMS Önizle** ekranından telefonu eksik öğrencileri görebilirsiniz.
- **Soru: SMS kredimiz nereden takip edilir?**
  - SMS gönderimi doğrudan okulunuzun kendi SMS firması aboneliği üzerinden yapıldığından bakiye ve kontör yönetimi ilgili SMS firmasının kendi panelinden (ve destekleyen sağlayıcılarda ayarlar ekranındaki bakiye sorgulama alanından) takip edilir.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Sınavlar (6. Adım Paylaşım)](./sinavlar.md)
- [Öğrenciler (Veli Telefonları)](./ogrenciler.md)
- [Ayarlar](./ayarlar.md)
