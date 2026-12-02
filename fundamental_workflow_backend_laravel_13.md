# PANDUAN BELAJAR DARI NOL (STUDI KASUS PEMERINTAHAN):
# MEMBANGUN BACKEND REST API (LARAVEL 13, MYSQL, DOCKER, REDIS & REACT)

Selamat datang! Panduan ini disusun khusus untuk kamu yang baru belajar membuat
aplikasi web bagian belakang (backend) dari nol menggunakan standar resmi
Laravel 13, dengan contoh nyata di lingkungan pemerintahan Indonesia.

Supaya nyaman dibaca langsung di text editor, panduan ini tidak memakai tabel.
Semua penjelasan baris kode juga sudah dimasukkan langsung ke dalam blok kode
menggunakan tanda komentar (`#` atau `//`) agar kamu bisa langsung belajar
sambil mengetik kodenya langkah demi langkah.

===============================================================================
KENALAN DULU DENGAN 6 ALAT YANG KITA PAKAI (ANALOGI KANTOR DINAS)
===============================================================================

Bayangkan aplikasi web pemerintahan ini seperti sebuah Kantor Pelayanan Dinas:

1. React.js (Loket Depan & Formulir Layanan)
   Tampilan layar di browser yang dilihat dan diisi oleh petugas atau warga.

2. REST API (Petugas Kurir Berkas)
   Aturan komunikasi untuk mengirim berkas permintaan (Request) dari loket ke
   ruang kerja, lalu membawa pulang surat balasan dalam format teks rapi (JSON).

3. Laravel 13 (Ruang Kerja & Staf Analis Utama)
   Program PHP di server yang memeriksa kelengkapan berkas, menghitung kuota
   bantuan, memproses persetujuan, dan menyiapkan balasan.

4. MySQL (Ruang Arsip Resmi Daerah)
   Database utama tempat menyimpan seluruh data instansi, bantuan, dan
   permohonan secara permanen agar tidak hilang meski server dimatikan.

5. Redis (Papan Catatan Cepat di Meja Kerja)
   Penyimpanan super cepat di memori (RAM). Daftar dinas atau detail bantuan
   yang sering dilihat ditempel di sini agar staf tidak perlu bolak-balik lari
   ke ruang arsip MySQL.

6. Docker (Ruang Kantor Siap Pakai dalam Kotak)
   Alat untuk membungkus PHP/Laravel, Nginx (pintu gerbang web), MySQL, dan
   Redis ke dalam kotak terpisah (Container). Hasilnya, proyek langsung jalan
   di laptop mana saja tanpa repot menginstal aplikasi satu per satu.

===============================================================================
STUDI KASUS PEMERINTAHAN: SISTEM PENYALURAN BANTUAN DAERAH (e-BANSOS)
===============================================================================

Kita akan membangun 3 data pemerintahan yang saling terhubung dari hulu ke hilir:

1. Instansi (OPD / Dinas Daerah) -> Data Induk
   Contoh: Dinas Sosial (`OPD-01`), Dinas Ketahanan Pangan (`OPD-02`).

2. Bantuan (Program Bantuan Daerah) -> Data Anak milik satu Instansi
   Contoh: Paket Sembako Warga (`BAN-001`) dengan `kuota_tersedia` awal 50.

3. Permohonan (Pengajuan Penyaluran Bantuan) -> Data Transaksi
   Pengajuan paket bantuan dari kelurahan/warga. Saat disetujui (`approve`),
   statusnya berubah menjadi `approved` dan `kuota_tersedia` pada program
   bantuan otomatis berkurang dengan aman.

Alur kerja kita dibagi menjadi 10 langkah berurutan. Ikuti dari Langkah 1
sampai Langkah 10 tanpa melompat, ya!

===============================================================================
LANGKAH 1: MENYIAPKAN RUANG KERJA DENGAN DOCKER (PHP, NGINX, MYSQL, REDIS)
===============================================================================

Alur Kerja Langkah 1:
Sebelum menulis kode Laravel, kita siapkan dulu 4 kotak layanan memakai Docker.
Urutan file yang dibuat: `Dockerfile` -> `docker/nginx/default.conf` ->
`docker-compose.yml` -> `.env`, lalu kita nyalakan lewat terminal.

--- 1.1 Membuat Resep Mesin PHP (`Dockerfile`) ---

Buat file bernama `Dockerfile` (tanpa akhiran) di folder utama proyek Laravel.
Di dalam file ini, kamu harus membuat resep mesin PHP 8.4 lengkap dengan
penghubung MySQL dan Redis, dan nilai port `9000` serta folder `/var/www/html`
tersebut nantinya diambil oleh `docker/nginx/default.conf` dan
`docker-compose.yml`.

```dockerfile
# Ambil sistem dasar PHP versi 8.4 (Laravel 13 mewajibkan PHP minimal 8.3).
# Akhiran "-fpm" berarti PHP ini khusus melayani permintaan yang dikirim oleh Nginx.
FROM php:8.4-fpm

# Perbarui daftar paket Linux dan pasang alat bantu dasar untuk Laravel
# (git, curl, pengolah gambar, dan pembuat file zip).
RUN apt-get update && apt-get install -y \
    git \
    curl \
    zip \
    unzip \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Pasang penghubung agar PHP bisa berbicara dengan database MySQL (pdo_mysql)
# serta fitur bawaan penting lainnya milik Laravel 13.
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip

# Pasang ekstensi "phpredis" agar Laravel terhubung ke Redis dengan kecepatan tinggi.
# Nama "phpredis" ini nanti akan kita tulis di file .env pada baris REDIS_CLIENT.
RUN pecl install redis && docker-php-ext-enable redis

# Salin alat Composer (pengunduh pustaka PHP) langsung dari sumber resminya.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Tentukan folder kerja utama di dalam kotak Docker.
# Alamat "/var/www/html" ini WAJIB SAMA dengan yang ditulis di docker-compose.yml
# dan docker/nginx/default.conf.
WORKDIR /var/www/html

# Salin seluruh file proyek dari laptop ke dalam folder kerja Docker.
COPY . /var/www/html

# Beri izin tulis pada folder storage dan bootstrap/cache agar Laravel tidak
# error saat menulis catatan log atau file sementara.
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# Buka jalur komunikasi nomor 9000 agar Nginx bisa meneruskan permintaan ke PHP.
EXPOSE 9000

# Jalankan mesin PHP-FPM begitu kotak Docker dinyalakan.
CMD ["php-fpm"]
```

--- 1.2 Membuat Pintu Gerbang Web Server (`docker/nginx/default.conf`) ---

Buat folder `docker`, di dalamnya buat folder `nginx`, lalu buat file
`default.conf`.
Di dalam file ini, kamu harus membuat aturan penerusan alamat web ke Laravel,
dan tujuan `app:9000` diambil dari nama layanan `app` di `docker-compose.yml`
serta port `9000` dari `Dockerfile`.

```nginx
server {
    # Nginx mendengarkan permintaan masuk di port 80 (di dalam jaringan Docker).
    # Di docker-compose.yml, port 80 ini disambungkan ke port 8000 laptop kamu.
    listen 80;
    server_name localhost;

    # Arahkan pintu masuk ke folder "public" milik Laravel (tempat index.php berada).
    # Folder "/var/www/html" diambil dari baris WORKDIR pada Dockerfile.
    root /var/www/html/public;

    # Tambahan keamanan dasar browser agar aplikasi pemerintahan lebih aman.
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    # File pertama yang dibuka saat ada permintaan masuk adalah index.php.
    index index.php;
    charset utf-8;

    # Semua alamat API (misalnya /api/instansi) diarahkan masuk ke index.php
    # agar ditangani oleh sistem alamat (Route) milik Laravel.
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Matikan catatan log untuk ikon web dan file robot agar catatan log tetap rapi.
    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Jika halaman tidak ditemukan, serahkan penanganannya ke Laravel.
    error_page 404 /index.php;

    # Setiap kali index.php dipanggil, kirimkan tugasnya ke kotak PHP Laravel.
    location ~ ^/index\.php(/|$) {
        # "app" diambil dari nama layanan "app:" di file docker-compose.yml.
        # "9000" diambil dari baris EXPOSE 9000 di file Dockerfile.
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    # Cegah siapa pun dari luar mengintip file rahasia seperti file .env.
    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

--- 1.3 Menggabungkan 4 Kotak Layanan (`docker-compose.yml`) ---

Buat file `docker-compose.yml` di folder utama proyek Laravel.
Di dalam file ini, kamu harus membuat daftar 4 kotak layanan (`app`, `nginx`,
`mysql`, `redis`), dan nama database serta password-nya diambil dari file `.env`.

```yaml
services:
  # KOTAK 1: Mesin Aplikasi Laravel (PHP 8.4)
  app:
    build:
      context: .
      # Pakai resep dari file "Dockerfile" yang kita buat di langkah 1.1.
      dockerfile: Dockerfile
    container_name: ebansos_app
    restart: unless-stopped
    working_dir: /var/www/html
    volumes:
      # Sambungkan folder proyek di laptop (./) ke /var/www/html di dalam Docker.
      # Jadi saat kamu mengedit kode di laptop, isi di Docker langsung ikut berubah.
      - ./:/var/www/html
    # Tunggu sampai MySQL dan Redis benar-benar sehat baru nyalakan Laravel.
    depends_on:
      mysql:
        condition: service_healthy
      redis:
        condition: service_healthy
    networks:
      - ebansos_network

  # KOTAK 2: Pintu Gerbang Web (Nginx)
  nginx:
    image: nginx:alpine
    container_name: ebansos_nginx
    restart: unless-stopped
    ports:
      # Formatnya "PORT_LAPTOP:PORT_DOCKER".
      # Nanti browser/Postman/React mengakses http://127.0.0.1:8000 lalu diteruskan
      # ke port 80 milik docker/nginx/default.conf.
      - "8000:80"
    volumes:
      - ./:/var/www/html
      # Pasang file pengaturan Nginx dari langkah 1.2 ke dalam kotak Nginx.
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf
    depends_on:
      - app
    networks:
      - ebansos_network

  # KOTAK 3: Database Utama (MySQL 8.0)
  # Nama layanan "mysql" ini nanti ditulis di file .env sebagai DB_HOST=mysql.
  mysql:
    image: mysql:8.0
    container_name: ebansos_mysql
    restart: unless-stopped
    ports:
      - "3306:3306"
    environment:
      # Nilai DB_DATABASE dan DB_PASSWORD diambil otomatis dari file .env.
      # Jika di .env belum diisi, dipakai nilai cadangan setelah tanda ":-".
      MYSQL_DATABASE: ${DB_DATABASE:-ebansos_daerah}
      MYSQL_ROOT_PASSWORD: ${DB_PASSWORD:-secret}
    volumes:
      # Simpan data tabel MySQL di penyimpanan permanen "mysql_data" agar data
      # pemerintahan tidak hilang saat Docker dimatikan.
      - mysql_data:/var/lib/mysql
    # Cek kesehatan otomatis setiap 5 detik untuk memastikan MySQL siap menerima kueri.
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost", "-p${DB_PASSWORD:-secret}"]
      interval: 5s
      timeout: 5s
      retries: 10
    networks:
      - ebansos_network

  # KOTAK 4: Memori Cepat (Redis 7)
  # Nama layanan "redis" ini nanti ditulis di file .env sebagai REDIS_HOST=redis.
  redis:
    image: redis:7-alpine
    container_name: ebansos_redis
    restart: unless-stopped
    ports:
      - "6379:6379"
    # Aktifkan penyimpanan cadangan (--appendonly yes) agar catatan Redis lebih awet.
    command: ["redis-server", "--appendonly", "yes"]
    volumes:
      - redis_data:/data
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 3s
      retries: 5
    networks:
      - ebansos_network

# Daftar penyimpanan permanen untuk MySQL dan Redis.
volumes:
  mysql_data:
  redis_data:

# Jaringan kabel virtual agar ke-4 kotak di atas bisa saling berkomunikasi.
networks:
  ebansos_network:
    driver: bridge
```

--- 1.4 Mengatur Alamat Koneksi Proyek (`.env`) ---

Buka file `.env` di folder utama proyek Laravel lalu sesuaikan isinya.
Di dalam file ini, kamu harus membuat pengaturan koneksi MySQL dan Redis, dan
nilai `DB_HOST=mysql` serta `REDIS_HOST=redis` diambil persis dari nama layanan
yang ada di `docker-compose.yml`.

```dotenv
APP_NAME="e-Bansos Daerah"
APP_ENV=local
APP_DEBUG=true
# Alamat ini cocok dengan port "8000:80" yang diatur di docker-compose.yml.
APP_URL=http://localhost:8000

# --- PENGATURAN MYSQL ---
DB_CONNECTION=mysql
# PENTING: Di dalam Docker, tulis "mysql" (diambil dari nama service di docker-compose.yml),
# BUKAN "127.0.0.1". (Jika suatu saat pakai Laragon/XAMPP tanpa Docker, baru ganti ke 127.0.0.1)
DB_HOST=mysql
DB_PORT=3306
# Nama database & password ini dibaca otomatis oleh docker-compose.yml.
DB_DATABASE=ebansos_daerah
DB_USERNAME=root
DB_PASSWORD=secret

# --- PENGATURAN REDIS (STANDAR LARAVEL 13) ---
# Beri tahu Laravel bahwa penyimpanan cepat (Cache) menggunakan Redis.
# Nilai ini dibaca otomatis oleh file bawaan Laravel: config/cache.php.
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

# "phpredis" diambil dari ekstensi Redis yang kita pasang di Dockerfile.
# (Jika di Windows tanpa Docker, jalankan "composer require predis/predis" lalu ganti jadi predis)
REDIS_CLIENT=phpredis
# Tulis "redis" sesuai nama layanan "redis:" di file docker-compose.yml.
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379
```

--- 1.5 Menyalakan Docker Lewat Terminal ---

Buka terminal di folder proyek Laravel, lalu jalankan perintah ini berurutan.

```bash
# 1. Bangun mesin PHP dari Dockerfile dan nyalakan keempat kotak di latar belakang (-d).
docker compose up -d --build

# 2. Masuk ke kotak "app" untuk memasang pustaka PHP (folder vendor) via Composer.
docker compose exec app composer install

# 3. Buat kunci keamanan rahasia aplikasi (otomatis mengisi APP_KEY di file .env).
docker compose exec app php artisan key:generate

# 4. Pastikan keempat kotak (app, nginx, mysql, redis) berstatus "Up / healthy".
docker compose ps
```

===============================================================================
LANGKAH 2: MEMBUAT DENAH TABEL DATABASE MYSQL (MIGRATION)
===============================================================================

Alur Kerja Langkah 2:
Sekarang MySQL sudah menyala, tapi masih kosong. Kita perlu menggambar "denah
tabel" lewat file Migration di folder `database/migrations/`.
Urutan pembuatannya wajib dari tabel induk (`instansis`), lalu tabel anak
(`bantuans`), baru tabel transaksi (`permohonans`) agar sambungan `id()` dan
`foreignId()` tidak error saat dijalankan di MySQL.

--- 2.1 Perintah Membuat 3 File Migration ---

Jalankan perintah ini di terminal. (Jika tidak memakai Docker, cukup hapus
tulisan `docker compose exec app` di depannya.)

```bash
# "make:migration" = perintah membuat file denah tabel baru di database/migrations/.
# "create_instansis_table" = nama file yang kita tentukan. Laravel otomatis menaruh
# tanggal & jam di depan nama file agar urutan pembuatannya terjaga.
docker compose exec app php artisan make:migration create_instansis_table

# Buat file denah kedua untuk tabel program bantuan pemerintah.
docker compose exec app php artisan make:migration create_bantuans_table

# Buat file denah ketiga untuk tabel permohonan penyaluran bantuan.
docker compose exec app php artisan make:migration create_permohonans_table
```

--- 2.2 File Migration 1: `database/migrations/xxxx_create_instansis_table.php` ---

Di dalam fungsi `up()` ini, kamu harus membuat tabel `'instansis'` beserta
kolom kunci utama `$table->id()`, `'kode_instansi'`, dan `'nama_instansi'`.
Nama tabel jamak `'instansis'` terhubung otomatis ke Model
`app/Models/Instansi.php`, dan kolom `id` yang dihasilkan oleh `$table->id()`
nantinya diambil sebagai patokan oleh `$table->foreignId('instansi_id')` di
file `create_bantuans_table.php`.

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Fungsi up() dijalankan saat kita mengetik "php artisan migrate".
    // Tugasnya: MEMBUAT tabel dan kolom-kolomnya di MySQL.
    public function up(): void
    {
        // Buat tabel bernama "instansis" (huruf kecil + akhiran "s").
        // Nama "instansis" ini terhubung otomatis ke file Model: app/Models/Instansi.php.
        // Nama ini juga nanti ditulis di aturan validasi "unique:instansis,kode_instansi"
        // dan "exists:instansis,id".
        Schema::create('instansis', function (Blueprint $table) {
            // PENJELASAN MENDALAM "$table->id()":
            // 1 baris singkat ini menyuruh MySQL membuat kolom bernama "id" dengan 3 sifat sekaligus:
            //   - BIGINT UNSIGNED : tipe angka bulat super besar yang TIDAK boleh negatif (positif saja).
            //   - AUTO_INCREMENT  : nomor urut otomatis bertambah sendiri (1, 2, 3, dst) setiap ada data baru,
            //                       jadi kamu tidak perlu repot mengisi angka id secara manual.
            //   - PRIMARY KEY     : "Kunci Utama" (ibarat nomor NIK unik setiap baris data).
            //                       Isinya dijamin tidak pernah kosong dan tidak mungkin kembar.
            // KETERKAITAN ANTARFILE:
            //   - Kolom "id" inilah yang nantinya ditunjuk oleh "$table->foreignId('instansi_id')"
            //     di file create_bantuans_table.php.
            //   - Nilai "id" ini juga dicari otomatis oleh URL /api/instansi/{instansi} di routes/api.php.
            $table->id();

            // Kolom teks kode instansi/OPD (maksimal 20 huruf) dan tidak boleh kembar (unique).
            // Nama kolom "kode_instansi" ini nanti didaftarkan di $fillable milik app/Models/Instansi.php.
            $table->string('kode_instansi', 20)->unique();

            // Kolom teks nama instansi/dinas (maksimal 100 huruf).
            // Nama kolom "nama_instansi" ini nanti ditampilkan di app/Http/Resources/InstansiResource.php.
            $table->string('nama_instansi', 100);

            // Otomatis buat 2 kolom pencatat waktu: "created_at" dan "updated_at".
            $table->timestamps();
        });
    }

    // Fungsi down() dijalankan jika kita membatalkan migrasi (rollback).
    public function down(): void
    {
        Schema::dropIfExists('instansis');
    }
};
```

--- 2.3 File Migration 2: `database/migrations/xxxx_create_bantuans_table.php` ---

Di dalam fungsi `up()` ini, kamu harus membuat tabel `'bantuans'` beserta kolom
`$table->id()` dan kolom penghubung `$table->foreignId('instansi_id')`, dan
nilai `'instansi_id'` tersebut diambil dari kolom `'id'` pada tabel
`'instansis'` di langkah 2.2.

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Buat tabel bernama "bantuans", terhubung otomatis ke file Model: app/Models/Bantuan.php.
        Schema::create('bantuans', function (Blueprint $table) {
            // Buat Kunci Utama "id" (BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY) milik tabel "bantuans".
            // Setiap program bantuan punya nomor unik sendiri (1, 2, 3, dst).
            // Nantinya kolom "id" ini ditunjuk oleh "$table->foreignId('bantuan_id')" di tabel "permohonans".
            $table->id();

            // PENJELASAN MENDALAM "$table->foreignId('instansi_id')->constrained(...)->restrictOnDelete()":
            // Ada 3 potongan penting yang saling bekerja sama di sini:
            //
            // 1. $table->foreignId('instansi_id')
            //    - Membuat kolom bernama "instansi_id" dengan tipe data BIGINT UNSIGNED.
            //    - KENAPA HARUS pakai foreignId() dan bukan integer() biasa?
            //      Karena kolom "id" milik induk ("instansis") dibuat dengan $table->id() yang bertipe
            //      BIGINT UNSIGNED. Di MySQL, tipe data kolom penghubung WAJIB 100% SAMA persis dengan
            //      tipe data kolom "id" induknya! Kalau beda tipe, MySQL langsung error saat migrate.
            //    - KENAPA NAMANYA 'instansi_id'?
            //      Aturan baku Laravel: nama_model_induk_huruf_kecil + "_id" (instansi + _id).
            //      Dengan nama ini, relasi belongsTo() di Bantuan.php dan hasMany() di Instansi.php
            //      otomatis tersambung tanpa perlu pengaturan tambahan.
            //
            // 2. ->constrained('instansis')
            //    - Memasang "tali pengikat resmi" (Foreign Key Constraint) di MySQL ke tabel "instansis" kolom "id".
            //    - Artinya: angka yang disimpan di "instansi_id" WAJIB sudah terdaftar di kolom "id" tabel "instansis".
            //      Jika ada yang memaksa memasukkan instansi_id = 999 padahal dinas nomor 999 tidak ada,
            //      MySQL langsung menolak! (Jika argumen dikosongkan menjadi ->constrained(), Laravel sebenarnya
            //      juga pintar menebak tabel 'instansis', tapi menulis eksplisit lebih aman untuk bahasa Indonesia).
            //
            // 3. ->restrictOnDelete()
            //    - Aturan penjagaan jika data induk ingin dihapus.
            //    - Artinya: MySQL AKAN MENOLAK (kode error 1451) jika ada yang mencoba menghapus sebuah Dinas
            //      di tabel "instansis" yang masih punya program bantuan di tabel "bantuans" ini.
            //      Penolakan MySQL ini nanti kita tangkap dengan ramah di InstansiController@destroy (kode 409).
            $table->foreignId('instansi_id')
                ->constrained('instansis')
                ->restrictOnDelete();

            // Kode unik program bantuan (contoh: BAN-001), tidak boleh ada yang kembar.
            $table->string('kode_bantuan', 30)->unique();

            // Nama program bantuan pemerintah (contoh: Paket Sembako Warga).
            $table->string('nama_bantuan', 100);

            // Kolom angka bulat positif (tidak boleh minus) untuk sisa kuota paket bantuan.
            // Jika saat menambah program bantuan kuotanya tidak diisi, MySQL otomatis mengisi 50.
            $table->unsignedInteger('kuota_tersedia')->default(50);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bantuans');
    }
};
```

--- 2.4 File Migration 3: `database/migrations/xxxx_create_permohonans_table.php` ---

Di dalam fungsi `up()` ini, kamu harus membuat tabel `'permohonans'` beserta
kolom `$table->id()`, `$table->foreignId('bantuan_id')`, `'tanggal_permohonan'`,
`'jumlah_paket'`, dan `'status'`, dan nilai `'bantuan_id'` tersebut diambil
dari kolom `'id'` pada tabel `'bantuans'` di langkah 2.3.

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Buat tabel bernama "permohonans", terhubung otomatis ke file Model: app/Models/Permohonan.php.
        Schema::create('permohonans', function (Blueprint $table) {
            // Kunci Utama "id" (BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY) untuk tiap berkas permohonan.
            // Nomor "id" ini nanti dipakai pada alamat persetujuan: PATCH /api/permohonan/{permohonan}/approve
            // dan pada nama gembok Redis: "permohonan:approve:{id}".
            $table->id();

            // PENJELASAN "$table->foreignId('bantuan_id')->constrained('bantuans')->cascadeOnDelete()":
            // 1. foreignId('bantuan_id'): membuat kolom bertipe BIGINT UNSIGNED agar 100% cocok dengan
            //    $table->id() milik tabel "bantuans". Nama "bantuan_id" mengikuti pola: bantuan + _id.
            // 2. ->constrained('bantuans'): mengikat kolom ini ke kolom "id" milik tabel "bantuans"
            //    sehingga tidak mungkin ada permohonan untuk program bantuan fiktif.
            // 3. ->cascadeOnDelete(): PERBEDAAN PENTING DENGAN restrictOnDelete() DI ATAS!
            //    - restrictOnDelete() (pada Instansi -> Bantuan) = LARANG hapus induk jika masih ada anak.
            //    - cascadeOnDelete()  (pada Bantuan -> Permohonan) = IZINKAN hapus induk, lalu OTOMATIS
            //      hapus juga seluruh baris permohonan milik program bantuan tersebut di tabel ini!
            $table->foreignId('bantuan_id')
                ->constrained('bantuans')
                ->cascadeOnDelete();

            // Tanggal pengajuan permohonan (format: YYYY-MM-DD, contoh: 2026-12-01).
            $table->date('tanggal_permohonan');

            // Jumlah paket bantuan yang diajukan (angka bulat positif).
            $table->unsignedInteger('jumlah_paket');

            // Kolom pilihan terbatas (enum): isinya hanya boleh 'pending', 'approved', atau 'rejected'.
            // Nilai bawaan otomatis 'pending' setiap kali permohonan baru masuk.
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permohonans');
    }
};
```

===============================================================================
LANGKAH 3: MEMBUAT JEMBATAN DATA (MODEL) & DATA CONTOH AWAL (SEEDER)
===============================================================================

Alur Kerja Langkah 3:
Supaya kita bisa membaca dan menyimpan data ke MySQL tanpa menulis kalimat SQL
yang panjang, Laravel menyediakan "Model" sebagai wakil setiap tabel. Setelah
membuat 3 Model, kita buat 2 Seeder untuk mengisi data awal dinas dan bantuan,
lalu langsung kita kirim ke MySQL lewat terminal.

--- 3.1 Perintah Membuat Model & Seeder ---

```bash
# Buat 3 file Model di folder app/Models/.
# ATURAN WAJIB: Nama Model selalu diawali huruf besar dan bentuk TUNGGAL (tanpa "s").
docker compose exec app php artisan make:model Instansi
docker compose exec app php artisan make:model Bantuan
docker compose exec app php artisan make:model Permohonan

# Buat 2 file pengisi data contoh awal di folder database/seeders/.
docker compose exec app php artisan make:seeder InstansiSeeder
docker compose exec app php artisan make:seeder BantuanSeeder
```

--- 3.2 File Model 1: `app/Models/Instansi.php` ---

Di dalam file ini, kamu harus membuat daftar izin kolom `$fillable` dan fungsi
relasi `bantuans()`, dan nama kolom `'kode_instansi'` serta `'nama_instansi'`
tersebut diambil persis dari file migration `create_instansis_table.php`.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Nama class "Instansi" (tunggal) otomatis tersambung ke tabel "instansis" (jamak).
// Kolom "id" dari $table->id() otomatis dikenali Laravel sebagai Primary Key tanpa perlu ditulis ulang.
class Instansi extends Model
{
    // Daftar kolom yang BOLEH diisi langsung lewat Instansi::create(...).
    // Nama 'kode_instansi' dan 'nama_instansi' diambil dari create_instansis_table.php.
    // CATATAN: Kolom 'id' TIDAK PERLU dimasukkan ke $fillable karena diisi otomatis oleh MySQL (AUTO_INCREMENT).
    protected $fillable = ['kode_instansi', 'nama_instansi'];

    // Relasi: Satu Instansi/Dinas bisa menyelenggarakan BANYAK Program Bantuan (HasMany).
    // CARA KERJA SAMBUNGAN id & foreignId:
    // Laravel otomatis mencocokkan kolom "id" milik tabel "instansis" dengan kolom
    // "instansi_id" (yang dibuat lewat $table->foreignId('instansi_id')) di tabel "bantuans".
    public function bantuans(): HasMany
    {
        return $this->hasMany(Bantuan::class);
    }
}
```

--- 3.3 File Model 2: `app/Models/Bantuan.php` ---

Di dalam file ini, kamu harus membuat `$fillable`, fungsi `casts()`, serta
relasi `instansi()` dan `permohonans()`, dan semua nama kolomnya (termasuk
foreign key `'instansi_id'`) diambil dari file migration
`create_bantuans_table.php`.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Nama class "Bantuan" (tunggal) otomatis tersambung ke tabel "bantuans" (jamak).
class Bantuan extends Model
{
    // Daftar kolom yang boleh diisi saat menambah atau mengubah program bantuan.
    // Semua nama kolom ini diambil dari file create_bantuans_table.php.
    // PENTING: Kolom foreignId ('instansi_id') WAJIB masuk ke $fillable karena nilainya
    // kita isi saat membuat program bantuan baru! (Berbeda dengan 'id' yang terisi otomatis).
    protected $fillable = ['instansi_id', 'kode_bantuan', 'nama_bantuan', 'kuota_tersedia'];

    // casts() adalah standar Laravel 13 untuk memastikan tipe data selalu konsisten.
    // Kolom 'kuota_tersedia' dipastikan selalu terbaca sebagai angka bulat (integer), bukan teks.
    protected function casts(): array
    {
        return [
            'kuota_tersedia' => 'integer',
        ];
    }

    // Relasi: Satu Program Bantuan dimiliki oleh SATU Instansi/Dinas (BelongsTo).
    // CARA KERJA SAMBUNGAN foreignId -> id:
    // Laravel otomatis membaca kolom "instansi_id" di tabel "bantuans" lalu mencari
    // baris yang punya "id" sama di tabel "instansis".
    // PENTING: Nama fungsi "instansi" ini nanti dipanggil persis sama di
    // BantuanController.php -> Bantuan::with('instansi')
    // dan di BantuanResource.php -> $this->whenLoaded('instansi').
    public function instansi(): BelongsTo
    {
        return $this->belongsTo(Instansi::class);
    }

    // Relasi: Satu Program Bantuan bisa menerima BANYAK Permohonan (HasMany).
    // Mencocokkan "id" di tabel "bantuans" dengan foreignId "bantuan_id" di tabel "permohonans".
    public function permohonans(): HasMany
    {
        return $this->hasMany(Permohonan::class);
    }
}
```

--- 3.4 File Model 3: `app/Models/Permohonan.php` ---

Di dalam file ini, kamu harus membuat `$fillable`, `casts()`, dan relasi
`bantuan()`, dan semua nama kolom di dalamnya (termasuk foreign key
`'bantuan_id'`) diambil dari file migration `create_permohonans_table.php`.

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nama class "Permohonan" (tunggal) otomatis tersambung ke tabel "permohonans" (jamak).
class Permohonan extends Model
{
    // Semua nama kolom ini diambil dari file create_permohonans_table.php.
    // Kolom foreignId 'bantuan_id' wajib ada di $fillable agar bisa diisi saat membuat permohonan.
    protected $fillable = ['bantuan_id', 'tanggal_permohonan', 'jumlah_paket', 'status'];

    // Pastikan kolom 'jumlah_paket' selalu berupa angka bulat (integer).
    protected function casts(): array
    {
        return [
            'jumlah_paket' => 'integer',
        ];
    }

    // Relasi: Satu Permohonan mengacu pada SATU Program Bantuan (BelongsTo).
    // Laravel otomatis membaca kolom foreignId "bantuan_id" di tabel "permohonans"
    // lalu mencocokkannya dengan kolom "id" milik tabel "bantuans".
    // Nama fungsi "bantuan" ini nanti dipanggil persis sama di PermohonanController.php
    // (Permohonan::with('bantuan.instansi')) dan PermohonanResource.php ($this->whenLoaded('bantuan')).
    public function bantuan(): BelongsTo
    {
        return $this->belongsTo(Bantuan::class);
    }
}
```

--- 3.5 File Seeder 1: `database/seeders/InstansiSeeder.php` ---

Di dalam fungsi `run()` ini, kamu harus membuat data awal instansi memakai
`Instansi::create()`, dan kelas `Instansi` serta kolom `'kode_instansi'` dan
`'nama_instansi'` diambil dari `app/Models/Instansi.php`.

```php
<?php

namespace Database\Seeders;

// Panggil Model Instansi yang baru saja dibuat di langkah 3.2.
use App\Models\Instansi;
use Illuminate\Database\Seeder;

class InstansiSeeder extends Seeder
{
    // Fungsi run() otomatis dijalankan saat kita mengetik perintah seeding.
    public function run(): void
    {
        // Masukkan 2 instansi pemerintah daerah ke tabel "instansis".
        // Perhatikan kita TIDAK menulis 'id' -> karena $table->id() otomatis memberi id = 1 dan id = 2.
        Instansi::create([
            'kode_instansi' => 'OPD-01',
            'nama_instansi' => 'Dinas Sosial',
        ]);

        Instansi::create([
            'kode_instansi' => 'OPD-02',
            'nama_instansi' => 'Dinas Ketahanan Pangan',
        ]);
    }
}
```

--- 3.6 File Seeder 2: `database/seeders/BantuanSeeder.php` ---

Di dalam fungsi `run()` ini, kamu harus membuat variabel `$dinsos` dan
`$disketapang` untuk mengambil instansi induk, dan nilai `$dinsos->id` serta
`$disketapang->id` (dari kolom `$table->id()` tabel `instansis`) dimasukkan ke
kolom `'instansi_id'` (`$table->foreignId('instansi_id')`) pada tabel `bantuans`.

```php
<?php

namespace Database\Seeders;

use App\Models\Bantuan;
use App\Models\Instansi;
use Illuminate\Database\Seeder;

class BantuanSeeder extends Seeder
{
    public function run(): void
    {
        // Cari data instansi 'OPD-01' dan 'OPD-02' yang dibuat oleh InstansiSeeder.php.
        // firstOrFail() artinya: ambil baris pertama; kalau tidak ketemu, hentikan & tampilkan error.
        $dinsos      = Instansi::where('kode_instansi', 'OPD-01')->firstOrFail();
        $disketapang = Instansi::where('kode_instansi', 'OPD-02')->firstOrFail();

        // CARA MENGISI KOLOM foreignId ('instansi_id'):
        // Ambil nilai "$dinsos->id" (yang dibuat otomatis oleh $table->id() di tabel instansis)
        // lalu simpan ke kolom 'instansi_id' (yang dibuat oleh $table->foreignId() di tabel bantuans).
        // JANGAN menebak angka secara manual seperti 'instansi_id' => 1, selalu ambil dari $dinsos->id!
        // Kolom 'kuota_tersedia' sengaja tidak ditulis agar otomatis terisi angka 50 dari MySQL.
        Bantuan::create([
            'instansi_id'  => $dinsos->id,
            'kode_bantuan' => 'BAN-001',
            'nama_bantuan' => 'Paket Sembako Warga',
        ]);

        Bantuan::create([
            'instansi_id'  => $disketapang->id,
            'kode_bantuan' => 'BAN-002',
            'nama_bantuan' => 'Bantuan Bibit Pangan',
        ]);
    }
}
```

--- 3.7 File Seeder Utama: `database/seeders/DatabaseSeeder.php` ---

Di dalam fungsi `run()` ini, kamu harus membuat daftar urutan seeder di dalam
`$this->call([...])`, dan nama kelas yang dipanggil diambil dari
`InstansiSeeder.php` dan `BantuanSeeder.php`.

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Panggil seeder secara berurutan di dalam tanda kurung siku [ ... ].
        // JEBAKAN PEMULA: Jangan pernah lupa tanda kurung siku [...]!
        // Tanpa kurung siku, hanya seeder pertama yang jalan dan yang kedua terlewat.
        // InstansiSeeder WAJIB duluan karena BantuanSeeder butuh nilai "id" dari instansi
        // untuk mengisi kolom foreignId "instansi_id".
        $this->call([
            InstansiSeeder::class,
            BantuanSeeder::class,
        ]);
    }
}
```

--- 3.8 Menjalankan Migration & Seeder ke MySQL ---

```bash
# migrate:fresh = hapus tabel lama lalu bangun ulang seluruh tabel dari Langkah 2.
# --seed        = setelah tabel selesai dibuat, langsung jalankan DatabaseSeeder.php.
docker compose exec app php artisan migrate:fresh --seed
```

===============================================================================
LANGKAH 4: MEMBUAT PETUGAS PEMERIKSA BERKAS (FORM REQUEST)
===============================================================================

Alur Kerja Langkah 4:
Sebelum berkas kiriman dari React atau Postman masuk ke ruang kerja Controller,
kita pasang "petugas loket pemeriksa formulir" bernama Form Request. Jika ada
kolom kosong, tanggal tidak sah, `foreignId` tidak terdaftar, atau kode kembar,
Laravel langsung menolaknya dengan kode status `422` beserta daftar
kesalahannya dalam JSON.

--- 4.1 Perintah Membuat 5 File Form Request ---

```bash
# Buat file pemeriksa untuk Tambah (Store) dan Ubah (Update) di folder app/Http/Requests/.
docker compose exec app php artisan make:request StoreInstansiRequest
docker compose exec app php artisan make:request UpdateInstansiRequest
docker compose exec app php artisan make:request StoreBantuanRequest
docker compose exec app php artisan make:request UpdateBantuanRequest
docker compose exec app php artisan make:request StorePermohonanRequest
```

--- 4.2 File: `app/Http/Requests/StoreInstansiRequest.php` ---

Di dalam fungsi `rules()` ini, kamu harus membuat syarat untuk `'kode_instansi'`
dan `'nama_instansi'`, dan nama tabel `'instansis'` pada aturan `unique`
diambil persis dari file migration `create_instansis_table.php`.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInstansiRequest extends FormRequest
{
    // Fungsi authorize() mengatur apakah pengirim boleh menjalankan permintaan ini.
    // WAJIB diubah dari "false" menjadi "true" (kalau tetap false, muncul error 403).
    public function authorize(): bool
    {
        return true;
    }

    // Fungsi rules() berisi syarat wajib bagi setiap kolom yang dikirim pengguna.
    public function rules(): array
    {
        return [
            // 'required' = wajib diisi.
            // 'string'   = harus berupa teks.
            // 'max:20'   = maksimal 20 huruf (sesuai batas kolom di create_instansis_table.php).
            // 'unique:instansis,kode_instansi' = cek tabel "instansis", kode tidak boleh kembar!
            'kode_instansi' => ['required', 'string', 'max:20', 'unique:instansis,kode_instansi'],

            // Nama instansi wajib diisi, berupa teks, maksimal 100 huruf.
            'nama_instansi' => ['required', 'string', 'max:100'],
        ];
    }
}
```

--- 4.3 File: `app/Http/Requests/UpdateInstansiRequest.php` ---

Di dalam fungsi `rules()` ini, kamu harus membuat aturan
`Rule::unique()->ignore()`, dan nilai `$this->route('instansi')` diambil dari
parameter URL `{instansi}` (yang merujuk pada kolom `$table->id()` instansi)
yang otomatis dibuat oleh `routes/api.php`.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
// Impor kelas Rule agar bisa memakai fitur ->ignore() saat mengubah data.
use Illuminate\Validation\Rule;

class UpdateInstansiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Kenapa butuh Rule::unique()->ignore(...) saat Edit/Update?
            // Jika petugas hanya mengubah nama dinas tanpa mengganti kode OPD-nya,
            // tanpa ignore() Laravel akan menolak karena mengira kode itu sudah terpakai (oleh dirinya sendiri!).
            // $this->route('instansi') mengambil data/nilai "id" instansi yang sedang diedit
            // dari URL /api/instansi/{instansi} agar dikecualikan dari pengecekan duplikat.
            'kode_instansi' => [
                'required',
                'string',
                'max:20',
                Rule::unique('instansis', 'kode_instansi')->ignore($this->route('instansi')),
            ],
            'nama_instansi' => ['required', 'string', 'max:100'],
        ];
    }
}
```

--- 4.4 File: `app/Http/Requests/StoreBantuanRequest.php` ---

Di dalam fungsi `rules()` ini, kamu harus membuat aturan untuk 4 kolom bantuan,
dan nama tabel `'instansis'` serta kolom `'id'` pada `exists:instansis,id`
diambil dari `create_instansis_table.php` untuk memeriksa keamanan kolom
foreignId `'instansi_id'`.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBantuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // PENJAGAAN UNTUK KOLOM foreignId ('instansi_id'):
            // 'exists:instansis,id' artinya Laravel memeriksa ke tabel "instansis" kolom "id"
            // (yang dibuat oleh $table->id() di langkah 2.2) SEBELUM menyimpan ke MySQL.
            // Jika pengguna mengirim instansi_id yang tidak ada, Laravel membalas error 422 yang rapi,
            // bukan error crash 500 dari penolakan Foreign Key MySQL!
            'instansi_id'    => ['required', 'integer', 'exists:instansis,id'],

            // Pastikan kode_bantuan belum pernah dipakai di tabel "bantuans".
            'kode_bantuan'   => ['required', 'string', 'max:30', 'unique:bantuans,kode_bantuan'],

            // Nama program bantuan wajib diisi, maksimal 100 huruf.
            'nama_bantuan'   => ['required', 'string', 'max:100'],

            // 'nullable' = boleh tidak dikirim (nanti MySQL otomatis mengisi angka 50).
            // Jika dikirim, harus berupa angka bulat minimal 0 (tidak boleh minus).
            'kuota_tersedia' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
```

--- 4.5 File: `app/Http/Requests/UpdateBantuanRequest.php` ---

Di dalam fungsi `rules()` ini, kamu harus membuat aturan validasi edit program
bantuan dengan mengecualikan ID milik bantuan itu sendiri lewat
`$this->route('bantuan')`, dan nama `'bantuan'` tersebut diambil dari parameter
URL `/api/bantuan/{bantuan}` di `routes/api.php`.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBantuanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Pastikan foreignId 'instansi_id' yang dipilih benar-benar ada di kolom "id" tabel "instansis".
            'instansi_id' => ['required', 'integer', 'exists:instansis,id'],

            // Abaikan kode_bantuan milik data yang sedang diedit lewat $this->route('bantuan').
            'kode_bantuan' => [
                'required',
                'string',
                'max:30',
                Rule::unique('bantuans', 'kode_bantuan')->ignore($this->route('bantuan')),
            ],

            'nama_bantuan' => ['required', 'string', 'max:100'],

            // TIPS KEAMANAN PEMERINTAHAN:
            // Kolom 'kuota_tersedia' sengaja TIDAK dimasukkan di sini!
            // Tujuannya agar saat petugas memperbaiki salah ketik nama bantuan,
            // sisa kuota hasil penyaluran tidak pernah tidak sengaja tertimpa atau ter-reset.
        ];
    }
}
```

--- 4.6 File: `app/Http/Requests/StorePermohonanRequest.php` ---

Di dalam fungsi `rules()` ini, kamu harus membuat validasi untuk foreignId
`'bantuan_id'`, `'tanggal_permohonan'`, dan `'jumlah_paket'`, dan nama tabel
`'bantuans'` beserta kolom `'id'` pada aturan `exists:bantuans,id` diambil dari
file `create_bantuans_table.php`.

```php
<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePermohonanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Pastikan nilai foreignId 'bantuan_id' benar-benar ada di kolom "id" milik tabel "bantuans".
            'bantuan_id'         => ['required', 'integer', 'exists:bantuans,id'],

            // 'date' = harus berupa format tanggal yang sah (contoh: "2026-12-01").
            'tanggal_permohonan' => ['required', 'date'],

            // Jumlah paket yang diajukan minimal 1 (tidak boleh 0 atau angka minus).
            'jumlah_paket'       => ['required', 'integer', 'min:1'],

            // TIPS KEAMANAN PENTING:
            // Kolom 'status' sengaja TIDAK dimasukkan di sini!
            // Jadi pengirim tidak bisa curang mengirim {"status": "approved"} saat baru mengajukan.
        ];
    }
}
```

===============================================================================
LANGKAH 5: MEMBUNGKUS DATA MENJADI SURAT BALASAN JSON RAPI (API RESOURCE)
===============================================================================

Alur Kerja Langkah 5:
Data mentah yang baru diambil dari MySQL kadang masih membawa kolom internal
yang tidak diperlukan oleh tampilan web. API Resource bertugas menyaring dan
menyusun ulang data menjadi format JSON yang seragam, rapi, dan hemat kueri.

--- 5.1 Perintah Membuat 3 File API Resource ---

```bash
# Buat 3 file pembungkus JSON di folder app/Http/Resources/.
docker compose exec app php artisan make:resource InstansiResource
docker compose exec app php artisan make:resource BantuanResource
docker compose exec app php artisan make:resource PermohonanResource
```

--- 5.2 File: `app/Http/Resources/InstansiResource.php` ---

Di dalam fungsi `toArray()` ini, kamu harus membuat array balasan JSON, dan
nilai `$this->id`, `$this->kode_instansi`, serta `$this->nama_instansi` diambil
langsung dari kolom objek Model `app/Models/Instansi.php`.

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstansiResource extends JsonResource
{
    // Fungsi toArray() mengubah satu data Model Instansi menjadi format JSON.
    // Laravel otomatis membungkus hasilnya di dalam kunci "data": { ... }.
    public function toArray(Request $request): array
    {
        return [
            // $this->id diambil dari kolom Primary Key ($table->id()) milik tabel "instansis".
            // Di React, angka "id" ini nanti dipakai sebagai nilai <option value={unit.id}> di dropdown!
            'id'            => $this->id,
            'kode_instansi' => $this->kode_instansi,
            'nama_instansi' => $this->nama_instansi,
        ];
    }
}
```

--- 5.3 File: `app/Http/Resources/BantuanResource.php` ---

Di dalam fungsi `toArray()` ini, kamu harus membuat susunan JSON program bantuan
beserta dinas penyelenggaranya, dan nama `'instansi'` di dalam
`$this->whenLoaded('instansi')` diambil dari nama fungsi relasi `instansi()` di
`app/Models/Bantuan.php`.

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BantuanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Semua nilai $this->... diambil dari kolom Model Bantuan.php.
            'id'             => $this->id,
            'kode_bantuan'   => $this->kode_bantuan,
            'nama_bantuan'   => $this->nama_bantuan,
            'kuota_tersedia' => $this->kuota_tersedia,

            // Bungkus data dinas penyelenggara (yang terhubung lewat foreignId 'instansi_id')
            // menggunakan InstansiResource (file 5.2).
            // $this->whenLoaded('instansi') artinya: tampilkan data instansi HANYA JIKA
            // Controller sudah memanggil with('instansi') atau load('instansi').
            // Ini mencegah kebocoran performa (N+1 Query) ke database MySQL!
            'instansi' => new InstansiResource($this->whenLoaded('instansi')),
        ];
    }
}
```

--- 5.4 File: `app/Http/Resources/PermohonanResource.php` ---

Di dalam fungsi `toArray()` ini, kamu harus membuat susunan JSON permohonan
beserta program bantuannya, dan nama `'bantuan'` di dalam
`$this->whenLoaded('bantuan')` diambil dari fungsi relasi `bantuan()` milik
`app/Models/Permohonan.php`.

```php
<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermohonanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Semua nilai $this->... diambil dari kolom Model Permohonan.php.
            'id'                 => $this->id,
            'tanggal_permohonan' => $this->tanggal_permohonan,
            'jumlah_paket'       => $this->jumlah_paket,
            'status'             => $this->status,

            // Tampilkan data program bantuan (yang terhubung lewat foreignId 'bantuan_id')
            // melalui BantuanResource hanya jika Controller sudah memuat relasi 'bantuan'.
            'bantuan' => new BantuanResource($this->whenLoaded('bantuan')),
        ];
    }
}
```

===============================================================================
LANGKAH 6: MENULIS OTAK LOGIKA CRUD, MYSQL & REDIS (CONTROLLER)
===============================================================================

Alur Kerja Langkah 6:
Controller adalah ruang kerja utama aplikasi kita. Ia menerima data yang sudah
lolos pemeriksaan Form Request (Langkah 4), memprosesnya ke MySQL lewat Model
(Langkah 3), mempercepat akses data dengan Redis, lalu mengirim surat balasan
lewat pembungkus API Resource (Langkah 5).

--- 6.1 Perintah Membuat 3 File Controller ---

```bash
# Buat 3 file Controller di folder app/Http/Controllers/.
# Flag "--api" otomatis membuatkan 5 kerangka fungsi CRUD (index, store, show, update, destroy).
docker compose exec app php artisan make:controller InstansiController --api
docker compose exec app php artisan make:controller BantuanController --api
docker compose exec app php artisan make:controller PermohonanController --api
```

--- 6.2 File Controller 1: `app/Http/Controllers/InstansiController.php` ---

Di dalam file ini, kamu harus membuat 5 fungsi CRUD lengkap (`index`, `store`,
`show`, `update`, `destroy`) ditambah cache Redis. Data tervalidasi diambil
dari `StoreInstansiRequest` dan `UpdateInstansiRequest`, data tabel diambil
dari Model `Instansi`, dan jalur Redis diambil dari `CACHE_STORE=redis` di `.env`.

```php
<?php

namespace App\Http\Controllers;

// Panggil pemeriksa validasi (Langkah 4), pembungkus JSON (Langkah 5), dan Model (Langkah 3).
use App\Http\Requests\StoreInstansiRequest;
use App\Http\Requests\UpdateInstansiRequest;
use App\Http\Resources\InstansiResource;
use App\Models\Instansi;
// Panggil penangkap error MySQL dan alat penghubung Redis (Cache).
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class InstansiController extends Controller
{
    // Label tetap untuk menyimpan daftar seluruh instansi di papan cepat Redis.
    private const CACHE_KEY_ALL = 'instansi:all';

    // 1. READ (Lihat Semua Instansi/Dinas) -> Dipanggil oleh GET /api/instansi
    public function index()
    {
        // Cache::remember() bekerja dalam 2 kondisi otomatis di Redis:
        // - Pertama kali dibuka (belum ada di Redis): ambil dari MySQL, lalu simpan di Redis 600 detik (10 menit).
        // - Kunjungan berikutnya (sudah ada di Redis): langsung ambil dari Redis super cepat TANPA tanya MySQL!
        $instansis = Cache::remember(self::CACHE_KEY_ALL, 600, function () {
            // Ambil seluruh baris tabel "instansis" diurutkan berdasarkan "kode_instansi".
            return Instansi::orderBy('kode_instansi')->get();
        });

        // Bungkus daftar data dengan InstansiResource::collection() (otomatis kode status 200 OK).
        return InstansiResource::collection($instansis);
    }

    // 2. CREATE (Tambah Instansi Baru) -> Dipanggil oleh POST /api/instansi
    // Memasang "StoreInstansiRequest $request" membuat pemeriksaan jalan otomatis sebelum masuk ke sini.
    public function store(StoreInstansiRequest $request)
    {
        // $request->validated() mengambil HANYA data yang lolos aturan StoreInstansiRequest.
        $instansi = Instansi::create($request->validated());

        // WAJIB (Cache Invalidation): Hapus catatan lama di Redis!
        // Kenapa? Karena baru saja ada dinas baru. Kalau tidak dihapus, pengguna yang memanggil
        // GET /api/instansi masih akan melihat daftar lama selama 10 menit ke depan.
        Cache::forget(self::CACHE_KEY_ALL);

        // Balas dengan InstansiResource dan kode status 201 (Created / Berhasil Dibuat).
        return (new InstansiResource($instansi))
            ->response()
            ->setStatusCode(201);
    }

    // 3. READ DETAIL (Lihat 1 Instansi) -> Dipanggil oleh GET /api/instansi/{instansi}
    // Menulis "Instansi $instansi" otomatis menyuruh Laravel mencari nomor dari URL
    // ke kolom Primary Key "id" ($table->id()) milik tabel "instansis".
    // Jika ID tidak ketemu di MySQL, Laravel otomatis membalas 404 Not Found.
    public function show(Instansi $instansi)
    {
        return new InstansiResource($instansi);
    }

    // 4. UPDATE (Ubah Data Instansi) -> Dipanggil oleh PUT /api/instansi/{instansi}
    public function update(UpdateInstansiRequest $request, Instansi $instansi)
    {
        // Simpan perubahan data yang lolos pemeriksaan UpdateInstansiRequest.
        $instansi->update($request->validated());

        // Ambil ulang data terbaru dari MySQL ke variabel $instansi.
        $instansi->refresh();

        // Hapus catatan lama di Redis agar nama/kode dinas yang baru langsung muncul.
        Cache::forget(self::CACHE_KEY_ALL);

        return new InstansiResource($instansi);
    }

    // 5. DELETE (Hapus Instansi) -> Dipanggil oleh DELETE /api/instansi/{instansi}
    public function destroy(Instansi $instansi)
    {
        // Bungkus dengan try { ... } catch { ... } untuk menangkap penolakan MySQL
        // karena pada foreignId('instansi_id') di create_bantuans_table.php kita memasang ->restrictOnDelete().
        try {
            $instansi->delete();

            // Jika berhasil dihapus, bersihkan juga catatan lama di Redis.
            Cache::forget(self::CACHE_KEY_ALL);

            return response()->json([
                'message' => 'Data instansi berhasil dihapus.',
            ], 200);
        } catch (QueryException $e) {
            // Kode 1451 (MySQL) atau '23000' (SQL) menandakan data ditolak hapus karena kolom "id"
            // dinas ini masih dipakai oleh kolom foreignId "instansi_id" di tabel "bantuans".
            if (($e->errorInfo[1] ?? null) === 1451 || $e->getCode() === '23000') {
                // Balas dengan kode status 409 (Conflict / Bentrok) dan pesan ramah, BUKAN error 500!
                return response()->json([
                    'message' => 'Instansi tidak dapat dihapus karena masih memiliki program bantuan aktif.',
                ], 409);
            }

            // Jika error MySQL berasal dari sebab lain, lempar ulang agar tidak tersembunyi.
            throw $e;
        }
    }
}
```

--- 6.3 File Controller 2: `app/Http/Controllers/BantuanController.php` ---

Di dalam file ini, kamu harus membuat 5 fungsi CRUD program bantuan lengkap
dengan filter instansi, pencarian teks, dan cache Redis per satu ID bantuan.
Nilai filter `instansi_id` dan `search` diambil dari parameter URL kiriman
pengguna (contoh: `/api/bantuan?instansi_id=1&search=Sembako`), sedangkan nama
relasi `'instansi'` diambil dari `app/Models/Bantuan.php`.

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBantuanRequest;
use App\Http\Requests\UpdateBantuanRequest;
use App\Http\Resources\BantuanResource;
use App\Models\Bantuan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BantuanController extends Controller
{
    // 1. READ (Lihat Daftar Bantuan + Filter Instansi & Pencarian) -> GET /api/bantuan
    public function index(Request $request)
    {
        // Siapkan kueri ke tabel "bantuans" sambil langsung memuat data relasi "instansi".
        // Nama 'instansi' diambil dari fungsi instansi() di app/Models/Bantuan.php
        // (yang menyambungkan foreignId 'instansi_id' dengan 'id' di tabel 'instansis').
        $query = Bantuan::with('instansi');

        // Jika pengguna memilih filter dinas (misal ?instansi_id=1), saring lewat kolom foreignId 'instansi_id'.
        // filled() mengecek apakah parameter dikirim DAN tidak kosong.
        if ($request->filled('instansi_id')) {
            $query->where('instansi_id', $request->instansi_id);
        }

        // Jika pengguna mengetik kata di kotak pencarian (misal ?search=Sembako).
        if ($request->filled('search')) {
            $search = $request->search;

            // PENTING: Bungkus pencarian OR di dalam function ($q) { ... }!
            // Ini seperti memberi tanda kurung SQL:
            // WHERE instansi_id = 1 AND (kode_bantuan LIKE ... OR nama_bantuan LIKE ...).
            // Tanpa pembungkus ini, filter instansi di atas bisa bocor menampilkan dinas lain!
            $query->where(function ($q) use ($search) {
                $q->where('kode_bantuan', 'like', "%{$search}%")
                    ->orWhere('nama_bantuan', 'like', "%{$search}%");
            });
        }

        // Eksekusi pencarian dan urutkan dari program bantuan yang paling baru dibuat.
        $bantuans = $query->latest()->get();

        return BantuanResource::collection($bantuans);
    }

    // 2. CREATE (Tambah Program Bantuan Baru) -> POST /api/bantuan
    public function store(StoreBantuanRequest $request)
    {
        // Simpan data yang lolos pemeriksaan StoreBantuanRequest.
        $bantuan = Bantuan::create($request->validated());

        // Panggil refresh() supaya nilai bawaan kuota_tersedia = 50 dari MySQL masuk ke $bantuan.
        $bantuan->refresh();

        // Muat juga data dinasnya agar langsung tampil di balasan JSON BantuanResource.
        $bantuan->load('instansi');

        return (new BantuanResource($bantuan))
            ->response()
            ->setStatusCode(201);
    }

    // 3. READ DETAIL (Lihat 1 Program Bantuan + Cache Redis per ID) -> GET /api/bantuan/{bantuan}
    // Sengaja memakai "int $bantuan" (angka ID biasa), BUKAN "Bantuan $bantuan".
    // Kenapa? Supaya kita bisa mengecek ke Redis dulu sebelum mengetuk pintu MySQL!
    public function show(int $bantuan)
    {
        // Simpan di Redis dengan label unik per ID, contoh: "bantuan:detail:1", selama 300 detik (5 menit).
        $cachedBantuan = Cache::remember("bantuan:detail:{$bantuan}", 300, function () use ($bantuan) {
            // Baris ini HANYA berjalan jika datanya belum ada di Redis.
            // findOrFail() mencari berdasarkan kolom Primary Key "id" ($table->id()) dan membalas 404 jika tidak ada.
            return Bantuan::with('instansi')->findOrFail($bantuan);
        });

        return new BantuanResource($cachedBantuan);
    }

    // 4. UPDATE (Ubah Data Program Bantuan) -> PUT /api/bantuan/{bantuan}
    public function update(UpdateBantuanRequest $request, Bantuan $bantuan)
    {
        $bantuan->update($request->validated());
        $bantuan->refresh();
        $bantuan->load('instansi');

        // Hapus catatan detail bantuan ini di Redis (pakai label yang sama persis dengan di show())
        // agar perubahan langsung terbaca oleh pengguna lain.
        Cache::forget("bantuan:detail:{$bantuan->id}");

        return new BantuanResource($bantuan);
    }

    // 5. DELETE (Hapus Program Bantuan) -> DELETE /api/bantuan/{bantuan}
    public function destroy(Bantuan $bantuan)
    {
        // Catat nomor ID-nya dulu sebelum barisnya dihapus dari MySQL.
        $bantuanId = $bantuan->id;

        // Hapus bantuan dari MySQL.
        // Karena foreignId('bantuan_id') di tabel "permohonans" memakai ->cascadeOnDelete(),
        // semua riwayat permohonan yang menunjuk ke ID bantuan ini otomatis ikut terhapus oleh MySQL.
        $bantuan->delete();

        // Bersihkan juga catatan detail bantuan ini di Redis.
        Cache::forget("bantuan:detail:{$bantuanId}");

        return response()->json([
            'message' => 'Data program bantuan berhasil dihapus.',
        ], 200);
    }
}
```

--- 6.4 File Controller 3: `app/Http/Controllers/PermohonanController.php` ---

Di dalam file ini, kamu harus membuat fungsi `index()`, `store()`, dan
`approve()`, di mana nilai `$validated` diambil dari `StorePermohonanRequest`,
data program bantuan diambil dari relasi `$permohonan->bantuan` di
`app/Models/Permohonan.php`, gembok antrean ganda diambil dari Redis
(`Cache::lock`), dan perubahan dua tabel sekaligus dilindungi oleh
`DB::transaction()`.

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePermohonanRequest;
use App\Http\Resources\PermohonanResource;
use App\Models\Bantuan;
use App\Models\Permohonan;
use Illuminate\Support\Facades\Cache;
// Panggil alat transaksi database MySQL (DB::transaction).
use Illuminate\Support\Facades\DB;

class PermohonanController extends Controller
{
    // 1. READ (Lihat Daftar Permohonan Bantuan) -> GET /api/permohonan
    public function index()
    {
        // with('bantuan.instansi') = muat relasi "bantuan" (di Permohonan.php via foreignId bantuan_id)
        // sekaligus relasi "instansi" (di Bantuan.php via foreignId instansi_id) dalam sekali jalan.
        $permohonans = Permohonan::with('bantuan.instansi')->latest()->get();

        return PermohonanResource::collection($permohonans);
    }

    // 2. CREATE (Ajukan Permohonan Bantuan Baru) -> POST /api/permohonan
    public function store(StorePermohonanRequest $request)
    {
        // Ambil data yang lolos StorePermohonanRequest (bantuan_id, tanggal_permohonan, jumlah_paket).
        $validated = $request->validated();

        // Cari program bantuan di tabel "bantuans" menggunakan nilai foreignId 'bantuan_id'.
        $bantuan = Bantuan::findOrFail($validated['bantuan_id']);

        // Cek aturan dinas: apakah jumlah paket yang diajukan melebihi kuota yang tersedia?
        if ($validated['jumlah_paket'] > $bantuan->kuota_tersedia) {
            // Jika kuota kurang, tolak sebelum menulis ke database dengan kode status 422.
            return response()->json([
                'message' => 'Permohonan ditolak. Jumlah paket melebihi kuota tersedia (' . $bantuan->kuota_tersedia . ' paket).',
            ], 422);
        }

        // Simpan permohonan ke MySQL (kolom status otomatis terisi 'pending' oleh MySQL).
        $permohonan = Permohonan::create($validated);
        $permohonan->refresh();
        $permohonan->load('bantuan.instansi');

        return (new PermohonanResource($permohonan))
            ->response()
            ->setStatusCode(201);
    }

    // 3. APPROVE (Setujui Permohonan + Potong Kuota) -> PATCH /api/permohonan/{permohonan}/approve
    public function approve(Permohonan $permohonan)
    {
        // GEMBOK REDIS (Atomic Lock):
        // Bayangkan ada 2 petugas dinas mengklik tombol "Setujui" pada berkas yang sama di detik yang sama!
        // Cache::lock() memasang gembok di Redis selama maksimal 10 detik untuk ID permohonan ini.
        $lock = Cache::lock("permohonan:approve:{$permohonan->id}", 10);

        // Jika gembok sedang dipegang petugas lain ($lock->get() bernilai false), tolak dengan 409.
        if (! $lock->get()) {
            return response()->json([
                'message' => 'Permohonan sedang diproses oleh petugas lain. Silakan coba sesaat lagi.',
            ], 409);
        }

        // Gunakan try { ... } finally { $lock->release(); } agar gembok Redis PASTI dibuka kembali
        // walaupun terjadi error di tengah jalan.
        try {
            // Segarkan data permohonan dari MySQL untuk memastikan status paling mutakhir.
            $permohonan->refresh();

            // Penjagaan 1: Cegah persetujuan ganda! Hanya permohonan berstatus 'pending' yang boleh disetujui.
            if ($permohonan->status !== 'pending') {
                return response()->json([
                    'message' => 'Permohonan ini sudah diproses sebelumnya (status: ' . $permohonan->status . ').',
                ], 422);
            }

            // Ambil data program bantuan milik permohonan ini lewat relasi bantuan() di Permohonan.php.
            $bantuan = $permohonan->bantuan;

            // Penjagaan 2: Cek ulang kuota (siapa tahu kuota baru saja terpakai oleh permohonan lain).
            if ($permohonan->jumlah_paket > $bantuan->kuota_tersedia) {
                return response()->json([
                    'message' => 'Persetujuan ditolak. Kuota bantuan tidak mencukupi (' . $bantuan->kuota_tersedia . ' paket tersisa).',
                ], 422);
            }

            // TRANSAKSI ATOMIK MYSQL (DB::transaction):
            // Kita mengubah 2 tabel sekaligus (ubah status di "permohonans" DAN potong kuota di "bantuans").
            // Prinsipnya "Semua Berhasil atau Semua Batal" (Rollback).
            // Jadi jika server mati atau error di tengah jalan, tidak mungkin status jadi 'approved'
            // tapi kuota bantuan lupa terpotong!
            DB::transaction(function () use ($permohonan, $bantuan) {
                $permohonan->update(['status' => 'approved']);
                // decrement() menyuruh MySQL langsung mengurangi kolom 'kuota_tersedia' sebesar jumlah paket.
                $bantuan->decrement('kuota_tersedia', $permohonan->jumlah_paket);
            });

            // Karena 'kuota_tersedia' pada bantuan baru saja berkurang, hapus catatan lama bantuan ini
            // di Redis (label yang sama dipakai oleh BantuanController@show).
            Cache::forget("bantuan:detail:{$bantuan->id}");

            $permohonan->refresh();
            $permohonan->load('bantuan.instansi');

            return (new PermohonanResource($permohonan))
                ->response()
                ->setStatusCode(200);
        } finally {
            // Buka gembok Redis setelah proses selesai.
            $lock->release();
        }
    }
}
```

===============================================================================
LANGKAH 7: MEMBATASI BANJIR PERMINTAAN (RATE LIMITING) & CEK REDIS
===============================================================================

Alur Kerja Langkah 7:
Website pemerintahan rawan menerima lonjakan akses atau spam. Redis bisa kita
pakai sebagai penghitung batas permintaan per menit (Rate Limiting) agar server
tetap stabil. Setelah itu, kita pelajari cara mengintip isi Redis dari terminal.

--- 7.1 File: `app/Providers/AppServiceProvider.php` ---

Di dalam fungsi `boot()` ini, kamu harus membuat aturan pembatas bernama `'api'`,
dan nama `'api'` tersebut nantinya akan dipanggil di `routes/api.php` melalui
perintah `middleware('throttle:api')`.

```php
<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Buat pembatas akses bernama 'api' yang otomatis dihitung super cepat di Redis.
        // Setiap pengguna (berdasarkan ID login atau alamat IP) maksimal boleh mengirim
        // 60 permintaan dalam 1 menit. Jika lewat 60 kali, otomatis dibalas kode 429.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
```

--- 7.2 Cara Mengintip & Membuktikan Redis Bekerja di Terminal ---

Nanti setelah kamu mencoba memanggil `GET http://127.0.0.1:8000/api/instansi`,
jalankan perintah ini di terminal untuk membuktikan data benar-benar masuk ke Redis.

```bash
# 1. Tes menyapa kotak Redis. Jika sehat, Redis membalas "PONG".
docker compose exec redis redis-cli ping

# 2. Lihat semua daftar label (key) yang sedang tersimpan di memori Redis.
# Di Laravel 13, nama labelnya punya awalan bawaan seperti "...-cache-instansi:all".
docker compose exec redis redis-cli KEYS "*"

# 3. Lihat sisa waktu hidup catatan (dalam detik) sebelum otomatis kedaluwarsa.
docker compose exec redis redis-cli TTL "tempel_nama_key_dari_nomor_2_di_sini"

# 4. Uji hapus otomatis (Cache Invalidation):
#    Coba tambah 1 dinas baru lewat POST /api/instansi, lalu jalankan KEYS "*" lagi.
#    Catatan "instansi:all" pasti langsung hilang karena dihapus oleh Cache::forget()!

# 5. Bersihkan seluruh isi cache Redis kapan saja jika diperlukan.
docker compose exec app php artisan cache:clear
```

===============================================================================
LANGKAH 8: MENDAFTARKAN ALAMAT URL (ROUTE) & IZIN BROWSER (CORS)
===============================================================================

Alur Kerja Langkah 8:
Semua Controller sudah siap bekerja, sekarang kita buat papan petunjuk alamat
URL di `routes/api.php` (terhubung lewat `bootstrap/app.php`) dan membuka izin
CORS di `config/cors.php` agar browser tidak memblokir permintaan dari React.js.

--- 8.1 Perintah Memunculkan File Route API & CORS ---

```bash
# 1. Buat file routes/api.php dan sambungkan otomatis ke bootstrap/app.php.
#    (Jika ditanya mau menjalankan migrasi tambahan, boleh ketik "no" dulu).
docker compose exec app php artisan install:api

# 2. Munculkan file config/cors.php agar kita bisa mengatur izin akses untuk React.js.
docker compose exec app php artisan config:publish cors
```

--- 8.2 File Pengaturan Jalur Utama: `bootstrap/app.php` ---

Di dalam file bawaan Laravel 13 ini, kamu harus memastikan baris `api:` sudah
aktif, dan jalur file tersebut menunjuk langsung ke `routes/api.php`.

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

// Di Laravel 13, pengaturan pusat alamat rute, middleware, dan error disatukan di file ini.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Baris ini otomatis menambahkan awalan "/api" untuk semua alamat di routes/api.php.
        // Jadi alamat "/instansi" di routes/api.php otomatis diakses lewat "/api/instansi".
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // Alamat cek kesehatan server bawaan Laravel 13 (bisa dibuka di http://127.0.0.1:8000/up).
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tempat mendaftarkan penyaring global jika nanti diperlukan.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Tempat mengatur tampilan error global jika nanti diperlukan.
    })->create();
```

--- 8.3 File Daftar Alamat Endpoint: `routes/api.php` ---

Di dalam file ini, kamu harus membuat daftar alamat URL untuk Instansi, Bantuan,
dan Permohonan. Nama pembatas `'throttle:api'` diambil dari
`AppServiceProvider.php`, dan ketiga Controller diambil dari folder
`app/Http/Controllers/`.

```php
<?php

// Panggil ketiga Controller yang kita buat di Langkah 6.
use App\Http\Controllers\BantuanController;
use App\Http\Controllers\InstansiController;
use App\Http\Controllers\PermohonanController;
use Illuminate\Support\Facades\Route;

// Lindungi seluruh endpoint dengan batas 60 permintaan/menit ('api' dari AppServiceProvider.php).
Route::middleware('throttle:api')->group(function () {

    // Route::apiResource() adalah cara ringkas membuat 5 alamat CRUD sekaligus:
    //   GET    /api/instansi            -> InstansiController@index   (Lihat semua)
    //   POST   /api/instansi            -> InstansiController@store   (Tambah baru)
    //   GET    /api/instansi/{instansi} -> InstansiController@show    (Lihat 1 data berdasar id)
    //   PUT    /api/instansi/{instansi} -> InstansiController@update  (Ubah data berdasar id)
    //   DELETE /api/instansi/{instansi} -> InstansiController@destroy (Hapus data berdasar id)
    // Parameter {instansi} ini yang dibaca oleh $this->route('instansi') di UpdateInstansiRequest.php!
    Route::apiResource('instansi', InstansiController::class);

    // Otomatis membuat 5 alamat CRUD untuk /api/bantuan dan /api/bantuan/{bantuan}.
    // Parameter {bantuan} ini yang dibaca oleh $this->route('bantuan') di UpdateBantuanRequest.php!
    Route::apiResource('bantuan', BantuanController::class);

    // Untuk Permohonan kita tulis manual karena memakai aksi khusus persetujuan ("approve").
    Route::get('/permohonan', [PermohonanController::class, 'index']);
    Route::post('/permohonan', [PermohonanController::class, 'store']);

    // PENTING: Nama parameter "{permohonan}" di dalam kurung kurawal HARUS PERSIS SAMA
    // dengan nama variabel "$permohonan" di fungsi approve(Permohonan $permohonan) milik PermohonanController.php!
    Route::patch('/permohonan/{permohonan}/approve', [PermohonanController::class, 'approve']);
});
```

--- 8.4 File Izin Akses Browser: `config/cors.php` ---

Di dalam file ini, kamu harus membuat daftar alamat dan metode yang diizinkan
server, dan jalur `'api/*'` tersebut diambil dari awalan `/api` milik
`bootstrap/app.php`.

```php
<?php

// Tanpa pengaturan CORS, browser (Chrome/Edge) akan memblokir permintaan dari
// tampilan React (port 5173) ke server Laravel (port 8000) karena port-nya berbeda.
return [
    // Berlaku untuk semua alamat yang berawalan "api/".
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    // Tanda '*' artinya izinkan semua metode (GET, POST, PUT, PATCH, DELETE).
    'allowed_methods' => ['*'],

    // Izinkan akses dari alamat frontend lokal (seperti http://localhost:5173) selama tahap belajar.
    // CATATAN: Jika nanti memakai login berbasis Cookie (supports_credentials => true),
    // ganti ['*'] menjadi alamat spesifik, misalnya ['http://localhost:5173'].
    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    // Izinkan semua header kiriman (termasuk Accept: application/json dari Axios).
    'allowed_headers' => ['*'],

    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
```

--- 8.5 Mengecek Daftar Alamat API di Terminal ---

```bash
# Pastikan seluruh alamat /api/instansi, /api/bantuan, dan /api/permohonan sudah terdaftar tanpa error.
docker compose exec app php artisan route:list --path=api
```

===============================================================================
LANGKAH 9: MENGHUBUNGKAN BACKEND KE FRONTEND (REACT.JS + AXIOS)
===============================================================================

Alur Kerja Langkah 9:
Backend Laravel sudah selesai 100% dan berjalan di `http://127.0.0.1:8000`.
Sekarang kita buat aplikasi tampilan React.js di folder terpisah, pasang alat
pengirim permintaan bernama `axios`, lalu buat file jembatan `src/api/axios.js`
agar React bisa menjalankan CRUD dan menampilkan pesan error `422` maupun `409`
dari Laravel dengan jelas.

--- 9.1 Perintah Membuat Proyek React & Pasang Axios ---

```bash
# Jalankan di luar folder proyek Laravel (sejajar dengan folder Laravel).
npm create vite@latest ebansos-frontend -- --template react
cd ebansos-frontend
npm install
npm install axios
# Jalankan tampilan React di browser (biasanya terbuka di http://localhost:5173).
npm run dev
```

--- 9.2 File Jembatan API: `src/api/axios.js` ---

Di dalam file ini, kamu harus membuat objek `api` memakai `axios.create()`, dan
nilai `baseURL` (`http://127.0.0.1:8000/api`) diambil dari port `8000` Nginx di
`docker-compose.yml` ditambah awalan `/api` dari `bootstrap/app.php`.

```javascript
// Impor pustaka axios untuk mengirim permintaan HTTP dari browser ke server Laravel.
import axios from "axios";

// Buat satu kurir tetap bernama "api" agar tidak perlu mengetik alamat server berulang kali.
const api = axios.create({
    // Port 8000 diambil dari docker-compose.yml ("8000:80").
    // Akhiran "/api" diambil dari pengaturan bootstrap/app.php.
    baseURL: "http://127.0.0.1:8000/api",
    headers: {
        // WAJIB ADA: Memberi tahu Laravel bahwa React meminta balasan dalam format JSON.
        // Tanpa baris ini, saat terjadi error validasi 422 Laravel tidak akan mengirim JSON!
        Accept: "application/json",
        "Content-Type": "application/json",
    },
});

// Ekspor kurir "api" agar bisa dipanggil dari file React mana pun (misalnya src/App.jsx).
export default api;
```

--- 9.3 Pola Pemanggilan CRUD & Menangkap Error 422 di React (`src/App.jsx`) ---

Di dalam file React ini, kamu harus membuat fungsi pemanggil untuk membaca,
menambah, mengubah, menghapus, dan menyetujui permohonan. Setiap alamat URL
diambil dari `routes/api.php`, dan struktur data `res.data.data` diambil dari
bungkusan Axios (`.data` pertama) ditambah pembungkus `JsonResource` Laravel
(`.data` kedua).

```javascript
import api from "./api/axios";

// --- CONTOH 1: READ (Ambil Daftar Program Bantuan + Filter Dinas & Pencarian) ---
// Menembak BantuanController@index di routes/api.php.
async function ambilDaftarBantuan(instansiId, search, setBantuans) {
    const res = await api.get("/bantuan", {
        // Nama "instansi_id" dan "search" HARUS SAMA dengan $request->filled(...) di BantuanController.php.
        params: {
            instansi_id: instansiId,
            search: search,
        },
    });

    // Kenapa ".data.data" dua kali?
    // 1. res.data      -> bungkusan isi balasan dari Axios.
    // 2. res.data.data -> bungkusan properti "data" bawaan BantuanResource::collection() Laravel.
    setBantuans(res.data.data);
}

// --- CONTOH 2: CREATE (Tambah Program Bantuan + Tangkap Error Validasi 422) ---
// Menembak BantuanController@store -> diperiksa oleh StoreBantuanRequest.php.
async function simpanBantuanBaru(form, setValidationErrors) {
    try {
        // Variabel "form" berisi: { instansi_id: 1, kode_bantuan: "BAN-003", nama_bantuan: "Bantuan Beras" }.
        // Nilai "instansi_id: 1" diambil dari "id" instansi di dropdown, lalu masuk ke kolom foreignId 'instansi_id'.
        // Nama kuncinya WAJIB SAMA persis dengan rules() di StoreBantuanRequest.php.
        await api.post("/bantuan", form);
        alert("Program bantuan berhasil ditambahkan!");
    } catch (err) {
        // Jika ditolak oleh StoreBantuanRequest.php, Laravel membalas status 422
        // dengan format: { message: "...", errors: { kode_bantuan: ["..."], nama_bantuan: ["..."] } }.
        if (err.response?.status === 422) {
            // Simpan daftar error per kolom agar bisa ditampilkan warna merah di bawah input form.
            setValidationErrors(err.response.data.errors || {});
        }
    }
}

// --- CONTOH 3: UPDATE (Ubah Data Program Bantuan) ---
// Menembak BantuanController@update -> diperiksa oleh UpdateBantuanRequest.php.
async function ubahBantuan(editingId, form) {
    // Angka editingId (nilai dari kolom "id" program bantuan) akan masuk ke parameter {bantuan} di routes/api.php.
    await api.put(`/bantuan/${editingId}`, form);
}

// --- CONTOH 4: DELETE (Hapus Instansi + Tangkap Penolakan 409) ---
// Menembak InstansiController@destroy di routes/api.php.
async function hapusInstansi(instansiId) {
    try {
        await api.delete(`/instansi/${instansiId}`);
        alert("Data instansi berhasil dihapus.");
    } catch (err) {
        // Jika dinas masih punya program bantuan aktif (efek restrictOnDelete pada foreignId 'instansi_id'),
        // InstansiController@destroy membalas 409.
        if (err.response?.status === 409) {
            // Tampilkan pesan ramah yang dikirim dari Laravel (err.response.data.message).
            alert(err.response.data.message);
        }
    }
}

// --- CONTOH 5: APPROVE PERMOHONAN (Transaksi Atomik + Gembok Redis) ---
// Menembak PermohonanController@approve di routes/api.php.
async function setujuiPermohonan(permohonanId) {
    try {
        await api.patch(`/permohonan/${permohonanId}/approve`);
        alert("Permohonan disetujui dan kuota bantuan otomatis berkurang!");
    } catch (err) {
        // Bisa 422 (kuota tidak cukup / sudah pernah disetujui) atau 409 (sedang digembok Redis).
        alert(err.response?.data?.message || "Terjadi kesalahan saat menyetujui permohonan.");
    }
}
```

===============================================================================
LANGKAH 10: KAMUS KODE ANGKA SERVER & RINGKASAN PERINTAH HARIAN
===============================================================================

Saat menguji API di Postman atau browser (tab Network), server selalu membalas
dengan 3 digit angka. Berikut artinya dalam bahasa sehari-hari:

* 200 (OK)
  Berhasil! Muncul saat membaca data, mengubah data, menghapus data, atau approve.

* 201 (Created)
  Data baru berhasil dibuat dan tersimpan ke MySQL (dari fungsi `store()`).

* 403 (Forbidden / Dilarang)
  Kamu lupa mengubah `authorize()` di file Form Request dari `false` ke `true`.

* 404 (Not Found / Tidak Ketemu)
  Salah ketik alamat URL di `routes/api.php`, atau ID yang dicari tidak ada di MySQL.

* 409 (Conflict / Bentrok)
  Instansi ditolak dihapus karena masih punya program bantuan (`InstansiController`),
  ATAU berkas permohonan sedang digembok Redis karena diklik dua petugas secara
  bersamaan (`PermohonanController`).

* 422 (Unprocessable Content / Berkas Ditolak)
  Ada isian form yang melanggar aturan Form Request (kosong / kode kembar /
  foreignId tidak terdaftar), ATAU melanggar aturan dinas (kuota bantuan kurang /
  berkas sudah pernah di-approve).

* 429 (Too Many Requests / Terlalu Cepat)
  Kamu mengirim lebih dari 60 permintaan dalam 1 menit (dibatasi Redis di
  `AppServiceProvider.php`). Tunggu sebentar lalu coba lagi.

* 500 (Internal Server Error / Server Bermasalah)
  Ada salah ketik kode PHP, salah nama tabel di aturan `exists:`/`unique:`,
  atau kotak Docker MySQL/Redis belum menyala. Cek detail error-nya di file
  `storage/logs/laravel.log` atau jalankan `docker compose logs -f app`.

--- RINGKASAN PERINTAH TERMINAL HARIAN ---

```bash
# --- MENGATUR DOCKER ---
docker compose up -d --build        # Bangun & nyalakan semua kotak (app, nginx, mysql, redis)
docker compose ps                   # Cek apakah keempat kotak sudah menyala sehat
docker compose logs -f app          # Intip catatan error Laravel secara langsung
docker compose down                 # Matikan semua kotak (data database tetap aman)

# --- MENGATUR DATABASE & GENERATOR LARAVEL ---
docker compose exec app php artisan migrate:fresh --seed       # Reset database & isi data contoh
docker compose exec app php artisan make:migration nama_file   # Buat denah tabel baru
docker compose exec app php artisan make:model NamaModel       # Buat Model baru (tunggal)
docker compose exec app php artisan make:seeder NamaSeeder     # Buat pengisi data contoh baru
docker compose exec app php artisan make:request NamaRequest   # Buat pemeriksa validasi baru
docker compose exec app php artisan make:resource NamaResource # Buat pembungkus JSON baru
docker compose exec app php artisan make:controller NamaController --api  # Buat Controller API

# --- MENGECEK ROUTE, REDIS & MEMBERSIHKAN CACHE ---
docker compose exec app php artisan route:list --path=api      # Lihat semua alamat API aktif
docker compose exec app php artisan optimize:clear             # Bersihkan seluruh cache Laravel
docker compose exec redis redis-cli ping                       # Cek kesehatan Redis (balas PONG)
docker compose exec redis redis-cli KEYS "*"                   # Lihat semua catatan tersimpan di Redis
```