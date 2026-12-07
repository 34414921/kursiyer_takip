@'
# Kursiyer Takip Sistemi

Kursiyer Takip Sistemi, eğitim kurumlarının aday, kursiyer, kayıt ve operasyonel süreçlerini tek bir web uygulaması üzerinden yönetebilmesi amacıyla geliştirilmiş PHP tabanlı bir yönetim yazılımıdır.

## Proje Modülleri

- **Dashboard:** Genel yönetim ve süreç özeti
- **Aday Yönetimi:** Aday oluşturma, listeleme ve detay görüntüleme
- **Kayıt Yönetimi:** Kursiyer kayıt süreçlerinin takibi
- **Mülakat Yönetimi:** Görüşme ve mülakat süreçleri
- **Hatırlatmalar:** Takip edilmesi gereken işlemler
- **Raporlama:** Yönetimsel rapor ekranları
- **Kullanıcı Yönetimi:** Kullanıcı ve yetki işlemleri
- **Ayarlar:** Sistem yapılandırma ekranları
- **Ayrılma İşlemleri:** Kayıt geri çekme ve ayrılma süreçleri

## Teknolojiler

- PHP
- MySQL / MariaDB (veritabanı yapılandırmasına bağlı)
- HTML
- CSS
- JavaScript
- Apache / XAMPP

## Proje Yapısı

```text
kursiyer_takip/
├── config/
├── includes/
├── public/
├── candidate-create.php
├── candidate-detail.php
├── candidate-list.php
├── dashboard.php
├── index.php
├── interviews.php
├── registrations.php
├── reminders.php
├── reports.php
├── settings.php
├── users.php
├── withdrawals.php
├── logout.php
└── README.md