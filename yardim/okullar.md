---
dosya: yardim/okullar.md
menu: Okullar
rota: /schools
roller: super_admin
anahtar_kelimeler: okul, okul ekle, lisans, lisans süresi, lisans uzat, müdür ekle, müdür olarak giriş, impersonation, süper admin, okul aktif pasif
---

# Okullar ve Lisans Yönetimi (`/schools`)

## 1. Özet ve Ne İşe Yarar?
**Okullar** modülü yalnızca **Süper Admin (`super_admin`)** rolüne özeldir. Sisteme yeni okullar eklemek, okulların lisans başlangıç/bitiş tarihlerini yönetmek, okullara müdür atamak ve mevcut müdür oturumlarını kesmeden destek amaçlı okul paneline geçiş yapmak için kullanılır.

> **Önemli Bilgi:** SMS gönderimi her okulun kendi SMS sağlayıcı aboneliği üzerinden yapıldığı için okul tanımlama ve düzenleme ekranlarında **SMS kotası** alanı bulunmaz.

---

## 2. Yeni Okul ve İlk Müdür Oluşturma

1. Sol menüden **Okullar** (`/schools`) sayfasına girin.
2. **Yeni Okul Ekle** formunda şu bilgileri doldurun:
   - **Okul Adı** ve **Şehir**
   - **Lisans Planı** (`standard`, `pro`, `enterprise` vb.)
   - **Lisans Başlangıç Tarihi** ve **Lisans Bitiş Tarihi**
   - **Marka Rengi** (okul karnelerinde ve temada kullanılacak ana renk)
   - **İlk Müdür Bilgileri (İsteğe Bağlı):** Müdür Adı, Soyadı, **Telefon Numarası** *(giriş için)*, isteğe bağlı E-posta ve Şifre.
3. **Okul Oluştur** butonuna tıkladığınızda okul, başlangıç eğitim yılı ve girildiyse müdür hesabı otomatik oluşturulur.

---

## 3. Lisans Süresi Yönetimi ve Durum Rozetleri

Okul listesinde her okulun lisans durumu renkli rozetle takip edilir:
- **Aktif (Yeşil):** Lisans geçerli ve kalan gün sayısı görünür.
- **Yakında Doluyor (Sarı):** Lisans bitişine az gün kalmıştır.
- **Lisans Süresi Doldu (Kırmızı):** Bitiş tarihi geçmiştir; bu okuldaki kullanıcılar lisans yenilenene kadar giriş yapamaz.
- **Başlangıç Bekliyor (Mavi):** Başlangıç tarihi ileri bir tarihtedir.
- **Pasif (Gri):** Okul manuel olarak pasife alınmıştır.

### Lisans Uzatma veya Okul Düzenleme
1. İlgili okulun satırındaki **Düzenle** butonuna tıklayın.
2. Okul adı, şehir, lisans planı, başlangıç/bitiş tarihleri ve **Aktif/Pasif** durumunu güncelleyip **Kaydet** deyin.

---

## 4. Okula Ek Müdür Ekleme
1. Okul satırındaki **Müdür Ekle** butonuna tıklayın.
2. Yeni müdürün Ad, Soyad, **Telefon Numarası**, isteğe bağlı E-posta ve Şifre bilgilerini girip kaydedin.

---

## 5. "Müdür Olarak Giriş" (Eşzamanlı Güvenli Geçiş)

Bir okula teknik destek vermek, sınav veya ayar kontrolü yapmak için okul müdürünün şifresini istemeden doğrudan o okulun paneline geçebilirsiniz:

1. Okul kartında veya satırında **Müdür Olarak Giriş** butonuna tıklayın.
2. **Eşzamanlı Oturum Güvenliği:** Okul müdürü o anda kendi bilgisayarında veya telefonunda aktif olarak çalışıyorsa **oturumu kesinlikle sonlanmaz**. İki oturum birbirinden bağımsız çalışır.
3. Okul içindeki tüm menüleri (Sınavlar, Öğrenciler, Sınıflar, SMS, Raporlar, Ayarlar) müdür yetkisiyle kullanabilirsiniz.
4. İşiniz bittiğinde üstteki geçiş çubuğundaki **Süper Admin Oturumuna Dön** butonuna tıklayarak kendi oturumunuza geri dönün.

---

## 6. Sık Sorulan Sorular

- **Soru: Bir okulun lisans süresi dolduğunda verileri silinir mi?**
  - Hayır, hiçbir veri silinmez. Yalnızca o okul kullanıcılarının oturum açması durdurulur. Lisans bitiş tarihini ileri bir tarihe güncellediğiniz anda okul kullanıcıları kaldıkları yerden devam edebilirler.
- **Soru: Müdür olarak giriş yaptığımda gerçek müdür sistemden atılır mı?**
  - Hayır. Eşzamanlı güvenli geçiş mekanizması müdürün kendi refresh token ve oturumuna dokunmaz.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Giriş ve Oturum Yönetimi](./giris-ve-oturum.md)
- [Form Şablonları (Genel Sistem Şablonları)](./form-sablonlari.md)
- [Kazanımlar (Sabit Katalog)](./kazanimlar.md)
