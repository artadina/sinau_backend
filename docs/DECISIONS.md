# Keputusan Data dan Kesesuaian ERD

Dokumen ini mencatat keputusan final untuk [PRD](./PRD.md) bagian 7.4, [ERD](./ERD.md), dan constraint NFR-08, serta membedakan keputusan produk dari implementasi. Migration additive tercatat pada repository dan telah dijalankan pada database development ketika diminta; status migration pada environment lain tidak diasumsikan dan perlu diperiksa di environment tersebut. Tidak ada migration yang dijalankan dalam audit dokumentasi ini.

## 1. Audit Catatan PRD 7.4

| No. | Temuan | Kondisi pada skema dan kode saat ini | Keputusan dan tindak lanjut |
|---:|---|---|---|
| 1 | Jenis soal pre/post tidak tersedia pada `test_questions` (FR-A05). | Sudah tercakup: migration menambahkan `type` enum wajib `pre` atau `post`. | Keputusan selesai. Semua soal harus memiliki jenis; alur Admin menyimpan jenis sesuai tab Pre/Post yang aktif. |
| 2 | Jawaban per soal tidak tersimpan (FR-L21, FR-L22). | Sudah tercakup oleh tabel `test_attempt_answers`. | Tabel menyimpan `attempt_id`, `question_id`, `selected_key`, dan `is_correct`; pasangan attempt/soal unik. `test_attempts.completed_at = NULL` menandakan pengerjaan belum selesai. |
| 3 | Nama usaha tidak tersedia pada `users` (FR-L01, FR-L05). | Sudah tercakup: `business_name` nullable. | Kolom tersedia; pendaftaran dan pengelolaan profil Learner belum menjadi fitur aplikasi saat ini. |
| 4 | Metadata sampul/tujuan/jumlah soal/acak pada modul serta tujuan unit tidak tersedia (FR-A02, FR-A03, FR-A05). | Sudah tercakup oleh kolom nullable di `modules` dan `units`. | `cover_image`, `learning_objectives`, `pre_question_count`, `post_question_count`, `shuffle_questions`, dan `learning_objective` tersedia. Validasi publikasi memeriksa konfigurasi dan ketersediaan bank soal. |
| 5 | Hasil kuis unit tidak tersimpan (FR-L30). | Sudah tercakup oleh `unit_quiz_attempts`. | Dipilih opsi **(b)**: satu catatan per pengerjaan Learner/unit dengan skor dan waktu penyelesaian. Kuis unit tetap tidak menambah skor pre/post. Fitur pengerjaan kuis Learner belum tersedia. |
| 6 | Soft delete akun tidak menghapus data pribadi dan konten forum (FR-L06, NFR-06). | `users` memiliki `deleted_at`; anonimisasi belum diimplementasikan. | Keputusan: saat Learner menghapus akun, anonimisasi identitas Learner dan konten forumnya; pertahankan catatan belajar yang diperlukan tanpa identitas personal. Implementasi membutuhkan alur penghapusan akun yang atomik; fitur tersebut belum tersedia. |
| 7 | Persetujuan hanya berupa `consent_given`, tanpa waktu persetujuan. | Sudah tercakup: `consent_at` nullable ditambahkan. | Isi waktu saat persetujuan diberikan; `consent_given` tetap dipertahankan. Kolom tersedia, tetapi alur persetujuan Learner belum diimplementasikan. |
| 8 | Laporan tidak mencatat penangan, dan perilaku penghapusan topik tidak lengkap. | Sudah tercakup pada skema dan alur moderasi Admin. | `handled_by`, `handled_at`, `post_id` nullable, dan cascade balasan tersedia. Penghapusan topik menutup laporan terkait dan menghapus turunannya secara transaksional. |
| 9 | Pemicu forum tidak konsisten antar dokumen. | Keputusan produk: forum dibuka setelah pre-test modul selesai (`completed_at` terisi). | Memulai tes saja tidak cukup. Middleware API menegakkan syarat tersebut; modul archived hanya-baca dan menolak pembuatan topik, balasan, serta laporan. |
| 10 | Daftar role pada deskripsi ERD terpotong. | Sudah tercakup: enum `learner`, `admin`, `superadmin`. | Nilai role dinormalisasi oleh migration. Role tetap ditetapkan backend; operasi ubah role khusus Superadmin diizinkan oleh keputusan produk, tetapi UI dan endpoint-nya belum tersedia. |
| 11 | Batas 3–5 kuis per unit tidak dijamin oleh basis data; unit juga perlu status aktif/nonaktif. | Validasi 3–5 berjalan pada server saat modul diterbitkan; `units.is_active` tersedia dengan default `true`. | Validasi lintas-baris tetap di server. Status aktif belum dapat diubah dari UI/route Admin; sampai diimplementasikan, jangan menganggap penonaktifan unit tersedia. |
| 12 | Materi unit hanya berupa teks biasa dan belum mendukung penyusunan visual atau impor dokumen (FR-A16). | `units.reading_content` bertipe `TEXT`; tidak ada metadata gambar atau dokumen impor. | Ganti label menjadi **Materi singkat** dan simpan konten sebagai HTML terbatas yang disanitasi pada `units.reading_content` (tanpa perubahan skema). Editor mendukung paragraf, judul, bold, miring, daftar, serta maksimal 10 gambar JPG/JPEG/PNG masing-masing maksimal 5 MB. Simpan gambar privat dengan nama acak dan sajikan melalui endpoint terkontrol; hanya Admin pemilik modul yang dapat mengakses gambar melalui panel, sedangkan Learner hanya dapat mengambil gambar dari modul published dalam periode aktif; hapus aset unit yang tidak lagi dipakai setelah perubahan konten berhasil atau unit dihapus. Impor DOCX dan PDF maksimal 10 MB; PDF maksimal 50 halaman. Pertahankan format dasar dan ekstrak gambar JPG/JPEG/PNG pada DOCX, dengan batas gambar yang sama. Ekstrak teks PDF digital di browser. DOC lama dan PDF scan/tanpa teks belum didukung; tidak ada OCR. Berkas sumber diproses di browser dan tidak disimpan. Bila format tidak didukung atau ekstraksi gagal, berikan pesan Indonesia dan biarkan editor manual terbuka tanpa mengganti materi yang sudah ada. Gunakan komponen/pustaka tanpa biaya lisensi sesuai NFR-17. |

## 2. Pemeriksaan Constraint NFR-08

| Constraint | Hasil pemeriksaan | Tindak lanjut |
|---|---|---|
| Unik `users.email` | Sudah tercakup oleh `unique()` pada migration users. | Tidak diubah. |
| Unik `(module_id, sequence_order)` pada `units` | Sudah tercakup oleh unique composite index. | Tidak diubah. |
| Unik `(user_id, unit_id)` pada `learner_unit_progress` | Sudah tercakup. | Tidak diubah. |
| Unik `(user_id, module_id)` pada `user_badges` | Sudah tercakup. | Tidak diubah. |
| Unik `(post_id, reported_by)` pada `forum_reports` (EC-11) | Sudah tercakup oleh unique composite index. | Tidak diubah; satu Learner hanya dapat melaporkan posting yang sama sekali. Setelah posting dihapus, `post_id` menjadi `NULL` sehingga laporan historis tetap tersimpan. |

Constraint tercantum pada migration repository. Sebelum menjalankan migration pada environment baru/berbeda, periksa status dan data environment tersebut; jangan mengasumsikan isinya kosong atau status migration-nya sama dengan database development.

## 3. Kesesuaian ERD dan Model yang Sudah Ada

- Tabel domain pada skema meliputi `users`, `modules`, `units`, `unit_quizzes`, `test_questions`, `test_attempts`, `test_attempt_answers`, `unit_quiz_attempts`, `learner_unit_progress`, `user_badges`, `forum_posts`, dan `forum_reports`.
- `question_format` membedakan `multiple_choice`, `checkbox`, dan `true_false`; `correct_keys` dan `selected_keys` menyimpan satu atau lebih kunci dalam JSON. Kolom karakter `correct_key` dan `selected_key` dipertahankan sebagai kunci pertama untuk kompatibilitas. Soal benar/salah memakai opsi baku `Benar` dan `Salah`.
- Penilaian checkbox mengikuti AB-17: jumlah kunci benar yang dipilih dibagi jumlah seluruh kunci benar; pilihan salah tidak menambah nilai.
- Kolom string `users.name` memakai panjang default Laravel (255); ERD menggunakan notasi `VARCHAR` tanpa mengulang panjang default tersebut.
- Migration users memuat soft delete, `is_temp_password`, `consent_given`, `business_name`, dan `consent_at`. Password di-hash oleh model `User`. Kolom data tambahan sudah ada pada skema, tetapi pendaftaran/profil Learner dan alur persetujuan belum menjadi fitur saat ini.
- Migration mengatur cascade untuk balasan forum dan `SET NULL` untuk `forum_reports.post_id`; laporan tetap tersimpan ketika posting dihapus. Fitur moderasi Admin menutup laporan terkait sebelum penghapusan.
- Kolom `units.is_active` ditambahkan dan dipakai oleh rekap untuk menghitung unit aktif. Belum ada route/UI untuk mengubah status unit atau alur Learner yang menyembunyikan unit nonaktif. Unit dengan riwayat kuis tidak dapat dihapus; modul dengan riwayat tes atau kuis juga ditolak dari penghapusan dan disarankan kembali ke draft.
- Perubahan role melalui halaman khusus Superadmin diperbolehkan. Frontend dapat mengirim role tujuan pada operasi itu; backend wajib mengautentikasi dan mengotorisasi Superadmin serta memvalidasi role yang diizinkan. Larangan role dari klien tetap berlaku untuk registrasi dan perubahan profil mandiri.

## 4. Keputusan Edge Case

### EC-12 — Hapus topik dengan balasan dan laporan

Hapus topik menghapus seluruh balasannya. Laporan yang terkait dengan topik maupun balasan **tidak dihapus**: tandai `resolved`, simpan `handled_by` dan `handled_at`, lalu hapus topik dan balasannya dalam satu transaksi. `forum_reports.post_id` menjadi nullable dengan `ON DELETE SET NULL` agar jejak laporan tetap ada. Hanya Admin yang dapat menjalankan tindakan ini.

### EC-22 — Hapus modul yang sudah memiliki riwayat tes

Tolak penghapusan modul jika terdapat riwayat tes (`test_attempts`) untuk modul tersebut. Jika akses Learner perlu ditutup, Superadmin menggunakan takedown yang mengarsipkan modul dan mempertahankan riwayat.

## 5. Pertanyaan Terbuka

Tidak ada keputusan produk terbuka dari daftar PRD 7.4 dan EC-12/EC-22 yang diminta. Ini tidak menyatakan database suatu environment kosong atau seluruh keputusan sudah diimplementasikan.

## 6. Materi Singkat dan Impor Dokumen

- Tautan unit dapat berupa URL YouTube yang valid (`youtube.com/watch`, `youtu.be`, `shorts`, atau `embed`) atau URL file video langsung. Pemutar Admin dan Learner menggunakan embed YouTube hanya dari ID yang diekstrak dan divalidasi server; URL YouTube asli tidak dipakai langsung sebagai `iframe src`. Video privat atau yang melarang embedding dapat gagal diputar dan harus diganti dengan sumber yang mendukung embed.
- `units.reading_content` tetap menjadi kolom penyimpanan; nama label antarmuka adalah **Materi singkat**. Nilainya adalah HTML terbatas, bukan HTML bebas.
- HTML hasil editor atau impor disanitasi di server. Elemen yang diizinkan: paragraf, judul, bold, miring, daftar, dan gambar. Script, atribut event, serta elemen atau atribut aktif lain ditolak/dihapus.
- Gambar yang ditambahkan editor atau diekstrak dari DOCX disimpan secara privat dengan nama acak dan referensi endpoint terkontrol pada HTML. Endpoint hanya mengizinkan Admin atau Learner yang mengakses modul terbit. Maksimal 10 gambar per unit, JPG/JPEG/PNG, maksimal 5 MB per gambar. Hapus gambar milik unit yang sudah tidak direferensikan hanya setelah penyimpanan materi berhasil; hapus seluruh gambar milik unit ketika unit dihapus.
- DOCX dan PDF maksimal 10 MB; PDF maksimal 50 halaman. Pustaka open-source memproses dokumen di browser tanpa mengunggah berkas sumber. Pertahankan paragraf, judul, bold, miring, daftar, dan gambar DOCX bila tersedia. PDF digital diekstrak sebagai teks; DOC lama dan PDF scan/tanpa teks belum didukung dan tidak menggunakan OCR.
- Hasil impor ditampilkan di editor untuk ditinjau dan diedit sebelum penyimpanan. Bila format tidak didukung atau ekstraksi gagal, tampilkan pesan ramah dan biarkan editor manual tersedia; kegagalan tidak boleh menimpa isi materi yang tersimpan.

## 7. ERD Final

```mermaid
erDiagram
    users ||--o{ modules : creates
    modules ||--o{ units : contains
    units ||--o{ unit_quizzes : has
    modules ||--o{ test_questions : has_bank
    users ||--o{ test_attempts : takes
    modules ||--o{ test_attempts : assesses
    test_attempts ||--o{ test_attempt_answers : records
    test_questions ||--o{ test_attempt_answers : answered_in
    users ||--o{ learner_unit_progress : tracks
    units ||--o{ learner_unit_progress : progresses
    users ||--o{ unit_quiz_attempts : takes
    units ||--o{ unit_quiz_attempts : records
    users ||--o{ user_badges : earns
    modules ||--o{ user_badges : awards
    modules ||--o{ forum_posts : hosts
    units o|--o{ forum_posts : contextualizes
    users ||--o{ forum_posts : authors
    forum_posts o|--o{ forum_posts : replies
    forum_posts o|--o{ forum_reports : reported_post
    users ||--o{ forum_reports : reports
    users o|--o{ forum_reports : handles

    users {
        BIGINT id PK
        VARCHAR name
        VARCHAR email UK
        VARCHAR password
        ENUM role "learner, admin, superadmin"
        VARCHAR business_name "NULL"
        BOOL is_temp_password
        BOOL consent_given
        TIMESTAMP consent_at "NULL"
        TIMESTAMP deleted_at "NULL"
    }
    modules {
        BIGINT id PK
        VARCHAR title
        TEXT description
        VARCHAR cover_image "NULL"
        TEXT learning_objectives "NULL"
        ENUM status "draft, published"
        SMALLINT pre_question_count "NULL"
        SMALLINT post_question_count "NULL"
        BOOL shuffle_questions "NULL"
        BIGINT created_by FK
        TIMESTAMP created_at
    }
    units {
        BIGINT id PK
        BIGINT module_id FK
        VARCHAR title
        TEXT learning_objective "NULL"
        VARCHAR video_url
        TEXT reading_content
        INT sequence_order "UK with module_id"
        INT duration "NULL; seconds"
        BOOL is_active "default true"
    }
    unit_quizzes {
        BIGINT id PK
        BIGINT unit_id FK
        TEXT question_text
        JSON options
        CHAR correct_key
        TEXT explanation
    }
    test_questions {
        BIGINT id PK
        BIGINT module_id FK
        ENUM type "pre, post"
        TEXT question_text
        JSON options
        CHAR correct_key
        TEXT explanation
    }
    test_attempts {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT module_id FK
        ENUM type "pre, post"
        DECIMAL score
        TIMESTAMP completed_at "NULL while in progress"
    }
    test_attempt_answers {
        BIGINT id PK
        BIGINT attempt_id FK
        BIGINT question_id FK
        CHAR selected_key
        BOOL is_correct
        UNIQUE attempt_id_question_id
    }
    learner_unit_progress {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT unit_id FK
        INT last_video_pos
        BOOL is_completed
        TIMESTAMP updated_at
        UNIQUE user_id_unit_id
    }
    unit_quiz_attempts {
        BIGINT id PK
        BIGINT user_id FK "delete restricted"
        BIGINT unit_id FK "delete restricted"
        DECIMAL score
        TIMESTAMP completed_at
    }
    user_badges {
        BIGINT id PK
        BIGINT user_id FK
        BIGINT module_id FK
        TIMESTAMP earned_at
        UNIQUE user_id_module_id
    }
    forum_posts {
        BIGINT id PK
        BIGINT module_id FK
        BIGINT unit_id FK "NULL"
        BIGINT user_id FK
        BIGINT parent_id FK "NULL; cascade replies"
        TEXT content
        TIMESTAMP created_at
    }
    forum_reports {
        BIGINT id PK
        BIGINT post_id FK "NULL after post deletion"
        BIGINT reported_by FK
        TEXT reason
        ENUM status "pending, resolved"
        BIGINT handled_by FK "NULL"
        TIMESTAMP handled_at "NULL"
        TIMESTAMP created_at
        UNIQUE post_id_reported_by
    }
```

## 8. Rekap

- Skor pre dan post adalah skor dari pengerjaan tes selesai (`completed_at` terisi) yang paling baru per Learner, modul, dan jenis tes. Urutan ditentukan oleh `completed_at`; bila waktunya sama, ID pengerjaan terbesar dianggap terbaru.
- Filter periode menerapkan rentang inklusif pada `completed_at` sebelum memilih pengerjaan terbaru. Baris rekap hanya tampil bila pasangan Learner–modul memiliki setidaknya satu pengerjaan tes selesai dalam filter tersebut.
- Selisih adalah skor post dikurangi skor pre. Skor yang belum tersedia dan selisih yang tidak dapat dihitung ditampilkan sebagai `-`.
- Unit selesai adalah jumlah progres `is_completed = true` pada unit `is_active = true`, dibagi jumlah seluruh unit aktif modul. Modul tanpa unit aktif memiliki pembilang dan penyebut nol.
- Rata-rata dashboard memakai skor pre dan post terbaru yang sama dengan rekap, tanpa filter periode, serta hanya memasukkan Learner yang memiliki kedua skor pada modul tersebut. Learner yang dihapus/anonim tidak dimasukkan.
- CSV mengekspor seluruh baris yang cocok dengan filter, melintasi seluruh halaman. Kolom dan nilai menggunakan susunan dan pemformatan yang sama dengan tabel. Nilai sel yang dimulai `=`, `+`, `-`, atau `@` diawali tanda kutip tunggal dan file memakai UTF-8 BOM.
- Daftar Learner memakai filter rentang tanggal daftar serta pencarian nama/email; akun soft-delete (`deleted_at` terisi) tidak ditampilkan.

## 9. Superadmin

- **Akses dan batas role (FR-SA01–FR-SA08, FR-S05):** Superadmin memakai halaman login panel yang sama dengan Admin, tanpa registrasi. Route Superadmin hanya untuk role `superadmin`; route Admin tetap khusus role `admin`. Menu tiap role terpisah. Superadmin dapat melihat daftar/detail modul secara baca-saja dan memakai aksi review, takedown, dan keputusan perpanjangan; ia tidak dapat membuat/mengubah isi modul atau mengakses forum, rekap, test attempts, dan skor. Admin hanya dapat mengubah modul miliknya dan tidak dapat menyetujui, meminta revisi, melakukan takedown, atau memutuskan perpanjangan. Middleware server menegakkan semua batas ini.

## 10. Evaluasi

- Pre-test hanya memiliki satu pengerjaan selesai per Learner per modul (`test_attempts.completed_at` terisi); memulai setelah selesai ditolak. Pengerjaan pre-test yang belum selesai boleh dilanjutkan dan tidak membuat baris ganda.
- Post-test boleh selesai berulang kali. Setiap pengerjaan selesai atau sedang berjalan memakai baris `test_attempts` baru; satu pengerjaan berjalan per tipe dan modul dipertahankan untuk memulai ulang yang idempoten.
- Kuis unit adalah latihan dengan passing grade 50. Setiap submit menyimpan satu baris `unit_quiz_attempts`, dapat diulang, tidak mengubah `test_attempts`, dan tidak menghitung skor pre/post. Unit berikutnya terkunci sampai attempt kuis unit terbaru mencapai nilai minimal 50; menyelesaikan unit tetap mensyaratkan kuis lulus.
- Soal kosong dihitung salah. Skor server adalah jumlah nilai jawaban dibagi jumlah soal diberikan dikali 100, dibulatkan 2 desimal.
- Untuk checkbox, nilai satu soal adalah jumlah kunci benar yang dipilih dibagi seluruh kunci benar, sedangkan pilihan salah tidak menambah nilai.
- Kumpulan soal setiap pengerjaan tes dikunci melalui `test_attempt_answers` saat attempt dibuat. Urutan dipertahankan pada autosave dan hasil lanjut; pilihan acak ditentukan sekali saat attempt dibuat.
- `correct_key`, `correct_keys`, dan `explanation` tidak dikirim sebelum tes selesai atau sebelum submit kuis. Setelah pre-test atau post-test selesai, hasil bagi pemilik attempt menyertakan jawaban Learner, kunci, status benar/salah, kredit, dan pembahasan per soal sesuai FR-L21 dan AC-77.
- PS-17 dicabut tanpa menomori ulang kode standar lain: bank pre-test dan post-test boleh memuat soal yang sama. Impor CSV hanya memberi peringatan kemiripan yang tidak memblokir.
- Antrean review menggunakan tanggal `active_from` dalam WIB dan pengajuan terlambat terlama didahulukan; SLA tetap dihitung terpisah. Persetujuan terlambat menggeser tanggal mulai ke hari persetujuan hanya jika sedikitnya 30 hari masih tersisa; jika tidak, sistem mengirim permintaan revisi dengan catatan otomatis.
- Hapus massal dan impor CSV hanya tersedia untuk draft atau perlu revisi. Penggantian bank dan hapus soal menurunkan jumlah soal tes yang dikonfigurasi bila melebihi jumlah soal bank yang tersisa; hasil attempt beserta skor tersimpan tidak diubah.
- Impor CSV tidak mengubah data sebelum konfirmasi. Jika satu baris tidak valid, seluruh transaksi dibatalkan; batas 3–5 soal diterapkan pada hasil akhir kuis unit, sedangkan bank tes memakai rekomendasi 10–20 tanpa batas atas keras.
- Tidak ada tabel baru pada fase evaluasi. Skema evaluasi memakai `test_attempts`, `test_attempt_answers`, dan `unit_quiz_attempts` yang sudah ada.
- **Akun Superadmin sendiri:** Superadmin tidak dapat menghapus atau mengubah role akunnya sendiri. Tidak ada endpoint untuk membuat atau menetapkan role `superadmin`; API perubahan role hanya menerima `learner` atau `admin`.
- **Tambah Admin (FR-SA02, AC-11):** input hanya nama dan email. Server menetapkan role `admin`, membuat password sementara acak kuat, dan menandai `is_temp_password = true`. Password ditampilkan sekali setelah akun dibuat, tidak dikirim lewat email, tidak disimpan di database dalam bentuk teks, dan tidak ditulis ke log.
- **Ubah role (FR-SA04, FR-SA06, AC-12, EC-18):** perubahan hanya melalui endpoint role khusus. Perubahan role tidak mengubah password atau `is_temp_password`; akun tetap memakai password dan status penggantian password yang sudah dimiliki sebelum perubahan role. Keputusan EC-18 ini sudah dipastikan oleh pemilik kebutuhan dan tidak ambigu.
- **Hapus Admin (AB-12, EC-17, AC-13):** gunakan soft delete, jangan menghapus baris `users`. Konten dan foreign key seperti `modules.created_by` tetap valid. Relasi konten yang menampilkan pembuat harus menyertakan akun soft-deleted dan menandainya sebagai akun dihapus.
- **Hapus Learner (keputusan 6, FR-SA05):** lakukan soft delete serta anonimisasi nama, email, nama usaha, password, consent, dan seluruh isi posting/balasan forum milik Learner dalam satu transaksi. Jangan hard-delete baris `users`; catatan belajar tetap tersimpan dan Superadmin tidak diberi akses kepadanya. Email anonim tetap unik agar alamat lama dapat dipakai kembali.
- **Validasi dan pembatasan target (AB-16, FR-S01):** semua operasi akun memakai Form Request; nama wajib maksimal 100 karakter, email wajib dan valid serta unik, dan role hanya `learner` atau `admin`. Route binding `/superadmin/admins/{user}` hanya menerima akun ber-role Admin dan `/superadmin/learners/{user}` hanya menerima Learner; target role lain menghasilkan 404.
- **Metode dan konfirmasi:** perubahan data memakai PUT, perubahan role memakai PUT pada endpoint khusus, penghapusan memakai DELETE dan CSRF; tidak ada aksi tulis melalui GET. UI meminta konfirmasi sebelum menghapus Learner.

## Forum Learner

- **Balasan satu tingkat (FR-L33, AC-33):** semua balasan, termasuk balasan Admin, langsung memakai topik sebagai `parent_id`; balasan atas balasan tidak diizinkan.
- **Pelaporan milik sendiri (FR-L35):** Learner tidak boleh melaporkan posting miliknya sendiri. Penolakan memakai pesan berbahasa Indonesia yang ramah.
- **Isi posting (FR-L32, FR-L33):** topik dan balasan berupa teks biasa maksimal 1000 karakter; konten tidak diperlakukan atau dirender sebagai HTML.
- **Throttle anti-spam:** tiap endpoint pembuatan topik, balasan, dan laporan dibatasi 5 permintaan per menit per pengguna.
- **Skema:** laporan tetap memakai unique `(post_id, reported_by)` yang tersedia. Implementasi forum Learner tidak memerlukan migration baru.
- **Modul archived:** Learner yang telah menyelesaikan pre-test tetap dapat membaca topik, tetapi pembuatan topik, balasan, dan laporan ditolak `403`. Modul draft, submitted, revision_required, approved, atau di luar periode aktif tidak tersedia di forum Learner.
- **Pelaporan:** satu Learner hanya dapat melaporkan posting yang sama sekali; laporan baru berstatus `pending` dan membuat notifikasi database bagi Admin.

## Unduhan Bacaan PDF

- Hanya `reading_content` yang disertakan; video tidak pernah dimasukkan. Unduhan satu unit dan gabungan sama-sama memerlukan pre-test selesai, modul published dalam periode aktif, dan untuk unduhan unit, unit aktif.
- PDF gabungan memuat sampul, daftar isi, lalu setiap bacaan unit aktif dengan urutan `sequence_order`; setiap unit dimulai pada halaman baru. Sumber eksternal dinonaktifkan saat rendering.
- `units.reading_content_updated_at` ditambahkan nullable. Data lama tetap `NULL`, karena waktu perubahan sebelumnya tidak diketahui; pembaruan konten berikutnya menetapkan timestamp. Detail modul mengembalikan waktu pembaruan terbaru atau `null`.

## 10. Content Governance

Keputusan berikut menyelaraskan aturan publikasi dan alur Content Governance yang telah dikonfirmasi. Rincian kode PS-01–PS-30 dan acceptance criteria ada pada [PRD](./PRD.md); model data serta diagram alur ada pada [ERD](./ERD.md).

- **Peran konten:** Admin hanya mengelola modul yang dibuatnya. Superadmin boleh membaca daftar/detail/pratinjau dan mengambil keputusan workflow, tetapi tidak boleh menulis isi modul, melihat forum, rekap, `test_attempts`, atau skor.
- **Alur status:** `draft` → `submitted` → `approved` atau `revision_required` → `published` sesuai periode. Admin mengajukan review setelah Quality Gate lolos; submission mengunci konten sampai diminta revisi. Modul published yang disetujui untuk masa depan berstatus `approved` sampai scheduler menerbitkannya. Takedown langsung mengarsipkan dan menutup akses Learner.
- **Metadata modul dan opsi soal:** kategori/topik serta target peserta tidak lagi menjadi field modul. Tingkat kesulitan tetap `Dasar` atau `Menengah`; setiap soal memiliki minimal dua opsi, dan pilihan ganda tepat satu kunci jawaban.
- **PS-10:** periksa format URL video dan YouTube yang didukung tanpa melakukan request jaringan ke URL masukan.
- **PS-22:** permintaan perpanjangan memerlukan keputusan Superadmin; pending tidak memperpanjang periode. Periode maksimum tetap 12 bulan, dan tidak ada masa tenggang. Jika tanggal akhir tercapai sebelum keputusan, modul diarsipkan dan permintaan ditolak.
- **PS-23–PS-26:** checklist manual Superadmin memeriksa akurasi/relevansi/keterpahaman, keamanan isi, hak cipta, serta privasi pihak ketiga.
- **PS-27:** SLA menghitung hari kerja Senin–Jumat, tanpa kalender hari libur; penanda muncul setelah dua hari kerja. SLA melewati batas setelah tiga hari kerja.
- **PS-30:** edit minor modul terbit hanya untuk koreksi judul, deskripsi, dan thumbnail/sampul. Perubahan isi unit atau soal, termasuk typo di dalamnya, memakai salinan versi. Judul unik global kecuali anggota keluarga versi yang sama. Setelah versi baru disetujui, versi terbit lama langsung diarsipkan.
- **Audit dan notifikasi:** keputusan/status direkam beserta aktor, waktu, catatan, dan metadata relevan; notifikasi in-panel hanya dapat dibaca oleh penerima.
## 11. Format Soal

- **Format bank soal:** bank pre-test, post-test, dan kuis unit mendukung `multiple_choice`, `checkbox`, dan `true_false`. Pilihan ganda memakai satu kunci; checkbox dapat memakai satu atau lebih kunci; benar/salah memakai pilihan baku `Benar` dan `Salah`.
- **Penilaian checkbox (AB-17):** skor per soal adalah jumlah kunci benar yang dipilih dibagi jumlah seluruh kunci benar. Pilihan yang bukan kunci benar tidak menambah nilai dan tidak mengurangi kredit.
- **Penyimpanan kompatibel:** `question_format` mengidentifikasi format; `correct_keys` menyimpan seluruh kunci benar dan `selected_keys` menyimpan seluruh jawaban pada tes. Kolom karakter `correct_key` dan `selected_key` tetap dipertahankan sebagai nilai kunci pertama untuk data/konsumen lama.
- **Status implementasi:** panel Admin dan API Evaluasi Learner menggunakan ketiga format. Aplikasi mobile tidak diubah pada fase Riwayat dan Lencana.

## Riwayat dan lencana

- **Perbandingan skor (FR-L24, FR-L25, AC-28, AC-29):** nilai pre-test memakai pengerjaan pre-test selesai; nilai post-test memakai pengerjaan post-test selesai terbaru menurut `completed_at`, dengan ID terbesar sebagai pemutus waktu yang sama. Selisih adalah post dikurangi pre dan bernilai `null` bila salah satu skor belum tersedia. Riwayat Learner menggunakan service/query pemilihan pengerjaan terbaru yang sama dengan rekap Admin.
- **Pemberian lencana (FR-L27, AB-10, AC-28):** lencana diberikan sekali per Learner per modul saat post-test selesai setelah seluruh unit aktif selesai. `firstOrCreate` dijalankan dalam transaksi finish; constraint unik `(user_id, module_id)` mencegah duplikasi. Pengulangan post-test tidak memberikan lencana kedua.
- **Draft dan data lama:** modul draft tidak muncul di progres dan endpoint riwayat modul mengembalikan `404`. Riwayat yang telah tersimpan tidak dihapus saat modul berubah menjadi draft.
- **Format API:** skor dan selisih berupa angka JSON dengan maksimal dua angka desimal; waktu berupa ISO 8601 dengan offset. Tidak ada parameter ID pengguna, peringkat, atau perbandingan antar pengguna. `attempt_count` menghitung pengerjaan tes selesai saja.
- **Skema:** tabel `user_badges` dan constraint unik `(user_id, module_id)` sudah tersedia; tidak diperlukan migration baru untuk riwayat dan lencana.
- **Sertifikat (FR-L36, AC-63, AC-64):** gunakan tabel `certificates` dengan snapshot agar sertifikat tetap bisa diunduh/verifikasi setelah modul diarsipkan atau judulnya berubah. Constraint `(user_id, module_id)` mencegah sertifikat modul duplikat; nullable `milestone_key=1` bersama `(user_id, milestone_key)` menegakkan satu milestone per pengguna pada basis data yang tidak mendukung partial unique index. Ambang milestone disimpan pada `config/certificates.php` (default 3). Backfill memakai post-test selesai dan progres semua unit aktif, berjalan berurutan serta idempotent.
- **PDF sertifikat (FR-L36):** memakai `barryvdh/laravel-dompdf`; pemuatan URL remote, PHP, dan JavaScript dinonaktifkan. PDF merender snapshot tersanitasi dari template internal dan tidak pernah memuat skor.
- **Progres langkah (FR-L37, AC-65):** persentase adalah langkah pre-test + unit aktif selesai + post-test selesai dibagi jumlah langkah terkini; kuis/rollback tidak mengubah status selesai unit. Daftar dan detail memakai agregasi batch, sedangkan `/api/progress` dan respons penyelesaian unit memakai rumus sama agar persentase konsisten.

## Status dan Urutan Modul serta Teks Soal

- **Status modul Learner (FR-L08, FR-L26, FR-L27):** `completed` bila post-test telah selesai setelah semua unit aktif selesai, sesuai syarat lencana; `in_progress` bila ada attempt pre-test (sedang atau selesai) atau progres unit aktif dan modul belum completed; selain itu `not_started`. Draft tetap tidak ditampilkan.
- **Kunci lintas-modul (FR-L40, AB-18, AC-74):** attempt pre-test dengan ID terkecil yang belum memiliki post-test selesai pada modul published dalam periode aktif menjadi modul aktif Learner. Modul lain tetap muncul pada daftar/detail/progres dengan `locked: true`, tetapi aktivitas materi/unit, kuis, tes, forum, unduhan, dan gambar materi ditolak `403` (`module_locked`). Endpoint informasi daftar/detail/status tes/progres/riwayat/hasil tetap dapat dibaca. Modul lain terbuka setelah post-test modul aktif selesai; modul yang tidak lagi tersedia tidak mengunci akses ke modul aktif lain.
- **Popularitas modul mobile (FR-L41, AB-19, AC-75):** hitung akun Learner aktif yang berbeda dengan minimal satu attempt pre-test, sepanjang waktu. Attempt berulang tetap dihitung satu kali; post-test, akun terhapus, dan role non-Learner dikecualikan. Daftar tren mengurutkan jumlah menurun lalu ID modul menaik; daftar `/api/modules` mempertahankan urutan status/progres yang ada. Hanya modul published dalam periode aktif ditampilkan. Tidak perlu migration karena data berasal dari `test_attempts`.
- **Urutan daftar modul:** `/api/modules` dan `/api/progress` memakai prioritas `in_progress`, `not_started`, lalu `completed`. Dalam kelompok `in_progress`, waktu aktivitas terbaru diurutkan lebih dahulu; ID modul menaik memutus waktu/prioritas yang sama. `test_attempts.last_activity_at` diisi saat attempt dimulai, saat jawaban disimpan, dan saat attempt selesai; progres unit memakai `updated_at`. Attempt lama yang belum selesai tidak memiliki timestamp historis yang dapat dipulihkan, sehingga nilainya tetap `NULL` dan ditempatkan setelah aktivitas bertimestamp.
- **Teks soal (FR-A05, FR-A11):** teks soal, pilihan, dan pembahasan pre/post serta kuis unit disimpan sebagai teks polos. Server menghapus tag HTML, mendekode entitas, mempertahankan baris baru, dan tidak menghapus karakter teks biasa seperti tanda `<`. Pembersihan data lama hanya berjalan lewat command eksplisit; `--dry-run` tidak menulis data.
