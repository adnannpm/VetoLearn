# VetoLearn

VetoLearn adalah **Learning Management System (LMS) berbantuan AI** untuk sekolah. Guru menggunakannya untuk mengelola kelas, membagikan materi, membuat kuis atau ujian, mencatat absensi, dan merilis nilai. AI membantu menyiapkan draf dan memberi saran koreksi; keputusan untuk menerbitkan materi, menyimpan soal, dan merilis nilai tetap di tangan guru.

Repositori ini berisi **panel web Guru dan Superadmin** serta **backend API untuk siswa**. Antarmuka siswa tidak termasuk dalam repositori ini dan dapat dikembangkan terpisah menggunakan [kontrak API siswa](docs/student-api.md).

## Siapa yang menggunakan VetoLearn?

| Peran | Akses | Yang dapat dilakukan |
| --- | --- | --- |
| **Superadmin** | `/dashboard/login` | Mengelola akun guru dan siswa, tahun ajaran, semester, jenjang, konfigurasi OpenAI, audit administratif, serta pemantauan dan batas penggunaan API. |
| **Guru** | `/dashboard/login` | Mengelola kelas dan mata pelajaran yang menjadi tanggung jawabnya, mendaftarkan siswa, menerbitkan materi dan asesmen, mencatat absensi, serta mengoreksi dan merilis nilai. |
| **Siswa** | `/api/v1` | Bergabung ke kelas, membaca materi yang tersedia, mengerjakan asesmen, dan melihat nilai yang dirilis, absensi, serta notifikasi miliknya. |

## Contoh alur pembelajaran

1. **Siapkan kelas.** Superadmin membuat akun dan referensi akademik. Guru membuat kelas, mata pelajaran, dan bab/topik. Siswa dapat dimasukkan oleh guru atau bergabung dengan kode kelas.
2. **Bagikan materi.** Guru menulis materi, mengunggah lampiran privat, atau meminta draf AI dari instruksi dan dokumen referensi. Guru meninjau hasil sebelum menerbitkannya atau menjadwalkan waktu terbit.
3. **Adakan asesmen.** Guru mengambil soal dari bank soal, mengatur jadwal dan batas percobaan, lalu menerbitkan tugas, kuis, atau ujian. Siswa mengerjakannya melalui aplikasi yang memakai API.
4. **Koreksi dan rilis hasil.** Server menghitung skor soal objektif. Guru meninjau jawaban dan dapat meminta saran AI untuk esai. Siswa baru melihat hasil setelah guru merilisnya.
5. **Tinjau perkembangan kelas.** Guru melihat kehadiran, tingkat penyelesaian, distribusi nilai, dan hasil per soal, serta dapat mengunduh rekap CSV. AI dapat menyarankan kegiatan remedial dan pengayaan berdasarkan agregat nilai yang sudah dirilis.

## Teknologi

- **Backend:** PHP 8.5 dan Laravel 13.
- **Panel web:** Filament 5 dan Livewire 4.
- **API siswa:** REST `/api/v1` dengan token Laravel Sanctum 4.
- **Pekerjaan latar belakang:** Laravel Queue untuk ekstraksi teks dan pekerjaan AI; Laravel Scheduler untuk sinkronisasi notifikasi dan pemangkasan metrik API.
- **AI:** OpenAI Chat Completions melalui adapter backend. Kunci API disimpan terenkripsi dan dikelola Superadmin.

## Menjalankan perubahan pada instalasi yang sudah ada

1. Gunakan PHP 8.5 dan dependensi dari lockfile. Pastikan web server mengarah ke `public/`, `APP_DEBUG=false` di produksi, dan `APP_KEY` instalasi dipertahankan. Mengganti `APP_KEY` membuat kredensial AI yang sudah terenkripsi tidak dapat dibaca dengan kunci lama yang tidak tersedia.
2. Cadangkan database dan penyimpanan privat; periksa hasil `php artisan migrate:status` dan `php artisan migrate --pretend`. Migration LMS bersifat aditif. Jalankan `php artisan migrate --force` pada lingkungan tujuan setelah pemeriksaan. Jangan menjalankan `migrate:fresh` pada database berisi data.
3. Tetapkan akun aktif tanpa peran yang sudah ada sebagai Superadmin pertama: `php artisan lms:provision-superadmin admin@example.org`. Perintah ini tidak mengganti kata sandi. Akun lama tanpa peran tidak memperoleh akses panel otomatis. Superadmin mengelola akun Guru dan Siswa lewat menu Akun. Sebelum guru membuat kelas, tambahkan atau aktifkan tahun ajaran, semester, dan jenjang pada Pengaturan Akademik. Migration mengimpor pilihan yang sudah digunakan; menonaktifkan pilihan tidak mengubah kelas lama.
4. Gunakan `QUEUE_CONNECTION=database` bila memakai antrean bawaan. Jalankan worker tersupervisi dengan `php artisan queue:work --timeout=80`; pertahankan `DB_QUEUE_RETRY_AFTER` lebih besar dari timeout worker (default 90 detik). Jalankan `php artisan queue:restart` saat merilis perubahan worker. Pantau `php artisan queue:failed`.
5. Jalankan `php artisan schedule:run` setiap menit melalui cron atau supervisor yang sesuai. `lms:sync-notifications` dijadwalkan setiap lima menit; `php artisan schedule:list` menampilkan jadwal. Untuk pengembangan lokal dapat menggunakan `php artisan schedule:work`.
6. Pastikan PHP web dan worker memiliki akses ke `storage/app/private/materials` pada volume privat yang sama. Jangan menautkan direktori privat ke `public/`. Pasang `pdftotext` dari Poppler pada host worker untuk PDF, dan aktifkan ekstensi PHP `zip`, `dom`, serta `mbstring`. PPTX dan DOCX diproses dari teks XML; PPT lama dan PDF pindai tanpa OCR belum didukung.
7. Dari **Pengaturan AI**, isi model OpenAI yang mendukung Chat Completions dengan keluaran JSON, kunci API, timeout, batas token, dan kuota. **Uji koneksi** memanggil OpenAI sungguhan dan dapat berbiaya. Aktifkan layanan untuk guru setelah uji berhasil. Tidak ada kunci AI yang harus dimasukkan ke `.env`.

## Menjalankan secara lokal

Setelah dependensi terpasang, `.env` tersedia, dan migration selesai, jalankan perintah berikut:

```sh
npm run build
php artisan serve
```

Buka `/dashboard/login` pada alamat yang dicetak Artisan. Untuk menguji ekstraksi dokumen, AI, dan notifikasi terjadwal, jalankan `php artisan queue:work --timeout=80` dan `php artisan schedule:work` di terminal terpisah.

Jika belum ada akun untuk Superadmin pertama, buat akun panel secara interaktif lalu tetapkan perannya:

```sh
php artisan make:filament-user --panel=admin
php artisan lms:provision-superadmin admin@example.org
```

Ganti `admin@example.org` dengan email yang dipakai saat membuat akun. Jangan simpan kredensial di README atau commit.

## Perilaku penting

- Pemilik kelas dapat menugaskan satu guru tambahan per mata pelajaran dari panel Mata Pelajaran. Guru tambahan tidak mendapat akses pengaturan atau enrollment kelas, maupun data mata pelajaran lain. Pencabutan penugasan mengakhiri akses tanpa menghapus riwayat.
- Materi dan bank soal dapat ditautkan ke bab atau topik dari mata pelajaran yang sama. Teks topik lama tetap tersimpan.
- Asesmen membekukan soal dan rubrik saat terbit. Siswa hanya dapat mengubah jawaban sebelum deadline. Setelah deadline, submit memfinalisasi jawaban yang sudah tersimpan. Hasil tidak ditampilkan sebelum guru merilisnya.
- Generator materi dapat berjalan dari instruksi saja. Jika menggunakan lampiran, generator memilih potongan dokumen dengan pencocokan kata. Panel Materi menampilkan riwayat draf AI dan hingga 20 versi terbaru setiap materi; versi lama hanya dapat dibaca. Generator soal dapat memakai instruksi saja, atau sebagian teks materi terotorisasi; tidak membaca keseluruhan dokumen panjang. Tidak ada OCR, vector store, atau ekspor PPTX. Konten AI tetap diperiksa guru.
- Asisten esai mengirim soal, rubrik, dan jawaban tanpa profil akun. Jawaban dan dokumen masih bisa berisi data pribadi dalam teks. Hanya kirim data yang diizinkan oleh kebijakan sekolah. Tetapkan kebijakan retensi dan penghapusan untuk dokumen, jawaban, hasil AI, log, cadangan, serta data pada provider sebelum penggunaan produksi; aplikasi belum menerapkan retensi otomatis.
- Notifikasi bersifat dalam aplikasi. Sinkronisasi melihat publikasi dalam tujuh hari terakhir dan tenggat 24 jam ke depan. Nilai menimbulkan notifikasi saat dirilis. Tidak ada push eksternal.
- Panel Audit Administratif mencatat siapa melakukan perubahan dan objek yang terdampak, tanpa menyimpan nilai kredensial, teks jawaban, atau isi konfigurasi AI. Riwayat skor dan absensi disimpan terpisah.
- Monitoring API siswa menghitung respons berdasarkan nama rute dan status HTTP tanpa menyimpan payload atau identitas. Panel menampilkan tujuh hari terakhir; scheduler memangkas agregat di luar 30 hari kalender terakhir.
- Rekomendasi remedial dan pengayaan tersedia dari analisis asesmen setelah nilai minimal lima siswa berbeda dirilis. OpenAI mendapat agregat dan cuplikan teks soal, tanpa jawaban individual. Saran perlu ditinjau guru.
- CSV nilai hanya berisi nilai yang sudah dirilis. Rekap absensi lintas sesi menghitung status per siswa saat ini sejak tanggal enrollment. Sesi tanpa status tidak dihitung sebagai Alfa.

## Verifikasi

```sh
php artisan test --compact
php artisan route:list --path=api/v1 --no-interaction
php artisan schedule:list --no-interaction
```

Tes menggunakan database SQLite in-memory dan respons HTTP palsu untuk OpenAI. Sebelum rilis, jalankan migration serta smoke test alur guru dan siswa pada database staging dan periksa koneksi OpenAI dengan kunci yang sah. Status konfigurasi AI di dashboard bukan hasil uji koneksi. Adapter OpenAI mencoba ulang satu kali untuk HTTP 503 jika batas waktu permintaan masih cukup; retry tetap memakai reservasi kuota yang sama. Timeout jaringan, kredensial ditolak, dan HTTP 429 tidak diulang otomatis.

## Lisensi

VetoLearn dirilis di bawah [Lisensi MIT](LICENSE).
