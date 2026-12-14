# OptikAnaliz – Optik Form Okuma ve Detaylı Sınav Analiz Platformu (PWA)

Okullar ve dershaneler için optik formları (PDF/JPG/telefon kamerası) tarayıcıda otomatik okuyan, cevap anahtarıyla karşılaştıran, soru/öğrenci/sınıf/öğretmen bazlı psikometrik analizler (`p`, `D`, `r_pb`, `KR-20`, `SEM`) üreten ve sonuçları **KVKK uyumlu SMS linkleri** ile paylaşan çok kiracılı (multi-tenant) web uygulaması.

---

## Teknoloji Yığını

- **Frontend (PWA):** Vue 3 (`<script setup>`), Vite 6, Vue Router, Pinia, `vue-i18n` (TR), Tailwind CSS (koyu/açık tema), Chart.js + `vue-chartjs`, `pdfjs-dist`, Dexie.js (IndexedDB çevrimdışı kuyruk), `vite-plugin-pwa` (Workbox).
- **OMR Motoru:** İstemci tarafı Web Worker + OpenCV.js WASM lazy-load desteği + 4 köşe hizalama, kesin `3×3` projektif homografi, `0°/90°/180°/270°` otomatik döndürme, Laplacian bulanıklık/ışık kontrolü.
- **Backend:** PHP 8.1+ / 8.2+ (framework'süz katmanlı PSR-4 mimari), Medoo (PDO), JWT Access + `HttpOnly` Refresh Cookie rotasyonu + CSRF koruması, mPDF + `mpdf/qrcode`, PhpSpreadsheet, PHPMailer.
- **Veritabanı:** MySQL 8+ / MariaDB 10.4+ (`utf8mb4_unicode_ci`).
- **SMS:** Sağlayıcı soyutlaması (`SmsProviderInterface`) ile **Netgsm** ve yerel test için ücretsiz **MockProvider**.

---

## Hızlı Kurulum (XAMPP / Laragon – Windows)

### 1. Gereksinimler
- XAMPP veya Laragon (**PHP 8.1+ / 8.2+**, **MariaDB 10.4+ / MySQL 8+**)
- Composer 2.x
- Node.js 20+ ve npm

### 2. Ortam Dosyası (`.env`)
```powershell
Copy-Item .env.example .env
```
Varsayılan yerel XAMPP ayarları (`.env`):
- `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=optikanaliz`, `DB_USERNAME=root`, `DB_PASSWORD=`
- `SMS_PROVIDER=mock` (Canlı Netgsm için `SMS_PROVIDER=netgsm` yapıp `NETGSM_*` değerlerini girin.)

### 3. Bağımlılıklar, Migration ve Örnek Veriler
```powershell
# Backend
cd backend
composer install
php database/migrate.php
php database/seeds/seed.php

# Frontend
cd ../frontend
npm install
```

### 4. Geliştirme Sunucularını Başlatma
1. XAMPP Control Panel'den **MySQL** servisini başlatın.
2. Backend API sunucusu (`http://127.0.0.1:8000`):
   ```powershell
   php -S 127.0.0.1:8000 -t backend/public
   ```
3. Frontend Vite sunucusu (`http://localhost:5173`, `/api` isteklerini otomatik `8000` portuna yönlendirir):
   ```powershell
   cd frontend
   npm run dev
   ```

---

## Demo Hesapları (Tamamen Sahte Test Verisi)

Tüm demo hesapların parolası: **`Demo1234!`**

| Rol | E-posta | Okul |
|---|---|---|
| Süper Admin | `superadmin@optikanaliz.test` | Tüm Okullar |
| Okul Müdürü | `mudur@ornekokul.test` | Örnek Anadolu Lisesi |
| Öğretmen | `ogretmen@ornekokul.test` | Örnek Anadolu Lisesi |
| Öğrenci | `ogrenci@ornekokul.test` | Örnek Anadolu Lisesi (Deniz Kaya) |
| Veli | `veli@ornekokul.test` | Örnek Anadolu Lisesi (Selin Kaya) |
| 2. Okul Müdürü | `mudur@denemefen.test` | Deneme Fen Lisesi (İzolasyon testi) |

---

## Testleri Çalıştırma

```powershell
# Backend PHPUnit (Auth, RBAC, Multi-tenant, Excel, Sınav, OMR API, 500x100 Performans, SMS/Share, PDF/ZIP, KVKK)
cd backend
.\vendor\bin\phpunit --testdox

# Frontend Vitest (Store + Sentetik 100 Soru OMR Doğruluk Benchmarkı >= %99)
cd ../frontend
npm run test

# PWA Üretim Derlemesi
npm run build
```

---

## Belgeler
- API Spesifikasyonu: [docs/openapi.yaml](docs/openapi.yaml)
- OMR Doğruluk Raporu: [docs/OMR_ACCURACY_REPORT.md](docs/OMR_ACCURACY_REPORT.md)
- Üretim Yayınlama (Deploy, HTTPS & Cron): [docs/DEPLOY.md](docs/DEPLOY.md)
