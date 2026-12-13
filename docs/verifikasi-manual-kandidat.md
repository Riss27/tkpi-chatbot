# Verifikasi Manual Kandidat Pangan

Berkas ini mencatat setiap butir yang berhenti pada status **verifikasi manual**:
beberapa kandidat TKPI memiliki skor sama kuat sehingga pencocokan otomatis tidak
boleh memilih sendiri.

Aturan: kolom `Keputusan` diisi manual sebelum angka Kondisi 1 dan 2 pada Bab 5
dihitung. Butir tanpa keputusan diperlakukan sebagai **tidak ditemukan** agar angka
tidak bias ke kandidat yang belum diputuskan.

| Profil | Nama pada keluaran model | Skor | Kandidat sama kuat | Alasan | Keputusan |
|---|---|---|---|---|---|
| P01 | Dada ayam fillet | 1,00 | Ayam, daging, bagian dada, bakar; Ayam, daging, bagian dada, goreng; Ayam, daging, bagian dada, rebus | Nama TKPI tidak membedakan bentuk potongan `fillet`; ketiga entri memuat token `dada` dan `ayam` | diterima (Ayam, daging, bagian dada, bakar) |
| P03 | Dada ayam | 1,00 | Ayam, daging, bagian dada, bakar; Ayam, daging, bagian dada, goreng; Ayam, daging, bagian dada, rebus | Kueri tidak menyebut cara pengolahan; ketiga entri memuat token `dada` dan `ayam` | ditolak |
| P05 | Telur ayam rebus | 1,00 | Telur ayam ras, rebus; Telur ayam kampung, rebus | Dua entri sama-sama `rebus`; kueri tidak menyebut ras atau kampung | diterima (Telur ayam ras, rebus) |

## Butir serupa yang belum muncul

Tambahkan baris baru di sini bila pengujian P01–P20 menghasilkan kandidat berskor sama.
Sertakan profil, nama, skor, kandidat, dan alasan mengapa otomatis tidak dapat dipilih.
