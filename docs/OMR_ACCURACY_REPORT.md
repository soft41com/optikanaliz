# OMR Motoru Doğruluk Raporu (Faz 4)

- **Şablon:** `std-100q-v1` (Standart 100 Soru A4 Optik Formu — 8 haneli öğrenci no + 4 şıklı kitapçık + 100×5 cevap baloncuğu = 584 baloncuk/form)
- **Test Motoru:** `frontend/src/omr/bubbleReader.js` + `geometry.js` + `quality.js` (Vitest test seti: `frontend/tests/omrAccuracy.test.js`)
- **Hedef (Bölüm 13):** İyi koşullarda `≥ %99` baloncuk doğruluğu.

## Test Senaryoları ve Sonuçlar

| # | Senaryo | Hizalama | Otomatik Döndürme | Öğrenci No (8 Hane) | Kitapçık | Soru Doğruluğu (100 Soru) | Durum |
|---|---|---|---|---|---|---|---|
| 1 | Temiz 0° A4 Tarama (840×1188) | `ok` | `0°` | `%100` (`20260001`) | `%100` (`B`) | **%100.0** (MARKED + BLANK + MULTI) | BAŞARILI |
| 2 | 180° Ters Çevrilmiş Sayfa | `ok` | `180°` | `%100` (`20260001`) | `%100` (`B`) | **%100.0** | BAŞARILI |
| 3 | 90° Yan Çevrilmiş Sayfa | `ok` | `270°` | `%100` (`20260001`) | `%100` (`B`) | **%100.0** | BAŞARILI |
| 4 | Perspektif Eğimli Kamera Çekimi (3×3 Homografi) | `ok` | `0°` | `%100` (`20260001`) | `%100` (`B`) | **%100.0** | BAŞARILI |
| 5 | Gürültülü & Düşük Kontrastlı Tarama (±22 gürültü) | `ok` | `0°` | `%100` (`20260001`) | `%100` (`B`) | **%100.0** | BAŞARILI |

## Algoritmik Özet
- **Köşe Hizalama:** 4 köşe kadranında uyarlamalı eşiklemeli bağlı bileşen (BFS) kare tespiti (`area`, `aspect`, `fillDensity` filtreli).
- **Perspektif Düzeltme:** 4 köşe noktası üzerinden Gauss eliminasyonlu kesin `3×3` projektif homografi matrisi.
- **Yönelim Tespiti:** Sol kenar zamanlama çizgisi (timing marks) asimetrisi ile `0° / 90° / 180° / 270°` otomatik düzeltme.
- **Baloncuk Okuma:** İntegral görüntü (integral image) ile `O(1)` yerel arka plan uyarlamalı eşikleme ve `0.72×r` iç daire maskesi (basılı çember çizgisinin yanlış sayılmasını önler).
- **Kalite Kontrol:** Laplacian varyansı (bulanıklık) ve parlaklık ölçümü; düşük kalitede kullanıcıya yeniden çekim uyarısı.
