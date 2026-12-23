# Kontrak API siswa v1

Prefix: `/api/v1`. Kirim `Accept: application/json`; untuk body JSON kirim `Content-Type: application/json`. Semua endpoint selain login memerlukan `Authorization: Bearer <token>` dari login siswa aktif. Token berlaku 30 hari dan terikat pada akun; logout hanya mencabut token saat ini. Jangan menyimpan token dalam URL atau log klien.

## Endpoint

| Metode | Path relatif | Permintaan dan respons |
|---|---|---|
| POST | `/auth/login` | `{email, password, device_name}` → `200 {token, token_type, expires_at}` |
| POST | `/auth/logout` | Tanpa body → `204` |
| GET | `/me` | `200 data` berisi `id`, `name`, `email` |
| GET | `/classes` | `200` halaman kelas aktif yang diikuti |
| POST | `/classes/join` | `{code}`; tepat 12 karakter ASCII alfanumerik. `201 data` untuk enrollment baru; `200 data` jika sudah terdaftar |
| GET | `/classes/{learningClass}/subjects` | `200` halaman mata pelajaran, termasuk deskripsi dan tujuan pembelajaran |
| GET | `/classes/{learningClass}/materials` | `200` halaman metadata materi yang telah tersedia; tanpa `body` |
| GET | `/materials/{material}` | `200 data` metadata, `body` HTML tersanitasi, `source_url`, dan `has_attachment` |
| GET | `/materials/{material}/download` | `200` unduhan privat dengan `Content-Disposition: attachment`; token tetap diperlukan |
| GET | `/classes/{learningClass}/assessments` | `200` halaman asesmen yang sedang dibuka |
| GET | `/assessments/{assessment}` | `200 data` judul, instruksi, jenis, waktu buka/tutup, durasi, dan batas percobaan; tidak ada soal atau kunci |
| POST | `/assessments/{assessment}/attempts` | Tanpa body. `201 data` untuk percobaan baru; `200 data` untuk percobaan aktif yang dilanjutkan |
| GET | `/attempts/{attempt}` | `200 data` deadline, status, soal, opsi, dan jawaban tersimpan milik siswa |
| PUT | `/attempts/{attempt}/answers` | `{answers: [{question_id, answer}]}` mengganti seluruh set jawaban yang tersimpan; `200 data` |
| POST | `/attempts/{attempt}/submit` | Tanpa body. Memfinalisasi jawaban tersimpan; `200 data`, tanpa skor. Ulangi dengan ID yang sama untuk mendapatkan status yang sama |
| GET | `/attempts/{attempt}/result` | `200 data` hanya setelah rilis; `attempt_id`, `assessment_id`, `number`, `score`, `max_score`, `feedback`, `released_at` |
| GET | `/grades` | `200` halaman hasil yang sudah dirilis, terbaru dahulu |
| GET | `/attendance` | `200` halaman riwayat sendiri: `id`, `subject_id`, `title`, `date`, `meeting_number`, `status` |
| GET | `/notifications` | `200` halaman notifikasi sendiri: `id`, `kind`, `target_id`, `title`, `event_at`, `is_read`, `read_at` |
| PATCH | `/notifications/{notification}/read` | Tanpa body. `200 data` dengan `is_read: true`; pengulangan mempertahankan waktu baca pertama |

ID pada path adalah bilangan bulat. Timestamp API yang disajikan sebagai waktu menggunakan ISO 8601; tanggal absensi menggunakan `YYYY-MM-DD`. `page` mulai dari 1; endpoint daftar umumnya memakai `data`, `links`, dan `meta`. Absensi menggunakan paginator langsung: `data`, `current_page`, `last_page`, `per_page`, dan tautan navigasi di level teratas. Status absensi: `present`, `late`, `excused`, `sick`, `absent`, `unrecorded`.

## Jawaban dan tenggat

Kirim isi opsi persis untuk pilihan ganda, string `true` atau `false` untuk benar/salah, dan teks untuk jawaban singkat atau esai. Gunakan `null` atau hilangkan entri untuk jawaban kosong; `answers: []` mengosongkan jawaban sebelum deadline. Klien harus menyimpan seluruh set jawaban ketika melakukan `PUT`. Waktu, bobot, skor, dan status ditentukan server. Setelah deadline, `PUT` ditolak; submit tetap bisa memfinalisasi jawaban yang sudah tersimpan. Kunci, rubrik internal, dan saran AI tidak dikirim ke siswa.

`kind` notifikasi: `material_published` menunjuk ID materi, `assessment_opened` dan `assessment_deadline` menunjuk ID asesmen, dan `grade_released` menunjuk ID percobaan. Notifikasi lama tidak menjamin target masih dapat diakses.

## Status kesalahan

- `401`: kredensial login tidak valid atau token hilang/tidak valid.
- `403`: akun atau hak token tidak memenuhi syarat akses siswa.
- `404`: objek tidak ada, tak dapat diakses, belum dirilis, atau asesmen di luar jendela akses.
- `409`: percobaan habis atau jawaban tidak lagi dapat diubah.
- `422`: validasi gagal; respons `message` dan `errors` per field. Termasuk kode bergabung tidak tersedia.
- `429`: batas permintaan tercapai. Periksa `Retry-After`. Batas bawaan: login 5 per menit per IP, rute siswa 60 per menit per akun, dan join memiliki limiter tambahan 10 per menit per akun. Superadmin dapat mengubah batas dari panel Monitoring API siswa.

## Contoh

`BASE_URL` adalah URL instalasi; `TOKEN` adalah nilai token dari respons login. Gunakan kredensial akun uji untuk contoh login.

```sh
curl -fsS "$BASE_URL/api/v1/auth/login" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  --data '{"email":"siswa@example.org","password":"kata-sandi-akun-uji","device_name":"Ponsel uji"}'

curl -fsS "$BASE_URL/api/v1/classes?page=1" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```

Contoh simpan jawaban untuk percobaan `21`:

```sh
curl -fsS -X PUT "$BASE_URL/api/v1/attempts/21/answers" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $TOKEN" \
  --data '{"answers":[{"question_id":7,"answer":"true"}]}'
```
