---
dosya: yardim/giris-ve-oturum.md
menu: Giriş ve Oturum Yönetimi
rota: /login, /forbidden
roller: super_admin, school_admin, teacher, student, parent
anahtar_kelimeler: giriş, login, telefon numarası, şifre, çoklu kurum, okul seçimi, kurum değiştir, çıkış yap, oturum, lisans süresi doldu, yetkisiz erişim
---

# Giriş, Telefon Numarası ile Oturum ve Çoklu Kurum Seçimi

## 1. Özet ve Ne İşe Yarar?
OptikAnaliz uygulamasında oturum açma işlemi **telefon numarası** ve **şifre** ile yapılır. Aynı telefon numarasıyla birden fazla okulda kaydı bulunan kullanıcılar (ör. iki farklı kurumda görev yapan öğretmen, iki farklı okulda çocuğu olan veli vb.), giriş yaptıktan sonra çalışmak istedikleri kurumu seçebilir ve oturum içinden diledikleri zaman kurum değiştirebilirler.

---

## 2. Telefon Numarası ile Giriş Yapma

1. Uygulamayı açtığınızda `/login` (**Giriş Yap**) ekranı görünür.
2. **Telefon Numarası** alanına kayıtlı telefon numaranızı girin.
   - Desteklenen biçimler: `05XX XXX XX XX`, `5XX XXX XX XX`, `+90 5XX XXX XX XX` (sistem telefon numarasını otomatik olarak `+905XXXXXXXXX` biçimine standartlaştırır).
3. **Şifre** alanına şifrenizi girin ve **Giriş Yap** butonuna tıklayın.
4. Giriş başarılı olduğunda:
   - Telefon numaranız **tek bir kurumda** kayıtlıysa doğrudan **Kontrol Paneli** ekranına yönlendirilirsiniz.
   - Telefon numaranız **birden fazla kurumda** kayıtlıysa **Kurum / Rol Seçim Ekranı** açılır.

---

## 3. Çoklu Kurum Seçimi ve Kurum Değiştirme

### Kurallar
- **Aynı kurum içinde benzersizlik:** Bir öğrenci, öğretmen veya okul müdürü aynı okul içinde tek bir telefon numarasıyla yalnızca bir kez kayıt edilebilir.
- **Farklı kurumlarda aynı telefon:** Bir kullanıcı farklı okullarda aynı telefon numarasıyla kayıtlı olabilir (ör. A Okulunda Öğretmen, B Okulunda Veli).
- **Veli telefon numarası:** Bir veli aynı okul içinde birden fazla öğrencisi için **aynı telefon numarasıyla** tanımlanabilir; sisteme tek veli hesabıyla girer ve tüm çocuklarını aynı ekranda görür.

### Giriş Sırasında Kurum Seçme
1. Telefon ve şifre doğrulandıktan sonra kayıtlı olduğunuz kurumlar ve o kurumdaki yetkiniz (ör. *Örnek Anadolu Lisesi — Öğretmen*, *Deneme Fen Lisesi — Veli*) kartlar halinde listelenir.
2. İşlem yapmak istediğiniz kurumun üzerine tıklayın. O kurumdaki rolünüz ve yetkilerinizle oturumunuz açılır.

### Oturum İçindeyken Kurum Değiştirme
- Birden fazla kurumda yetkiniz varsa sol menüdeki veya üst çubuktaki **Kurum Değiştir** seçicisinden çıkış yapmadan anında başka bir kurumunuza geçebilirsiniz.

---

## 4. Süper Admin'in "Müdür Olarak Giriş" (Eşzamanlı Güvenli Geçiş) Özelliği
- **Süper Admin**, **Okullar** (`/schools`) sayfasından herhangi bir okulun yöneticisi adına **"Müdür Olarak Giriş"** yapabilir.
- Bu işlem mevcut okul müdürünün aktif oturumunu **kesinlikle sonlandırmaz**; müdür kendi cihazında çalışmaya devam ederken Süper Admin de eşzamanlı olarak ilgili okulun yönetim panelinde işlem yapabilir.
- Ekranın üstünde sarı/mavi bir geçiş çubuğu görünür; **"Süper Admin Oturumuna Dön"** butonuna tıklandığında Süper Admin ekranına geri dönülür.

---

## 5. Oturum Güvenliği ve Çıkış
- Oturumlar kısa ömürlü erişim belirteci (JWT) ve güvenli yenileme çerezi (HttpOnly Refresh Cookie) ile korunur; belirteç süresi dolduğunda arka planda otomatik yenilenir.
- Çıkış yapmak için sol alt köşedeki veya profil menüsündeki **Çıkış Yap** butonuna tıklayın.

---

## 6. Sık Sorulan Sorular ve Sorun Giderme

- **Soru: "Telefon numarası veya şifre hatalı" uyarısı alıyorum.**
  - Telefon numaranızı başında `0` veya `+90` ile doğru yazdığınızdan ve şifrede büyük/küçük harflere dikkat ettiğinizden emin olun. Şifrenizi unuttuysanız Okul Müdürünüzden şifre yenileme veya yeni hesap tanımlaması isteyin.
- **Soru: "Okulunuzun lisans süresi dolmuştur" hatası alıyorum, giriş yapamıyorum.**
  - Kurumun kullanım süresi sona ermiş veya pasif duruma alınmıştır. Süper Admin'in **Okullar** sayfasından ilgili okulun lisans bitiş tarihini uzatması gerekir.
- **Soru: Bir sayfaya girdiğimde "Bu sayfaya erişim yetkiniz yok" (`/forbidden`) ekranı çıkıyor.**
  - Bulunduğunuz rol (ör. Öğretmen, Öğrenci veya Veli) o menüye yetkili değildir. Çoklu kurumunuz varsa doğru kurumda ve doğru rolde olduğunuzu kontrol edin.
- **Soru: Çok fazla hatalı deneme yaptım, geçici olarak engellendim.**
  - Güvenlik gereği ardışık çok sayıda başarısız giriş denemesinde kısa süreli hız sınırlaması (rate limit) uygulanır. 1 dakika bekleyip doğru bilgilerle tekrar deneyin.

---

## İlgili Yardım Dosyaları
- [Genel Yardım ve Menü Haritası](./genel.md)
- [Kontrol Paneli](./kontrol-paneli.md)
- [Okullar ve Lisans Yönetimi (Süper Admin)](./okullar.md)
- [Öğrenciler ve Veli Hesapları](./ogrenciler.md)
