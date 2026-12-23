---
dosya: yardim/genel.md
baslik: OptikAnaliz Genel Yardım ve Menü Yönlendirme Rehberi
hedef: Yapay Zeka Destek Modülü Ana İndeks Dosyası
surum: 1.0
---

# OptikAnaliz — Genel Yardım ve Menü Yönlendirme Rehberi

> **Yapay Zeka Asistanı İçin Kullanım Talimatı:**
> Bu dosya **OptikAnaliz** uygulamasının ana bilgi tabanı ve yönlendirme indeksidir. Kullanıcı bir soru sorduğunda önce aşağıdaki **Menü Yönlendirme Tablosu** üzerinden ilgili modülün `.md` dosyasını seç ve cevabı o dosyadaki kesin adımlara göre ver. Kullanıcıya cevap verirken yalnızca ilgili kullanıcının rolünün (`super_admin`, `school_admin`, `teacher`, `student`, `parent`) erişebildiği menüleri öner.

---

## 1. OptikAnaliz Nedir?

**OptikAnaliz**, okullar, kurslar ve eğitim kurumları için geliştirilmiş uçtan uca bir **Optik Form Okuma (OMR) ve Psikometrik Sınav Analiz Platformu (PWA)** uygulamasıdır.

### Temel Yetenekler
- **Optik Form Tasarımı ve PDF Üretimi:** Hazır **LGS, TYT, AYT, KPSS ve Standart 100 Soru (4 ve 5 şıklı)** optik form şablonları, sürükle-bırak destekli Görsel Şablon Editörü ve seçili sınıflardaki öğrenciler için **kişiye özel (ad-soyad, sınıf, öğrenci no yazılı ve otomatik öğrenci no kodlamalı) toplu optik form PDF** üretimi.
- **Tarayıcı İçi Optik Okuma (OMR):** Ekstra donanım veya masaüstü program kurulumu gerekmeden bilgisayardan, tabletten veya telefondan **PDF, JPG, PNG** yükleyerek ya da **kamera** ile optik form tarama; internet kesildiğinde **çevrimdışı kuyruk (IndexedDB)** desteği.
- **Görsel Doğrulama ve Manuel Düzeltme:** Okunan formların taranmış görseli yanında sütun bazlı soru yanıtlarını kontrol etme, boş/çift işaretli/belirsiz soruları tek tıkla düzeltme ve açık uçlu soru puanlarını girme.
- **Psikometrik ve Akademik Analiz:** Soru güçlük indeksi (`p`), ayırt edicilik indeksi (`D`), çeldirici analizi, **KR-20** sınav güvenirlik katsayısı, şube karşılaştırması, risk grubu tespiti, sabit güncel **MEB/ÖSYM kazanım başarı analizi** ve öğrenci gelişim grafikleri.
- **Raporlama ve Veli/Öğrenci Paylaşımı:** QR kodlu tekli/toplu PDF karneler (`.zip`), çok sekmeli Excel analiz paketleri (`.xlsx`), sınıf sonuç listesi PDF'leri, çoklu sınav birleşik karne, güvenli sonuç paylaşım bağlantıları ve okula özel **Netgsm / VatanSMS / İleti Merkezi / Verimor** SMS entegrasyonu.
- **Windows 11 Tarzı Modern Arayüz & Mobil Uyumluluk:** Açık/koyu tema desteği, masaüstünde sol navigasyon menüsü, mobilde alt gezinti çubuğu (bottom menu) ve ana ekrana kurulabilir PWA yapısı.

---

## 2. Menü Başlıkları ve Yardım Dosyalarına Yönlendirme

Kullanıcının sorusuna göre aşağıdaki ilgili detaylı yardım dosyasına yönlenin:

| Menü Başlığı | Yardım Dosyası | Uygulama Rotası | Kimler Görür? | Hangi Sorular İçin Kullanılır? |
| :--- | :--- | :--- | :--- | :--- |
| **Giriş, Oturum ve Çoklu Kurum** | [giris-ve-oturum.md](./giris-ve-oturum.md) | `/login`, `/forbidden` | Tüm kullanıcılar | Telefon numarası ile giriş, şifre, birden fazla okulda kayıtlı olma, kurum seçme/değiştirme, oturum yenileme, yetkisiz erişim hatası |
| **Kontrol Paneli** | [kontrol-paneli.md](./kontrol-paneli.md) | `/` | Tüm roller | Ana sayfa özet kartları (KPI), hızlı başlangıç butonları, lisans tarihi özeti, son sınavlar, velinin çocuk seçimi |
| **Sınavlar (6 Adımlı Süreç)** | [sinavlar.md](./sinavlar.md) | `/exams`, `/exams/new`, `/exams/:id/*` | Müdür, Öğretmen, Öğrenci, Veli | Sınav oluşturma, sınav bilgisi düzenleme, kişiye özel optik form PDF, cevap anahtarı, kitapçık permütasyonu, optik form okuma/tarama, doğrulama ekranı, soru/sınıf/öğrenci analizleri, karne inceleme |
| **Form Şablonları** | [form-sablonlari.md](./form-sablonlari.md) | `/templates` | Süper Admin, Müdür, Öğretmen | LGS/TYT/AYT/KPSS/Standart 100 soru (4 ve 5 şıklı) şablonlar, boş PDF indirme, Görsel Şablon Editörü (çizme, taşıma, boyutlandırma), okula özel vs sistem şablonları |
| **Öğrenciler** | [ogrenciler.md](./ogrenciler.md) | `/students` | Müdür, Öğretmen | Öğrenci ekleme/düzenleme/silme, Excel ile toplu öğrenci aktarma, öğrenci giriş hesabı açma, öğrenci satırından veli ekleme ve aynı telefonla birden fazla öğrenciye veli bağlama |
| **Sınıflar ve Dersler** | [siniflar-ve-dersler.md](./siniflar-ve-dersler.md) | `/classes` | Okul Müdürü | Sınıflar, Dersler (Excel içe aktarma dahil) ve Öğretmenler sekmeleri; sınıfa çoklu öğretmen atama, öğretmene çoklu sınıf atama |
| **Kazanımlar** | [kazanimlar.md](./kazanimlar.md) | `/outcomes` | Süper Admin, Müdür, Öğretmen | Sabit güncel MEB/ÖSYM kazanım kataloğu; LGS, TYT, AYT, KPSS ana başlıkları, ders ve ünite bazlı kazanım arama, cevap anahtarında kazanım seçimi |
| **SMS ve Paylaşım** | [sms-ve-paylasim.md](./sms-ve-paylasim.md) | `/sms`, `/exams/:id/share`, `/s/:code` | Okul Müdürü (tümü), Öğretmen (sınav paylaşımı) | Güvenli veli/öğrenci sonuç linki ve QR kod üretme, Netgsm/VatanSMS/İleti Merkezi/Verimor SMS kurulumu, toplu SMS önizleme/gönderim, SMS logları, e-posta paylaşımı |
| **Raporlar** | [raporlar.md](./raporlar.md) | `/reports` | Müdür, Öğretmen | 3 sekmeli Excel analiz paketi, toplu QR'lı PDF karneler (ZIP), sınıf sonuç listesi PDF, çoklu sınav birleşik gelişim raporu ve yazdırma |
| **Okullar** | [okullar.md](./okullar.md) | `/schools` | Yalnızca Süper Admin | Yeni okul ekleme, lisans başlangıç/bitiş tarihi ve plan belirleme, okula müdür ekleme, müdür oturumunu bozmadan "Müdür Olarak Giriş" yapma |
| **Ayarlar** | [ayarlar.md](./ayarlar.md) | `/settings` | Okul Müdürü | Okul marka/KVKK metni, Eğitim Yılları & Yıl Sonu Sınıf Yükseltme, SMS Sağlayıcı Ayarları, KVKK Veri Anonimleştirme, Denetim Kayıtları (Audit Log), Sistem Sağlığı ve Yedekleme |

---

## 3. Kullanıcı Rolleri ve Yetki Matrisi

OptikAnaliz'de **5 farklı kullanıcı rolü** bulunur. Her rolün gördüğü menüler ve yapabildiği işlemler farklıdır:

| Özellik / Menü | Süper Admin (`super_admin`) | Okul Müdürü (`school_admin`) | Öğretmen (`teacher`) | Öğrenci (`student`) | Veli (`parent`) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| Kontrol Paneli | Sistem özeti | Okul özeti | Okul + atanan sınıf özeti | Kendi sınav özeti | Bağlı çocukların özeti |
| Okullar & Lisans Yönetimi | Tam yetki | Yok | Yok | Yok | Yok |
| Müdür Olarak Giriş (Eşzamanlı) | Evet | Yok | Yok | Yok | Yok |
| Sınavlar (Oluştur / Oku / Analiz) | Müdür geçişi ile | Tam yetki | Oluşturma, okuma, okul geneli özet + atanan sınıf öğrenci detayları | Yalnızca kendi sınavları ve detaylı karnesi | Bağlı tüm öğrencilerin sınavları ve detaylı karneleri |
| Form Şablonları | Genel sistem şablonu ekle/sil | Görüntüle, okula özel ekle/sil (sistem şablonunu silemez) | Görüntüle & PDF indir | Yok | Yok |
| Öğrenciler & Veliler | Müdür geçişi ile | Tam yetki (öğrenci + veli + hesap) | Yalnızca atandığı sınıflardaki öğrenciler | Yok | Yok |
| Sınıflar, Dersler, Öğretmenler | Müdür geçişi ile | Tam yetki | Yok | Yok | Yok |
| Kazanımlar (Sabit Katalog) | Salt okunur görüntüleme | Salt okunur görüntüleme | Salt okunur görüntüleme | Yok | Yok |
| SMS Ayarları & Gönderim | Müdür geçişi ile | Tam yetki | Sınav paylaşım sekmesi | Yok | Yok |
| Raporlar (PDF / ZIP / Excel) | Müdür geçişi ile | Tam yetki | Yetkili kapsamda | Kendi PDF karnesi | Bağlı çocuğun PDF karnesi |
| Ayarlar, Eğitim Yılları, KVKK | Müdür geçişi ile | Tam yetki | Yok | Yok | Yok |

---

## 4. Genel Arayüz Özellikleri ve Kısayollar

### Açık / Koyu Tema
- Üst çubuğun sağ köşesindeki **Güneş / Ay** simgesine tıklayarak **Açık Mod** ve **Koyu Mod** arasında anında geçiş yapabilirsiniz. Tercihiniz tarayıcıda otomatik saklanır.

### Masaüstü ve Mobil Kullanım
- **Masaüstü:** Sol kenar çubuğunda (sidebar) menüler **Genel Bakış**, **Akademik Kayıt**, **İletişim & Analiz** ve **Yönetim** grupları altında listelenir. Sol menü daraltılabilir veya genişletilebilir.
- **Mobil (Telefon / Tablet):** Ekranın altında sabit bir **Alt Menü (Bottom Navigation)** görünür. Ana menüler tek dokunuşla açılır; diğer menülere **"Diğer"** sekmesinden ulaşılır.
- **PWA (Uygulama Gibi Kurulum):** Tarayıcı adres çubuğundaki "Yükle / Ana Ekrana Ekle" seçeneğiyle telefona veya bilgisayara uygulama gibi kurulabilir. Optik tarama sırasında internet kopsa bile okunan formlar yerel olarak saklanır.

### Onay Pencereleri ve Bildirimler
- Silme, toplu SMS gönderme, sınıf yükseltme veya KVKK anonimleştirme gibi kritik işlemlerde uygulamanın kendi **Onay Penceresi (Modal)** açılır; yanlışlıkla veri silinmesi engellenir.
- Tüm işlem sonuçları (başarılı, uyarı, hata, bilgi) sağ üst köşede anlık bildirim (toast) olarak görünür.

### Desteklenen Sınav Türleri
- **LGS** (90 soru · 4 şıklı · 3 yanlış 1 doğru `0.3333`)
- **TYT** (120 soru · 5 şıklı · 4 yanlış 1 doğru `0.25`)
- **AYT** (160 soru · 5 şıklı · 4 yanlış 1 doğru `0.25`)
- **KPSS** (120 soru · 5 şıklı · 4 yanlış 1 doğru `0.25`)
- **Genel Deneme (`deneme`)**, **Yazılı Sınav (`yazili`)**, **Quiz / Tarama (`quiz`)**, **Özel Sınav (`ozel`)**

---

## 5. Ücretlendirme ve Ödeme Bilgileri

- **Kullanım Ücreti:** Her **100 öğrenci** kullanımı için **2.000 TL**'dir.
  - 1 – 100 öğrenci: **2.000 TL**
  - 101 – 200 öğrenci: **4.000 TL**
  - 201 – 300 öğrenci: **6.000 TL**
  - *(Her ek 100 öğrenci kapasitesi için +2.000 TL eklenir.)*
- **Ödeme / IBAN Bilgisi:** Ödeme işlemlerinizi gerçekleştirmek için https://soft41.com/banka/ adresinde yer alan **IBAN numarasına** havale/EFT yapabilirsiniz.
- **Not:** SMS gönderimleri okulların kendi SMS aboneliği (Netgsm, VatanSMS, İleti Merkezi, Verimor) üzerinden yapıldığından uygulama tarafından ayrıca SMS ücreti veya kotası uygulanmaz.

---

## 6. Genel Sık Sorulan Sorular (Hızlı Yönlendirme)

- **"Uygulama ücreti ne kadar? Ödemeyi nereye / hangi IBAN'a yapabilirim?"** → Her 100 öğrenci kullanımı **2.000 TL**'dir. Ödeme için https://soft41.com/banka/ adresindeki IBAN numarasını kullanabilirsiniz.
- **"Nasıl giriş yaparım? Birden fazla okulda kaydım var ne yapmalıyım?"** → [giris-ve-oturum.md](./giris-ve-oturum.md)
- **"Yeni sınav nasıl oluştururum, kişiye özel optik form PDF nasıl indiririm?"** → [sinavlar.md](./sinavlar.md)
- **"Optik formları telefondan veya tarayıcıdan nasıl okuturum?"** → [sinavlar.md](./sinavlar.md)
- **"LGS, TYT, AYT, KPSS veya 4 şıklı 100 soruluk form şablonu nereden indirilir?"** → [form-sablonlari.md](./form-sablonlari.md)
- **"Excel ile toplu öğrenci nasıl yüklerim, veli nasıl eklerim?"** → [ogrenciler.md](./ogrenciler.md)
- **"Öğretmene birden fazla sınıf veya sınıfa birden fazla öğretmen nasıl atanır?"** → [siniflar-ve-dersler.md](./siniflar-ve-dersler.md)
- **"Kazanımları nereden görebilirim, neden ekleme/silme butonu yok?"** → [kazanimlar.md](./kazanimlar.md)
- **"Okulumuzun kendi Netgsm / VatanSMS / İleti Merkezi / Verimor hesabını nasıl bağlarız?"** → [sms-ve-paylasim.md](./sms-ve-paylasim.md)
- **"Toplu PDF karne ZIP veya Excel analiz raporu nereden indirilir?"** → [raporlar.md](./raporlar.md)
- **"Okul lisans süresini nasıl uzatırım, müdür olarak nasıl giriş yaparım?"** → [okullar.md](./okullar.md)
- **"Yıl sonu sınıf yükseltme, KVKK anonimleştirme veya yedek alma nereden yapılır?"** → [ayarlar.md](./ayarlar.md)
