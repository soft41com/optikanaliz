# OptikAnaliz – Üretim Yayınlama (Deploy) Rehberi

## 1. Sunucu Gereksinimleri
- **PHP 8.2+** (`pdo_mysql`, `mbstring`, `gd`, `zip`, `fileinfo`, `curl`, `openssl`)
- **MySQL 8.0+** veya **MariaDB 10.6+**
- **HTTPS (TLS 1.2+):** Mobil kamera ile optik tarama (`getUserMedia`), `Secure` Refresh Cookie ve Web Push için zorunludur.

## 2. Ortam Değişkenleri (`.env`)
Üretimde aşağıdaki ayarları mutlaka güncelleyin:
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.alanadi.com
FRONTEND_URL=https://alanadi.com
COOKIE_SECURE=true
COOKIE_SAMESITE=Lax
JWT_SECRET=<en-az-64-karakter-rastgele-anahtar>
CORS_ALLOWED_ORIGINS=https://alanadi.com
SMS_PROVIDER=netgsm
NETGSM_USERCODE=...
NETGSM_PASSWORD=...
NETGSM_HEADER=...
```

## 3. Web Sunucusu Yapılandırması
- **Backend DocumentRoot:** Sadece `backend/public` klasörünü internete açın. `backend/storage` ve `.env` kesinlikle web kökü dışında kalmalıdır.
- **Frontend:** `cd frontend && npm run build` çıktısı olan `frontend/dist` klasörünü statik sunucuya (Nginx/Apache) dağıtın; SPA fallback (`try_files $uri $uri/ /index.html;`) ekleyin.
- **OpenCV.js WASM (Opsiyonel Hızlandırma):** İsterseniz `opencv.js` dosyasını `frontend/public/opencv/opencv.js` konumuna koyarak OMR Worker'ın otomatik WASM hızlandırması kullanmasını sağlayabilirsiniz.

## 4. Zamanlanmış Görevler (Crontab)
```cron
# Her dakika SMS kuyruğunu işle
* * * * * php /var/www/optikanaliz/backend/cron/sms_queue.php >> /var/www/optikanaliz/backend/storage/logs/cron_sms.log 2>&1

# Her gece 03:00'te süresi dolmuş token/link/önbellek temizliği
0 3 * * * php /var/www/optikanaliz/backend/cron/cleanup.php >> /var/www/optikanaliz/backend/storage/logs/cron_cleanup.log 2>&1
```

## 5. Yayın Öncesi Güvenlik Kontrol Listesi
- [ ] `APP_DEBUG=false` ve güçlü `JWT_SECRET` tanımlı.
- [ ] HTTPS aktif, `COOKIE_SECURE=true`.
- [ ] `backend/storage/` web üzerinden erişilemiyor (403).
- [ ] Demo hesap parolaları değiştirildi veya silindi.
- [ ] Veritabanı günlük otomatik yedeği yapılandırıldı.
