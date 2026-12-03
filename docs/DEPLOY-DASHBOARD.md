# Replicator Site Monitor (Push)

Dashboard Replicator adalah aplikasi PHP ringan yang **menerima laporan JSON**
dari setiap agent. Agent yang membaca database, menghitung ukuran master/backup,
dan mengirim statusnya; dashboard hanya menyimpan dan menampilkan laporan.
Dashboard **tidak** membuka koneksi MySQL ke site dan **tidak** menyimpan
kredensial database.
Versi yang tercantum sebagai **Dashboard v...** adalah versi UI/API dashboard,
terpisah dari versi agent yang ditampilkan pada setiap site.

## Alur

```text
Master MySQL ──baca──► Agent ──tulis──► Backup MySQL
                         │
                         └──POST JSON (Bearer token)──► dashboard/data/<site>.json
                                                              │
                                                              ▼
                                                        halaman monitor
```

Report berisi:

- status replikasi (`ok`, `partial`, `error`, `pending`, `idle`, …),
- masalah/error terakhir dan pesan siklus,
- ukuran database master dan backup (byte; dashboard menampilkan MB),
- status online master dan backup,
- waktu pemeriksaan, interval, versi agent, dan `schema_version`.

## Jalankan

Persyaratan: PHP 8+. Ekstensi MySQL **tidak diperlukan**.

```sh
php -S 127.0.0.1:8089 -t dashboard
```

Folder `config/` dan `data/` harus dapat ditulis oleh proses PHP:

```sh
chmod 700 data
chmod 600 config/sites.ini
```

Untuk deployment tetap, jalankan PHP di Apache, Nginx/FastCGI, atau IIS dengan
document root `dashboard/`. `data/` sengaja berada di luar document root. Bila
memakai Apache, `.htaccess` proyek sudah meneruskan header `Authorization` ke PHP
dan memblokir akses langsung ke `data/`.

## Docker production di belakang Cloudflare

Origin harus dilayani melalui HTTPS Cloudflare. Gunakan **Cloudflare Tunnel**
atau reverse proxy lokal yang menuju `http://127.0.0.1:8089`; jangan buka port
origin Docker langsung ke internet. Siapkan password admin sebelum menjalankan:

```sh
cp deploy/docker/.env.example deploy/docker/.env
# isi DASHBOARD_ADMIN_PASSWORD dengan password panjang dan acak
docker compose --env-file deploy/docker/.env -f deploy/docker/compose.yaml up -d --build
```

Docker membuat folder `deploy/docker/config` dan `deploy/docker/data` sebagai
volume persisten. Startup container menyesuaikan pemilik folder ke `www-data`
agar tambah/hapus site berfungsi; token dan laporan tidak disimpan dalam image.
Jangan menghapus kedua folder saat upgrade. Dashboard (halaman dan API selain
`ingest`) dilindungi HTTP Basic Auth: username `admin` dan password dari
`DASHBOARD_ADMIN_PASSWORD`. Atur Cloudflare Access untuk operator jika tersedia,
tetapi **jangan** pasang challenge/login Cloudflare pada path
`/api.php?action=ingest`: agent mengirim Bearer token sendiri dan tidak dapat
menjawab challenge. Jangan aktifkan cache Cloudflare untuk halaman atau API.

Pada installer atau `[monitor] url`, gunakan URL publik final
`https://<domain>/api.php?action=ingest`. Untuk jaringan VPN privat, gunakan
URL HTTPS internal yang bisa dijangkau dari site dan sertifikatnya dipercaya
mesin agent. Bind alamat VPN host atau gunakan reverse proxy yang mendengarkan
di alamat VPN; port Docker bawaan hanya tersedia di `127.0.0.1`.
Sertifikat HTTPS harus valid bagi mesin agent. Pastikan `Authorization: Bearer`
diteruskan Cloudflare ke origin; `401` berarti token salah atau header hilang.

Podman (jaringan lokal):

```sh
cd deploy/podman
cp .env.example .env
podman compose up -d --build
```

Compose memasang `deploy/podman/config` dan `deploy/podman/data` sebagai volume
persisten. Saat container dimulai, pemilik folder volume dan `sites.ini`
disesuaikan ke user PHP (`www-data`), sehingga tambah/hapus site dapat menulis
registry tanpa membuka akses token untuk semua user. Buat folder volume sebelum
menjalankan Compose:

```sh
mkdir -p deploy/podman/config deploy/podman/data
```

Jika container gagal memulai karena bind mount sebelumnya dimiliki user lain,
perbaiki sekali dari host dengan
`podman unshare chown -R 33:33 deploy/podman/config deploy/podman/data`.
Jangan mount `sites.ini` read-only atau membuat token world-readable.

## Tambah site dan token

1. Buka dashboard dan klik **Tambah site**.
2. Isi **Nama site** dan nomor site. Nomor berikutnya disarankan otomatis, tetapi
   dapat diubah jika belum dipakai site lain. Site lama tanpa nomor mendapat
   nomor otomatis berdasarkan urutan registry. ID site dibuat otomatis dari
   nama (huruf kecil, angka, `_` atau `-`).
3. Biarkan **Token agent** kosong agar dashboard membuat token acak, atau isi
   token sendiri (8–256 karakter tanpa spasi).
4. Klik **Simpan site**. Token ditampilkan pada banner di atas tabel; salin ke
   installer atau ke `config/agent.ini`.
5. Token bisa dilihat lagi lewat tombol **Token** pada baris site.

Satu token hanya boleh dipakai satu site. Untuk merotasi token, isi token baru
saat mengedit site, lalu perbarui `agent.ini` dan mulai ulang agent.

## Konfigurasi agent

Isi bagian berikut di `config/agent.ini` (atau isi kolom **URL ingest** dan
**Token agent** di installer):

```ini
[monitor]
enabled = "true"
url = "https://monitor.contoh/api.php?action=ingest"
token = "token-dari-halaman-site"
interval_sec = 60
size_refresh_sec = 300
timeout_sec = 5
report_file = "logs/report.json"
```

- `interval_sec`: jeda kirim laporan (default 60 detik).
- `size_refresh_sec`: ukuran database dihitung ulang paling sering setiap 5
  menit. Di antaranya agent hanya mengecek TCP, sehingga query
  `information_schema` tidak dijalankan terus-menerus.
- `timeout_sec`: batas waktu koneksi ke dashboard.
- `report_file`: salinan laporan terakhir untuk diagnosa lokal.

Pada agent Windows, HTTPS menggunakan certificate store Windows (Schannel).
Karena itu sertifikat dashboard harus dipercaya oleh Windows pada komputer site;
sertifikat VPN internal perlu dipasang ke **Trusted Root Certification
Authorities** jika bukan CA publik.

Agent mengirim header `Authorization: Bearer <token>`; token tidak pernah
ditaruh di URL. Agent juga mengirim `X-Replicator-Token` sebagai cadangan
untuk Apache/proxy yang menghapus header `Authorization` sebelum PHP. Bila
dashboard tidak dapat dihubungi, agent mencoba lagi pada interval berikutnya.
Tray menampilkan hasil pengiriman terakhir setelah server mengonfirmasi simpan.
`logs/dashboard-YYYY-MM-DD.log` mencatat setiap hasil dan menyimpan 30 tanggal
terakhir, termasuk hari ini. HTTP `200` tanpa konfirmasi simpan biasanya berasal
dari halaman login/challenge atau URL yang salah. HTTP `3xx` berarti agent perlu
URL akhir yang tidak dialihkan. Pesan HTTP `400` atau `401` dari API ikut dicatat.

## Status di dashboard

| Status | Arti |
|---|---|
| **SEHAT** | Siklus terakhir sukses, kedua database online, tidak ada masalah. |
| **PERINGATAN** | Ada masalah kecil, agent idle/pending, atau selisih ukuran master/backup > 5% dan > 50 MB. |
| **ERROR** | Agent melaporkan error, tabel gagal, atau master/backup offline. |
| **PENDING** | Replikasi balik selesai; menunggu konfirmasi operator (`--resume-forward`). |
| **TIDAK ADA PEMBARUAN** | Laporan terakhir lebih lama dari 3× `interval_sec` (minimal 90 detik); koneksi database saat ini belum terkonfirmasi. |
| **OFFLINE** | Belum ada laporan dari agent. Replikasi yang dijeda dengan heartbeat aktif tampil sebagai peringatan. |

Kolom **SITE / MESIN** menampilkan nama komputer dan heartbeat agent secara
terpisah dari status database. **TANPA SINYAL** berarti laporan terakhir sudah
melewati batas waktu; mesin mati, agent berhenti, dan jalur VPN/API terputus sama-sama bisa
menyebabkan kondisi ini. Umur laporan dihitung dari waktu terima di server.

Dashboard menyimpan riwayat 24 jam di `data/<site>.history.ndjson` (satu snapshot
per 15 menit, maksimal 200 baris) dan menampilkan persentase sehat 24 jam pada
kolom replikasi. File lama dibersihkan otomatis saat laporan baru masuk.

## Endpoint

| Aksi | Metode | Keterangan |
|---|---|---|
| `api.php?action=status` | GET | Status semua site untuk halaman monitor. |
| `api.php?action=ingest` | POST | Menerima laporan agent (Bearer token, maksimal 64 KB). |
| `api.php?action=save` | POST | Tambah/ubah site (nama, nomor site opsional, dan token). |
| `api.php?action=token` | POST | Tampilkan token satu site. |
| `api.php?action=delete` | POST | Hapus site beserta laporan/riwayatnya. |
| `api.php?action=history` | GET | Riwayat 24 jam satu site (`id`). |

Laporan dengan `schema_version` selain `1` ditolak. Field yang tidak dikenal
diabaikan; hanya field yang divalidasi yang disimpan.

## Keamanan

- Docker production mewajibkan password admin pada halaman/API operator;
  endpoint ingest tetap publik untuk agent dan dilindungi token per site.
  Jangan membuka origin Docker ke internet atau mempublikasikan token.
- `config/sites.ini` berisi token agent. Perlakukan seperti kata sandi.
- `data/` berisi laporan dan riwayat. Jangan disajikan langsung oleh web server.
- Gunakan `https://` pada `[monitor] url` bila laporan melewati jaringan publik.
- Endpoint ingest membatasi ukuran payload 64 KB dan menolak laporan yang datang
  kurang dari 1 detik setelah laporan sebelumnya (anti-spam sederhana).

## Troubleshooting

| Gejala | Penyebab | Tindakan |
|---|---|---|
| Site **OFFLINE** | Belum ada report / agent berhenti | Cek `logs/report.json`, `logs/agent.log`, lalu pastikan `[monitor] enabled=true`. |
| Ingest menjawab `401` | Token salah/kosong | Samakan token di `agent.ini` dengan token site (tombol **Token**). |
| Ingest menjawab `401` meski token benar | Header `Authorization` hilang | Rebuild dashboard agar konfigurasi Apache terpasang; agent versi baru juga mengirim `X-Replicator-Token`. |
| Ingest menjawab `422` | `schema_version` tidak didukung | Update agent/dashboard ke versi yang sesuai. |
| Ingest menjawab `429` | Laporan terlalu sering | Naikkan `interval_sec` atau tunggu beberapa detik. |
| Status **TIDAK ADA PEMBARUAN** | Agent mati, jaringan putus, atau PC sleep | Periksa agent dan konektivitas ke dashboard. |
| Ukuran `—` | Database offline atau query ukuran gagal | Cek status online dan `error` pada kolom terkait. |
| Selisih ukuran warning | Data master/backup belum seimbang | Tunggu siklus berikutnya; periksa tabel error di laporan. |

Log agent ada di `logs/agent.log`. Laporan terakhir yang dikirim agent juga
disimpan di `logs/report.json`, sehingga isinya bisa dibandingkan dengan yang
diterima dashboard.
