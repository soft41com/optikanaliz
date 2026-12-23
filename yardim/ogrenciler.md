---
dosya: yardim/ogrenciler.md
menu: Öğrenciler
rota: /students
roller: school_admin, teacher
anahtar_kelimeler: öğrenci, öğrenci ekle, öğrenci listesi, excel içe aktar, toplu öğrenci, veli ekle, veli bağla, birden fazla çocuk, öğrenci hesabı, telefon numarası, sınıf filtresi, öğrenci sil
---

# Öğrenciler ve Veli Yönetimi (`/students`)

## 1. Özet ve Ne İşe Yarar?
**Öğrenciler** sayfası, okuldaki tüm öğrencilerin kayıtlarını, sınıf bilgilerini, öğrenci giriş hesaplarını ve öğrenciye bağlı veli hesaplarını tek ekrandan yönetmenizi sağlar.

---

## 2. Kimler Erişebilir?
- **Okul Müdürü (`school_admin`):** Tüm sınıflardaki öğrencileri görür; öğrenci ekler, düzenler, siler, Excel ile toplu içe aktarır, öğrenci giriş hesabı açar ve her öğrencinin satırından veli ekler/bağlar.
- **Öğretmen (`teacher`):** Yalnızca kendisine atanmış sınıflardaki öğrencileri görüntüler ve o sınıflarda öğrenci kaydı yapabilir (hesap açma/veli yönetimi okul müdürüne aittir).

---

## 3. Öğrenci Listeleme, Arama ve Filtreleme
- Üstteki arama kutusundan **öğrenci numarası, ad veya soyad** ile anlık arama yapabilirsiniz.
- **Sınıf Filtresi** açılır listesinden belirli bir şubedeki öğrencileri listeleyebilirsiniz.
- Liste sayfalama (her sayfada 20 öğrenci) ile hızlı çalışır.

---

## 4. Tekil Öğrenci Ekleme ve Düzenleme
1. Sağ üstteki **Yeni Öğrenci** butonuna tıklayın.
2. Form alanlarını doldurun:
   - **Öğrenci No** *(zorunlu — okul içinde benzersizdir ve optik formda okunacak numaradır)*
   - **Ad** ve **Soyad** *(zorunlu)*
   - **Sınıf / Şube**
   - **Doğum Yılı** *(isteğe bağlı — veli paylaşım linki doğrulamasında kullanılabilir)*
   - **Öğrenci Telefonu**, **1. Veli Telefonu**, **2. Veli Telefonu** *(05XX veya +905XX biçiminde otomatik standartlaştırılır)*
   - **KVKK Onayı** işareti
3. **Kaydet** butonuna tıklayın.
4. Mevcut bir öğrenciyi düzenlemek için satırdaki **Düzenle (Kalem)** simgesine, silmek için **Sil (Çöp Kutusu)** simgesine tıklayın (onay penceresi açılır).

---

## 5. Excel ile Toplu Öğrenci İçe Aktarma
1. Sağ üstteki **Excel İçe Aktar** butonuna tıklayın.
2. Açılan pencerede önce **Örnek Şablonu İndir** (`optikanaliz_students_sablon.xlsx`) diyerek hazır Excel dosyasını indirin.
3. Şablondaki sütunları doldurun:
   - `ogrenci_no`, `ad`, `soyad`, `sinif`, `sube`, `dogum_yili`, `ogrenci_tel`, `veli1_tel`, `veli2_tel`
   - *İpucu:* `sinif` ve `sube` sütunlarında yazılan şube henüz okulda yoksa sistem otomatik oluşturur.
4. Doldurduğunuz `.xlsx`, `.xls` veya `.csv` dosyasını yükleyip **Önizle** deyin.
5. Sistem her satırı doğrular: geçerli satırları yeşil, hatalı satırları (ör. eksik öğrenci no, geçersiz telefon) nedenleriyle kırmızı gösterir.
6. **Geçerli Satırları Kaydet** butonuna basarak tüm geçerli öğrencileri tek seferde aktarın (aynı `ogrenci_no` varsa güncellenir).

---

## 6. Öğrenciye Giriş Hesabı Oluşturma
Öğrencinin kendi telefon numarası ve şifresiyle sisteme girip tüm sınavlarını ve karnelerini görebilmesi için:
1. Öğrenci satırındaki **Hesap Oluştur (Anahtar)** butonuna tıklayın.
2. Öğrencinin **Telefon Numarası** (aynı okul içinde başka bir kullanıcıda kullanılmıyor olmalıdır), isteğe bağlı e-posta ve **Şifre** bilgilerini girip kaydedin.
3. Öğrenci artık `/login` ekranından bu telefon numarası ve şifreyle giriş yapabilir.

---

## 7. Öğrenci Satırından Veli Ekleme ve Çoklu Öğrenci Bağlama

OptikAnaliz'de veli tanımlama işlemi doğrudan öğrenci listesinin içinden yapılır:

1. İlgili öğrencinin satırında bulunan **Veli Ekle / Bağla** butonuna tıklayın.
2. **Veli Telefon Numarası** alanına velinin telefonunu yazın.
   - **Sistem otomatik sorgulama yapar:**
     - **Bu telefon numarasıyla daha önce kayıtlı bir veli VARSA:** Sistem mevcut velinin adını-soyadını otomatik bulup gösterir. Şifre veya ad girmenize gerek kalmadan yakınlık derecesini (Anne, Baba, Veli vb.) seçip **Mevcut Veliyi Bağla** dediğinizde aynı veli bu öğrenciye de bağlanır!
     - **Bu telefon numarası yeni ise:** Velinin **Adı, Soyadı, Şifresi** ve yakınlık derecesini girip **Yeni Veli Oluştur ve Bağla** butonuna tıklayın.
3. **Çoklu Çocuk Kuralı:** İki veya daha fazla kardeşi aynı okulda okuyan bir veli, tek telefon numarası ve tek şifreyle giriş yapar; Kontrol Paneli ve Sınavlar ekranında tüm çocukları arasında geçiş yaparak her birinin detaylı karnelerini inceleyebilir.
4. Sayfanın üstündeki **Veliler** sekmesinden de tüm kayıtlı velileri, bağlı öğrencilerini görebilir, veli hesabını aktif/pasif yapabilir veya öğrenci-veli bağlantısını kaldırabilirsiniz.

---

## 8. Sık Sorulan Sorular

- **Soru: "Bu telefon numarası bu kurumda zaten kayıtlı" hatası alıyorum.**
  - Aynı okul içinde öğrenci, öğretmen ve müdür hesaplarının telefon numaraları benzersiz olmalıdır. Ancak aynı telefon numarasıyla **veli** birden fazla öğrenciye bağlanabilir; bunun için öğrenci satırındaki **Veli Ekle / Bağla** penceresini kullanın.
- **Soru: Öğrenci numarası optik formdaki numarayla uyuşmazsa ne olur?**
  - Optik okuma sırasında form otomatik eşleşmez ve **4. Doğrula** ekranında "Öğrenci Eşleşmedi" olarak işaretlenir; oradan manuel eşleştirebilirsiniz. Otomatik eşleşme için öğrenci numaralarının doğru girildiğinden emin olun.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./index.md)
- [Giriş ve Çoklu Kurum](./giris-ve-oturum.md)
- [Sınıflar ve Dersler](./siniflar-ve-dersler.md)
- [Sınavlar (Kişiye Özel Optik Form PDF)](./sinavlar.md)
- [Ayarlar (Yıl Sonu Sınıf Yükseltme & KVKK)](./ayarlar.md)
