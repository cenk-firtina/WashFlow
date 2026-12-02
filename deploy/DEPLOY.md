# Palms Garage — cPanel (PHP) Deploy

Node backend PHP'ye cevrildi. Bu klasor = `public_html` icerigi.
Host: cPanel kullanici `palmsgar`, domain `palmsgaragemersin.com`.

## Klasor yapisi (public_html'e gidecek)

```
public_html/
  index.html, assets/, wp-image.jpeg   <- React build (client/dist icerigi)
  .htaccess                            <- SPA + /api yonlendirme
  api/
    index.php  db.php  lib.php
    config.php         <- config.example.php'den kopyala, doldur (git'e girmez)
    schema.sql  seed.php  cron.php
    .htaccess
    uploads/           <- otomatik olusur (header gorseli), yazilabilir olmali
```

## 1. React build (localde)

```
cd client
npm run build
```
`client/dist/*` ciktisini bu `deploy/` klasorunun kokune kopyala (index.html, assets/, wp-image.jpeg).

## 2. MySQL veritabani (cPanel)

cPanel > **MySQL Databases**:
1. Veritabani olustur — or. `washflow` (tam ad: `palmsgar_washflow`).
2. Kullanici olustur — or. `wf`, guclu sifre (tam ad: `palmsgar_wf`).
3. Kullaniciyi veritabanina **ALL PRIVILEGES** ile ekle.

## 3. Tablolari olustur

cPanel > **phpMyAdmin** > veritabanini sec > **SQL** sekmesi > `api/schema.sql` icerigini yapistir > Git.

## 4. Dosyalari yukle

File Manager ile yapiyi `public_html`e tasi (yukaridaki gibi).

## 5. config.php

`api/config.example.php` -> `api/config.php` kopyala, doldur:
- `db.name/user/pass` = 2. adimdaki degerler (tam adlar: `palmsgar_...`).
- `jwt_secret` = 32+ karakter rastgele.
- `public_base_url` = `https://palmsgaragemersin.com`
- `whatsapp.provider` = `mock` (once test) ya da `cloud` + `phone_number_id` + `access_token`.

## 6. Seed (baslangic verisi + admin kullanici)

Tarayicida ac (KEY = config'teki jwt_secret):
```
https://palmsgaragemersin.com/api/seed.php?key=<jwt_secret>
```
"Seed tamamlandi" gorunce **seed.php'yi sil** (guvenlik).
Giris: `admin@washflow.local` / `admin123` (ilk girişten sonra sifreyi degistir).

## 7. Test

- `https://palmsgaragemersin.com/` -> uygulama acilir, login calisir.
- `https://palmsgaragemersin.com/api/health` -> `{"ok":true,...}`

## 8. WhatsApp (hazir olunca)

config'te `provider="cloud"`, Meta `phone_number_id` + kalici `access_token` gir.
Meta template'leri IMAGE header + body parametreleriyle onayli olmali:
- INTAKE: `{{1}}=ad {{2}}=plaka {{3}}=hizmetler+toplam`
- READY:  `{{1}}=ad {{2}}=plaka`
Ayarlar ekranindan template adlarini ve dil kodunu (`tr`) gir.
Header gorseli Ayarlar > Mesaj Baslik Gorseli'nden degistirilebilir.

## 9. (Opsiyonel) Cron — basarisiz mesaj tekrar denemesi

cPanel > Cron Jobs, 15 dk'da bir:
```
/usr/local/bin/php /home/palmsgar/public_html/api/cron.php >> /home/palmsgar/cron.log 2>&1
```

## Guncelleme

- Frontend degisti: `npm run build` + `dist/*` yeniden yukle.
- Backend degisti: ilgili `api/*.php` dosyalarini yeniden yukle. config.php ve uploads/ dokunma.
