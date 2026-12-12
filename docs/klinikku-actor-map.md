# Peta aktor Klinikku

Peta ini menjadi acuan untuk desain web staf, aplikasi mobile, halaman publik, dan panel operator platform. Cakupannya adalah alur yang tersedia di repo dan aktor yang diperlukan untuk mengoperasikan produk, termasuk saat alur normal gagal.

**Status** menunjukkan dukungan backend. **Ada** berarti ada role, route, atau mekanisme yang bisa diperiksa di kode. **Sebagian** berarti beberapa tindakan tersedia sementara kebutuhan lain masih terbuka. **Usulan** berarti bagian dari rancangan produk. Halaman awal dan susunan menu di dokumen ini adalah usulan desain.

## Ruang kerja dan batas akses

| Ruang kerja | Pengguna | Batas akses |
| --- | --- | --- |
| Web staf klinik | Staf dan owner klinik | Klinik aktif, izin efektif, objek yang relevan, status kunjungan, serta fitur klinik |
| Mobile pasien | Pasien yang masuk dan, jika kelak didukung, perwakilan sah | Akun dan profil yang berhak diakses, serta cakupan tindakan yang diberikan |
| Mobile staf | Staf yang memakai tugas operasional dari perangkat mobile | Izin klinik yang sama dengan web. Tampilan mobile dapat menawarkan subset pekerjaan |
| Halaman publik | Pemegang tautan antrean, pemegang kode rujukan, layar ruang tunggu | Payload publik yang dibatasi oleh konteks tautan, kode, atau layar |
| Panel platform | Owner aplikasi, operasi, CS, tim teknik, dan audit | Izin platform. Akses terkait klinik atau tiket memiliki cakupan dan jejak tindakan |
| Layanan otomatis | Worker, scheduler, broadcast, dan integrasi | Identitas layanan, tujuan tugas, dan izin minimum yang diperlukan |

## Aktor web staf klinik

### Pembagian pengguna sebelum desain dashboard

| Pengalaman | Pengguna utama | Layar awal atau tugas pertama | Kesiapan desain |
| --- | --- | --- | --- |
| **Web staf klinik** | Resepsionis, perawat, dokter, dokter PJ, apoteker, analis, kasir, admin klinik, owner klinik | Antrean, triase, konsultasi, resep menunggu, order lab, tagihan, pengelolaan staf, atau ringkasan klinik sesuai pekerjaan | Siap untuk desain alur utama. Ketersediaan menu mengikuti izin efektif dan fitur klinik. |
| **Panel platform di web** | Owner aplikasi, admin platform, CS, engineering, onboarding, penagihan SaaS, audit, keamanan | Tiket masuk, status layanan, detail klinik, insiden, dan audit sesuai kewenangan | Siap untuk wireframe diagnostik. Aksi pemulihan, persetujuan, dan akses lintas klinik masih perlu kontrak produk dan API. |
| **Mobile pasien** | Pasien baru dan lama dengan akun. Wali atau perwakilan sah jika kelak didukung | Antrean aktif, login atau klaim akun, consent, dan notifikasi. Booking serta riwayat klinis mandiri mengikuti kesiapan API | Jalur akun, antrean online, dan consent bisa dirancang lebih dahulu. |
| **Mobile staf** | Staf klinik yang bekerja sambil berpindah ruangan | Tampilan daftar kerja dan aksi singkat sesuai peran. Kandidat awal adalah melihat antrean dan mencatat tanda vital untuk perawat | Ruang lingkup lanjutan. Web tetap menjadi ruang utama untuk RME lengkap, penyerahan obat, pembayaran, dan administrasi. |
| **Web publik responsif** | Pasien tamu, pemegang tautan antrean, pendamping, dan petugas penerima rujukan | Langsung ke status antrean atau verifikasi rujukan melalui tautan atau kode | Bisa didesain sebagai halaman tugas tunggal dengan akses terbatas. |
| **Display publik** | Pengunjung ruang tunggu, melalui TV atau tablet klinik | Nomor yang dipanggil dan antrean berikutnya | Bisa didesain sebagai layar tampilan. Operator staf mengelola antrean dari ruang kerja staf. |

Keputusan awalnya adalah **web sebagai ruang utama staf dan mobile sebagai ruang utama pasien**. Rancangan awal Expo masih memungkinkan staf dan pasien memakai satu aplikasi mobile dengan pengalaman berbeda menurut tipe akun. Pembagian ini tidak mengharuskan dua aplikasi mobile terpisah. Pelapor dari klinik memakai pintu masuk bantuan di ruang staf, sedangkan pelapor pasien memakai bantuan dari ruang pasien. Keduanya tidak memerlukan akses ke panel operator.

Untuk tahap web staf, buat satu kerangka navigasi dan delapan titik masuk kerja **Front desk, Triase, Konsultasi, Farmasi, Lab, Kasir, Operasional klinik, dan Pengelolaan staf**. Dokter dan Dokter PJ berbagi Konsultasi. Owner, admin, dan akun multi-role dapat memakai modul yang sama dengan tindakan berbeda. Petugas laporan, privasi, dan staf pengganti dapat memakai modul atau izin yang relevan seiring alurnya tersedia. Mulai dari satu kunjungan sintetis agar informasi dan tindakan pada setiap serah terima dapat dibandingkan.

| Aktor | Halaman awal dan menu | Tindakan, batas, dan serah terima | Status |
| --- | --- | --- | --- |
| **Resepsionis / front desk** | Antrean hari ini, Pasien, Janji temu | Cari atau buat profil pasien, daftar walk-in, panggil atau pindahkan antrean bila berizin, kelola booking, dan serahkan ke triase atau dokter. Penerbitan kode klaim memerlukan konfirmasi identitas staf. | **Sebagian.** Fungsi front desk tersedia melalui preset `perawat`. Preset resepsionis khusus masih usulan. |
| **Perawat / triase** | Antrean triase, Detail kunjungan | Catat tanda vital, baca riwayat sesuai izin, dan serahkan pasien ke dokter. Saat ini preset juga mendukung pendaftaran dan panggil antrean. | **Ada.** Izin input tanda vital dan pendaftaran saat ini sama-sama memakai `queue.register`. |
| **Dokter umum atau spesialis** | Konsultasi hari ini, RME, Resep, Rujukan, Lab | Baca RME yang berhak diakses, buat catatan dan diagnosis, pilih obat, buat resep, order lab atau rujukan, lalu selesaikan konsultasi. Serahkan resep ke apoteker dan order ke analis. | **Ada** sebagai `dokter`. Spesialisasi adalah atribut atau konteks layanan. Route edit RME belum tersedia. |
| **Dokter penanggung jawab** | Konsultasi, Antrean, Laporan harian, Staf | Menjalankan pekerjaan dokter, memindahkan antrean, meninjau laporan, dan melihat daftar staf. | **Ada** sebagai `dokter_pj`. Membaca daftar staf berbeda dari mengelola role. |
| **Apoteker** | Resep menunggu, Stok obat | Buka resep, cek ketersediaan, serahkan obat, dan sesuaikan stok. Penyerahan mengubah status resep dan mencatat mutasi stok untuk kunjungan yang sama. | **Ada.** Pembuatan resep berada pada izin dokter atau peran klinis yang diberi izin. |
| **Analis laboratorium** | Order lab aktif dan selesai | Lihat permintaan pemeriksaan dan simpan hasil. Dokter membuat order dan membaca hasil sesuai izin. | **Ada** sebagai `analis` jika fitur lab aktif. |
| **Kasir** | Tagihan menunggu, Riwayat pembayaran, Kwitansi | Tinjau invoice, catat pembayaran, dan buka kwitansi. Jika kunjungan tamu belum terhubung ke profil pasien, billing menolak dengan `PATIENT_REQUIRED`. | **Ada.** Preset memiliki akses tagihan dan baca antrean. |
| **Admin klinik** | Ringkasan klinik, Laporan harian, Staf, Peran dan izin, Pengaturan | Baca daftar staf dan role serta ubah profil staf, profil klinik, dan daftar ruang sesuai izin. Aksi membuat staf, mengelola definisi role, dan menugaskan role juga memerlukan owner klinik di route saat ini. | **Ada** sesuai izin efektif akun. |
| **Owner klinik** | Ringkasan klinik, Laporan, Staf, Role dan izin | Kelola keanggotaan dan izin satu klinik, pantau operasional, dan gunakan modul yang diberikan ke akunnya. Seorang owner yang juga dokter bisa memegang kedua role. | **Ada.** `owner` adalah kewenangan tingkat klinik. |
| **Petugas laporan atau keuangan klinik** | Rekap harian, Riwayat pembayaran, Laporan BPJS | Periksa dan ekspor laporan sesuai akses. Penyusunan laporan dan pemrosesan pembayaran adalah kewenangan berbeda. | **Sebagian.** Endpoint laporan ada. Preset khusus belum ada, dan BPJS bergantung pada fitur klinik. |
| **Petugas rekam medis atau privasi klinik** | Permintaan data, koreksi identitas, riwayat consent | Mencocokkan profil, menangani permintaan salinan atau koreksi, dan meneruskan perubahan klinis kepada pihak yang berwenang. | **Usulan.** Consent pasien ada. Antrean permintaan, koreksi, dan audit terkait masih perlu kontrak. |
| **Staf sementara atau pengganti shift** | Ruang kerja sesuai tugas yang didelegasikan | Bekerja dalam periode dan klinik yang ditetapkan. Berakhirnya penugasan menghapus akses sementara dan tetap menyimpan jejak tindakan. | **Usulan** untuk masa berlaku otomatis. Role kustom dan override individu sudah ada, tetapi tidak membentuk alur akses sementara. |

Untuk praktik mandiri, satu staf dapat merangkap owner, dokter, atau pekerjaan front desk. Klinik yang lebih besar bisa membagi pekerjaan yang sama ke orang berbeda. Desain menggunakan satu kerangka web dengan beberapa halaman awal berdasarkan pekerjaan.

## Pasien, perwakilan, dan akses publik

| Aktor atau keadaan | Titik masuk dan tindakan | Batas dan status |
| --- | --- | --- |
| **Pengunjung yang belum punya profil** | Datang ke klinik atau mulai registrasi akun. Staf dapat membuat kunjungan tamu. | **Ada.** Kunjungan tamu dapat dilacak dengan token. Tagihan memerlukan profil pasien yang terhubung. |
| **Pasien lama tanpa akun** | Staf menemukan profil dan memverifikasi identitas. Pasien menukar kode klaim menjadi akun. | **Ada.** Kode berlaku 15 menit, sekali pakai, dan disimpan sebagai hash. NIK saja tidak memberi akses ke profil lama. |
| **Pasien dengan akun** | Login, ambil antrean online pada klinik yang mendukung, dan kelola consent. Google dapat ditautkan melalui akun pasien. | **Sebagian.** API akun, antrean online, dan consent tersedia. Booking mandiri, riwayat klinis mandiri, dan pemulihan kredensial pasien masih perlu alur terpisah. |
| **Pasien lintas klinik** | Menentukan apakah klinik lain boleh membaca RME miliknya. | **Ada melalui consent.** Consent diberikan atau dicabut per klinik tujuan. Hak membaca tidak otomatis memberi izin menulis atau menautkan ulang akun. |
| **Pasien anak atau yang diwakili** | Menerima pelayanan, sementara tindakan digital dilakukan oleh perwakilan yang sah jika kelak didukung. | **Usulan** untuk akses delegasi. Profil pasien dan identitas pihak yang bertindak harus dicatat terpisah. |
| **Wali atau perwakilan sah** | Bertindak dalam ruang lingkup yang diverifikasi, misalnya mengelola kunjungan pasien yang diwakili. | **Usulan.** Perlu verifikasi hubungan, batas tindakan, tanggal berakhir atau pencabutan, dan catatan siapa yang sebenarnya bertindak. |
| **Pendamping atau keluarga** | Membantu melihat giliran melalui tautan yang dibagikan pasien. | **Ada sebagai pemegang tautan publik.** Tautan hanya memberikan informasi antrean terkait. |
| **Pemegang tautan antrean** | Buka halaman pelacakan dan lihat posisi atau status kunjungan terkait. | **Ada.** Tampilan perlu menangani token salah, antrean ditutup, dan perubahan giliran. |
| **Penonton ruang tunggu** | Melihat nomor yang dipanggil dan urutan berikutnya. | **Ada lewat display publik.** Cukup nomor antrean dan konteks layanan. |
| **Layar TV atau tablet display** | Mengambil status display secara publik untuk klinik dan dokter yang dikonfigurasi. | **Ada sebagai klien publik.** Pemulihan sambungan dan tampilan saat data tidak segar perlu desain khusus. |
| **Petugas fasilitas penerima rujukan** | Verifikasi kode dan status rujukan. | **Sebagian.** Verifikasi publik tersedia. Akun fasilitas penerima, konfirmasi penerimaan, dan pertukaran dokumen klinis terpisah masih usulan. |
| **Pengunjung tanpa token** | Membuka URL yang salah atau mengakses halaman tanpa kode. | **Keadaan publik.** Tampilkan penjelasan singkat dan cara kembali ke klinik. Jangan mencoba menebak profil pasien. |

## Aktor platform dan support

Semua role platform di bawah adalah **usulan**. Role klinik dalam Laravel berlaku pada konteks klinik. Panel platform membutuhkan autentikasi, izin, endpoint, dan audit tersendiri.

| Aktor | Ruang kerja dan pekerjaan | Kewenangan dan serah terima |
| --- | --- | --- |
| **Owner aplikasi** | Ringkasan platform, operator, konfigurasi, audit | Menetapkan kewenangan platform, mengelola operator, dan menyetujui perubahan sensitif. Mengakses indikator layanan dan audit, tanpa akses klinis default. |
| **Admin platform / operasi** | Klinik, insiden, integrasi, job gagal | Melihat diagnostik lintas klinik, menjalankan pemulihan yang diizinkan, dan mencatat alasan serta hasil. Menerima eskalasi dari CS. |
| **CS lini pertama** | Tiket masuk, pencarian klinik, status layanan | Cocokkan pelapor dengan klinik, lihat metadata minimum, kirim panduan, lalu eskalasi. Akses teknis dan pasien dibatasi pada kebutuhan tiket. |
| **Support teknis / engineering on-call** | Insiden, log tersaring, deployment, API, Reverb dan worker | Menelusuri ID korelasi, mereproduksi dengan data uji, memperbaiki layanan, dan mengembalikan status ke operasi atau CS. |
| **Petugas onboarding klinik** | Pendaftaran tenant, undangan owner pertama, checklist aktivasi | Menyiapkan klinik dan konfigurasi awal. Penetapan atau perubahan owner harus punya dasar verifikasi dan jejak persetujuan. |
| **Petugas langganan SaaS** | Paket, tagihan platform, status pembayaran | Mengelola hubungan komersial antara Klinikku dan klinik. Tagihan konsultasi pasien berada di ruang kasir klinik. |
| **Auditor atau petugas privasi platform** | Audit akses, insiden privasi, permintaan data | Lihat laporan aktivitas, tujuan akses, pihak yang menyetujui, dan ekspor audit sesuai kewenangan. Perubahan data dilakukan oleh aktor yang berhak. |
| **Pelapor dari klinik** | Membuat tiket dan menanggapi klarifikasi | Owner, admin, atau staf yang terkait dengan masalah. Melihat status dan hasil untuk tiket kliniknya. |
| **Pelapor pasien** | Menanyakan akses akun, antrean, atau rujukan | Melihat status tiket miliknya. Verifikasi identitas diperlukan untuk perubahan yang memengaruhi akun. |
| **Petugas keamanan / respons insiden** | Insiden keamanan, investigasi, penahanan akses | Menangani akun atau kredensial yang dicurigai, berkoordinasi dengan operasi dan privasi, serta mencatat siapa yang melakukan pemulihan. |

**Pemohon, penyetuju, dan pelaksana akses support adalah fungsi dalam satu alur persetujuan.** Contohnya, CS meminta akses, pihak yang berwenang menyetujui, dan operator yang ditunjuk menjalankan tindakan. Simpan klinik, tiket, tujuan, cakupan, masa berlaku, identitas pelaku, dan hasil. Jika akses sementara berakhir, panel harus jelas menunjukkan bahwa operator perlu meminta izin baru. Desain awal cukup memberi akses diagnostik tanpa impersonasi pasien atau staf.

## Sistem dan organisasi eksternal

| Aktor | Pertukaran dengan Klinikku | Status |
| --- | --- | --- |
| **Google Identity** | Memverifikasi identitas Google. Backend mengikat subject terverifikasi pada akun pasien yang ditautkan secara eksplisit. | **Ada.** Smoke test live memakai OAuth client staging masih terbuka. |
| **Fonnte / WhatsApp** | Menerima tujuan dan pesan yang diperlukan untuk notifikasi. Worker mencatat status dan percobaan. Pasien menerima pesan di WhatsApp. | **Ada.** CI memakai penyedia lokal. |
| **Scheduler Laravel** | Menyapu notifikasi tertunda yang layak dipulihkan. | **Ada.** |
| **Worker Laravel dan antrean Redis** | Menangani pengiriman, pengingat, retry, dan hasil eksekusi. | **Ada**, diuji di CI menggunakan worker Redis. |
| **Laravel Reverb** | Menyampaikan event antrean dan farmasi kepada klien yang berlangganan. | **Sebagian.** Event dan channel ada. Verifikasi staging masih terbuka. |
| **Gemini** | Menghasilkan draf pengingat dan ringkasan dari input operasional yang dibatasi. | **Ada.** RME berbasis riwayat pasien tidak dikirim sebagai input prefill. |
| **Monitor kesehatan** | Membaca kesiapan API dan dependensi melalui health check. | **Sebagian.** Endpoint sudah tersedia, monitor eksternal tergantung deployment. |
| **BPJS** | Menerima laporan sesuai proses klinik mitra dan menjadi konteks beberapa rujukan atau metode bayar. | **Sebagian.** Laporan tersedia melalui API Klinikku. Penyerahan otomatis dan klaim terintegrasi belum tersedia. |
| **Fasilitas kesehatan penerima** | Memeriksa status rujukan dan, apabila dikembangkan, mengambil alih tindak lanjut. | **Sebagian.** Verifikasi kode tersedia. |
| **Bank atau penyedia pembayaran** | Menangani transfer atau kartu di luar aplikasi. Kasir memilih metode dan mencatat pembayaran. | **Sebagian.** Pencatatan tersedia. Gateway, webhook, dan rekonsiliasi masih usulan. |
| **Mitra penunjang eksternal** | Menerima order lab atau resep ketika pekerjaan diserahkan ke organisasi lain. | **Usulan.** Analis dan apoteker yang ada saat ini bekerja dalam konteks klinik. |
| **Regulator atau pihak pemeriksa eksternal** | Meminta bukti atau laporan melalui proses resmi lembaga dan klinik. | **Usulan** untuk akses digital langsung. Ekspor laporan tidak memberi akun operator kepada pihak eksternal. |

MySQL, file storage, dan layanan hosting adalah dependensi. Panel support menerjemahkan gangguan dependensi menjadi informasi operasional seperti waktu kejadian, cakupan dampak, dan status pemulihan.

## Keadaan yang perlu dirancang tanpa menambah role

- **Staf baru, aktif, dinonaktifkan, dan pindah penugasan.** Tampilkan akses yang efektif, klinik yang benar, serta cara kembali atau minta akses jika akun tidak lagi berhak.
- **Satu orang dengan banyak role.** Gabungkan modul yang diizinkan. Akses individu yang dicabut tetap berlaku sesuai aturan backend. Pergantian fokus kerja dapat mengubah halaman awal tanpa mengganti identitas pengguna.
- **Pasien tamu, punya profil, punya akun, tertaut Google, atau diwakili.** Tampilkan tindakan berdasarkan kepemilikan profil, akun, dan token mana yang valid.
- **Klinik onboarding, aktif, atau ditangguhkan.** Buat keadaan UI untuk aktivasi dan eskalasi. Aturan penghentian akses dan langganan masih usulan.
- **Kunjungan menunggu, dipanggil, sedang dilayani, selesai, atau dilewati.** Tombol harus sesuai transisi yang benar-benar tersedia. Panggil ulang dari mockup awal belum tersedia lewat route panggil saat ini.
- **Akses support diminta, disetujui, aktif, kedaluwarsa, atau dicabut.** Tampilkan siapa yang berwenang melanjutkan, cakupan klinik, dan batas waktu.
- **Data kosong, gagal dimuat, atau sudah berubah.** Setiap ruang kerja perlu keadaan awal kosong, kegagalan yang bisa dicoba ulang, konflik perubahan, dan status izin ditolak.

## Alur untuk memeriksa kelengkapan layar

1. **Walk-in biasa.** Front desk menemukan pasien → perawat mencatat triase → dokter membuat RME dan resep → apoteker menyerahkan obat → kasir mencatat pembayaran dan membuka kwitansi. Pasien melihat giliran melalui tautan atau layar TV.
2. **Cabang layanan.** Dokter mengirim order ke analis atau membuat rujukan. Analis mengembalikan hasil, atau fasilitas penerima memverifikasi kode. Pasien menerima pemberitahuan apabila integrasi aktif.
3. **Akun pasien lama.** Staf memverifikasi identitas → menerbitkan klaim → pasien menukar kode → pasien mengelola consent. Desain perlu menangani kode kedaluwarsa, percobaan ulang, dan akun yang sudah terhubung.
4. **Perubahan akses staf.** Owner membuat atau menonaktifkan akun staf dan mengubah role. UI membaca ulang izin efektif sebelum menampilkan tindakan sensitif.
5. **Gangguan WhatsApp.** Klinik membuka tiket → CS melihat metadata → operasi mencoba ulang jika berwenang → worker mencatat hasil → CS memperbarui tiket. Engineering menangani kegagalan yang berulang.
6. **Permintaan privasi.** Pasien menyampaikan permintaan → petugas klinik memverifikasi identitas → pihak berwenang meninjau cakupan → auditor memeriksa jejak tindakan. Alur ini masih usulan.

## Keputusan sebelum membuat navigasi

1. Definisikan front desk dan triase sebagai dua pekerjaan yang bisa dipegang orang yang sama. Gunakan izin efektif untuk setiap menu dan aksi. Pemisahan penuh memerlukan izin backend khusus untuk triase, pendaftaran, dan penerbitan klaim.
2. Selaraskan `/auth/me` dengan middleware. Respons saat ini mengambil permission dari Spatie, sementara server menerapkan kepemilikan role dan override eksplisit. Sidebar dan tombol membutuhkan sumber izin yang sama dengan API.
3. Tampilkan modul Janji temu, Lab, walk-in, dan BPJS sesuai fitur klinik. Kewenangan aksi juga tetap mengikuti role, konteks objek, dan status proses.
4. Buat layar awal berbeda untuk **Front desk, Triase, Konsultasi, Farmasi, Lab, Kasir, Operasional klinik**, dan **Pengelolaan staf**. Dokter dan Dokter PJ bisa berbagi layar Konsultasi. Owner dan admin bisa berbagi komponen pengelolaan dengan aksi berbeda.
5. Pertahankan detail klinis di ruang klinik. Panel platform menampilkan konteks tiket, kesehatan layanan, dan metadata untuk troubleshooting. Dokumentasikan audit untuk tindakan yang dapat mengubah akses atau data.

## Acuan repo

- [PRD](prd/klinikku-prd-v1.0.docx) dan [ADR teknis](tdd/klinikku-step9-tdd.docx)
- [Preset role dan izin](../apps/api/database/seeders/PermissionSeeder.php) dan [contoh staf demo](../apps/api/database/seeders/UserSeeder.php)
- [Route API](../apps/api/routes/api.php), [middleware izin staf](../apps/api/app/Http/Middleware/RequireStaffPermission.php), [izin efektif](../apps/api/app/Services/PermissionService.php), dan [respons autentikasi staf](../apps/api/app/Http/Controllers/Api/V1/AuthController.php)
- [Channel broadcast](../apps/api/routes/channels.php), [scheduler](../apps/api/routes/console.php), [catatan keputusan backend](backend-hardening.md), dan [panduan staging](backend-staging.md)
