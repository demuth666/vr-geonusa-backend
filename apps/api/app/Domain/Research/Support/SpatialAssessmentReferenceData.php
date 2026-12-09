<?php

namespace App\Domain\Research\Support;

use App\Domain\Research\Enums\AssessmentType;

/**
 * Canonical spatial intelligence pretest & posttest items derived from
 * "Tes Kecerdasan Spasial Revisi Terbaru.docx" (5 Maier indicators × 2 items
 * per instrument, 10 disjoint items for pretest and 10 for posttest).
 */
final class SpatialAssessmentReferenceData
{
    public const PRETEST_TITLE = 'Pretest Kecerdasan Spasial';

    public const POSTTEST_TITLE = 'Posttest Kecerdasan Spasial';

    /**
     * @return list<array{
     *     prompt: string,
     *     photo_url: string|null,
     *     photo_caption: string|null,
     *     diagram_url: string|null,
     *     diagram_caption: string|null,
     *     options: list<array{
     *         text: string,
     *         image_url: string|null,
     *         is_correct: bool,
     *     }>,
     * }>
     */
    public static function pretestItems(): array
    {
        return [
            // 1. Persepsi Keruangan (Doc #1 — Borobudur · denah punden berundak)
            [
                'prompt' => 'Candi Borobudur berdiri di atas denah bujur sangkar. Enam teras di bawah berbentuk persegi yang makin ke atas makin kecil, tiga teras di atasnya berbentuk lingkaran, dan di pusatnya berdiri satu stupa induk. Jika seluruh candi dipandang lurus dari atas (denah), gambar yang benar adalah…',
                'photo_url' => 'images/assessments/spatial/q01-photo.jpg',
                'photo_caption' => 'F-01 · Candi Borobudur, tampak keseluruhan dari permukaan tanah (sisi barat daya)',
                'diagram_url' => 'images/assessments/spatial/q01-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q01-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q01-opt-b.png', 'is_correct' => true],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q01-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q01-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 2. Persepsi Keruangan (Doc #5 — Candi Mendut · rusuk mendatar tertinggi)
            [
                'prompt' => 'Atap Candi Mendut bertingkat tiga dan diakhiri sebuah stupa di puncaknya. Empat garis ditebalkan pada gambar. Manakah rusuk MENDATAR yang letaknya paling tinggi? (Perhatikan: garis yang paling tinggi belum tentu mendatar.)',
                'photo_url' => 'images/assessments/spatial/q05-photo.jpg',
                'photo_caption' => 'F-05 · Candi Mendut tampak depan penuh sampai stupa puncak',
                'diagram_url' => 'images/assessments/spatial/q05-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Garis P', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Garis Q', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Garis R', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Garis S', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 3. Visualisasi Keruangan (Doc #6 — Bilik candi · jaring-jaring kubus)
            [
                'prompt' => 'Sebuah bilik candi berbentuk kubus. Tiga sisi yang bertemu pada satu titik sudut dihias berbeda: pintu (persegi panjang) pada sisi depan, relung (segitiga) pada sisi kanan, dan padma (lingkaran) pada sisi atas. Manakah jaring-jaring yang bila dilipat dapat menghasilkan kubus seperti itu?',
                'photo_url' => 'images/assessments/spatial/q06-photo.jpg',
                'photo_caption' => 'F-06 · Dinding luar bilik Candi Kalasan: pintu, relung, hiasan sisi atas',
                'diagram_url' => 'images/assessments/spatial/q06-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q06-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q06-opt-b.png', 'is_correct' => false],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q06-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q06-opt-d.png', 'is_correct' => true],
                ],
            ],
            // 4. Visualisasi Keruangan (Doc #8 — Atap candi · irisan mendatar limas)
            [
                'prompt' => 'Atap sebuah candi dimodelkan sebagai limas beralas persegi. Jika atap itu diiris mendatar (sejajar alas) pada ketinggian setengahnya, bidang irisannya berbentuk…',
                'photo_url' => 'images/assessments/spatial/q08-photo.jpg',
                'photo_caption' => 'F-08 · Atap candi perwara Prambanan dilihat dari bawah',
                'diagram_url' => 'images/assessments/spatial/q08-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Persegi yang lebih kecil dan sebangun dengan alas', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Segitiga', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Trapesium', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Persegi yang sama besar dengan alas', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 5. Rotasi Mental (Doc #11 — Candi Arjuna · denah diputar 90°)
            [
                'prompt' => 'Denah Candi Arjuna berbentuk persegi dengan penampil di sisi barat (kiri) dan sebuah umpak bertanda ● di sudut timur laut. Denah itu diputar 90° searah jarum jam pada bidang gambar. Hasil putaran yang benar adalah…',
                'photo_url' => 'images/assessments/spatial/q11-photo.jpg',
                'photo_caption' => 'F-11 · Candi Arjuna dari sisi barat; penampil pintu terlihat jelas',
                'diagram_url' => 'images/assessments/spatial/q11-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q11-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q11-opt-b.png', 'is_correct' => false],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q11-opt-c.png', 'is_correct' => true],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q11-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 6. Rotasi Mental (Doc #15 — Teras Arupadhatu Borobudur · simetri putar)
            [
                'prompt' => 'Tiga teras lingkaran Borobudur memuat 32 stupa berterawang yang berjarak sama mengelilingi stupa induk. Berapakah sudut putar terkecil (lebih dari 0°) agar susunan stupa itu tampak sama persis seperti semula?',
                'photo_url' => 'images/assessments/spatial/q15-photo.jpg',
                'photo_caption' => 'F-15 · Deretan stupa berterawang pada teras lingkaran Borobudur',
                'diagram_url' => 'images/assessments/spatial/q15-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => '11,25°', 'image_url' => null, 'is_correct' => true],
                    ['text' => '22,5°', 'image_url' => null, 'is_correct' => false],
                    ['text' => '32°', 'image_url' => null, 'is_correct' => false],
                    ['text' => '45°', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 7. Relasi Keruangan (Doc #18 — Mastaka candi · limas segi delapan)
            [
                'prompt' => 'Mastaka (kemuncak) sebuah candi dimodelkan sebagai limas beralas segi delapan. Banyak rusuk limas itu adalah…',
                'photo_url' => 'images/assessments/spatial/q18-photo.jpg',
                'photo_caption' => 'F-18 · Mastaka atau ratna candi',
                'diagram_url' => 'images/assessments/spatial/q18-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => '8 rusuk', 'image_url' => null, 'is_correct' => false],
                    ['text' => '9 rusuk', 'image_url' => null, 'is_correct' => false],
                    ['text' => '16 rusuk', 'image_url' => null, 'is_correct' => true],
                    ['text' => '24 rusuk', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 8. Relasi Keruangan (Doc #20 — Batur candi · pasangan sisi kongruen pada balok)
            [
                'prompt' => 'Batur (kaki) sebuah candi berbentuk balok dengan panjang, lebar, dan tinggi yang ketiganya berbeda. Pernyataan yang benar tentang pasangan sisi yang kongruen adalah…',
                'photo_url' => 'images/assessments/spatial/q20-photo.jpg',
                'photo_caption' => 'F-20 · Kaki (batur) candi berbentuk balok, dua sisi terlihat',
                'diagram_url' => 'images/assessments/spatial/q20-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Terdapat tepat 3 pasang sisi kongruen; setiap sisi kongruen dengan sisi di seberangnya', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Keenam sisinya kongruen satu sama lain', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Hanya alas dan tutup yang kongruen; keempat sisi tegak semuanya berbeda', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Tidak ada sepasang sisi pun yang kongruen karena ketiga ukurannya berbeda', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 9. Orientasi Keruangan (Doc #22 — Trimurti Prambanan · membaca arah dari posisi diri)
            [
                'prompt' => 'Tiga candi utama Prambanan berjajar utara–selatan: Wisnu di utara, Siwa di tengah, Brahma di selatan; ketiganya berpintu di sisi timur. Seorang pengunjung berdiri di depan pintu Candi Siwa (di sebelah timur candi) dan menghadap pintu itu. Candi Brahma berada di sisi… pengunjung.',
                'photo_url' => 'images/assessments/spatial/q22-photo.jpg',
                'photo_caption' => 'F-22 · Tiga candi utama Prambanan berjajar, difoto dari sisi timur',
                'diagram_url' => 'images/assessments/spatial/q22-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Kanan', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Kiri', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Belakang', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Depan', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 10. Orientasi Keruangan (Doc #24 — Atap bertingkat · menyusun ulang tampak atas)
            [
                'prompt' => 'Atap sebuah candi tersusun atas tiga tingkat berdenah persegi yang makin ke atas makin kecil dan sepusat. Jika atap itu dipandang tepat dari atas, penampakannya adalah…',
                'photo_url' => 'images/assessments/spatial/q24-photo.jpg',
                'photo_caption' => 'F-24 · Atap bertingkat Candi Arjuna dilihat dari bawah',
                'diagram_url' => 'images/assessments/spatial/q24-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q24-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q24-opt-b.png', 'is_correct' => true],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q24-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q24-opt-d.png', 'is_correct' => false],
                ],
            ],
        ];
    }

    /**
     * @return list<array{
     *     prompt: string,
     *     photo_url: string|null,
     *     photo_caption: string|null,
     *     diagram_url: string|null,
     *     diagram_caption: string|null,
     *     options: list<array{
     *         text: string,
     *         image_url: string|null,
     *         is_correct: bool,
     *     }>,
     * }>
     */
    public static function posttestItems(): array
    {
        return [
            // 1. Persepsi Keruangan (Doc #3 — Candi Sukuh · siluet limas terpancung)
            [
                'prompt' => 'Candi Sukuh di lereng Gunung Lawu berbentuk seperti limas yang puncaknya dipotong rata (limas terpancung). Jika candi dipandang lurus dari samping, siluetnya berbentuk…',
                'photo_url' => 'images/assessments/spatial/q03-photo.jpg',
                'photo_caption' => 'F-03 · Candi Sukuh dilihat serong dari halaman depan',
                'diagram_url' => 'images/assessments/spatial/q03-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q03-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q03-opt-b.png', 'is_correct' => false],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q03-opt-c.png', 'is_correct' => true],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q03-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 2. Persepsi Keruangan (Doc #4 — Candi Arjuna, Dieng · tampak depan)
            [
                'prompt' => 'Candi Arjuna berupa bilik berdenah persegi dengan satu penampil (bagian yang menjorok keluar) berisi pintu masuk di sisi barat, serta atap bertingkat tiga yang makin ke atas makin kecil. Gambar berikut memperlihatkan modelnya dari arah serong. Manakah tampak depan candi — yaitu tampak dari sisi barat, dipandang lurus?',
                'photo_url' => 'images/assessments/spatial/q04-photo.jpg',
                'photo_caption' => 'F-04 · Candi Arjuna dilihat serong; penampil dan atap bertingkat terlihat',
                'diagram_url' => 'images/assessments/spatial/q04-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q04-opt-a.png', 'is_correct' => true],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q04-opt-b.png', 'is_correct' => false],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q04-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q04-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 3. Visualisasi Keruangan (Doc #9 — Stupa induk Borobudur · irisan mendatar setengah bola)
            [
                'prompt' => 'Stupa induk Borobudur dimodelkan sebagai setengah bola. Jika stupa diiris mendatar pada beberapa ketinggian yang berbeda, bentuk irisannya adalah…',
                'photo_url' => 'images/assessments/spatial/q09-photo.jpg',
                'photo_caption' => 'F-09 · Stupa induk Borobudur, foto dekat',
                'diagram_url' => 'images/assessments/spatial/q09-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Lingkaran yang makin besar ke arah puncak', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Lingkaran yang makin kecil ke arah puncak', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Persegi yang makin kecil ke arah puncak', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Setengah lingkaran pada setiap ketinggian', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 4. Visualisasi Keruangan (Doc #10 — Prambanan · menguraikan bangun penyusun)
            [
                'prompt' => 'Siluet candi pada gambar tersusun atas batur (kaki), badan bilik, atap bertingkat yang makin ke atas makin kecil, dan ratna di puncaknya. Gabungan bangun ruang yang paling tepat menggambarkan susunan itu adalah…',
                'photo_url' => 'images/assessments/spatial/q10-photo.jpg',
                'photo_caption' => 'F-10 · Satu candi Prambanan utuh: batur, badan, atap bertingkat, ratna',
                'diagram_url' => 'images/assessments/spatial/q10-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Kubus + tabung + kerucut', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Balok + prisma segitiga + bola', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Tiga limas bertumpuk tanpa balok', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Balok (batur dan badan) + beberapa limas terpancung bertumpuk (atap) + limas kecil di puncak', 'image_url' => null, 'is_correct' => true],
                ],
            ],
            // 5. Rotasi Mental (Doc #12 — Candi Siwa Prambanan · denah diputar 180°)
            [
                'prompt' => 'Denah Candi Siwa berbentuk salib dengan empat penampil. Penampil bertangga (digambar lebih besar, bergaris-garis) berada di sisi timur, dan sebuah arca penjaga (●) berada di sisi utara. Jika denah diputar setengah putaran (180°) terhadap titik pusatnya, hasilnya adalah…',
                'photo_url' => 'images/assessments/spatial/q12-photo.jpg',
                'photo_caption' => 'F-12 · Candi Siwa Prambanan dari timur: tangga masuk dan penampil',
                'diagram_url' => 'images/assessments/spatial/q12-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q12-opt-a.png', 'is_correct' => true],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q12-opt-b.png', 'is_correct' => false],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q12-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q12-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 6. Rotasi Mental (Doc #13 — Simbar candi · putaran atau pencerminan)
            [
                'prompt' => 'Simbar (antefiks) adalah hiasan batu bersudut pada tepi atap candi. Bentuk acuan di bawah ini tidak simetris. Manakah gambar yang merupakan hasil PUTARAN dari bentuk acuan jadi bukan hasil pencerminan?',
                'photo_url' => 'images/assessments/spatial/q13-photo.jpg',
                'photo_caption' => 'F-13 · Foto dekat simbar (antefiks) bersudut di tepi atap candi',
                'diagram_url' => 'images/assessments/spatial/q13-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q13-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q13-opt-b.png', 'is_correct' => true],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q13-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q13-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 7. Relasi Keruangan (Doc #17 — Garbhagriha Sambisari · kesesuaian antar tampak)
            [
                'prompt' => 'Bilik utama (garbhagriha) Candi Sambisari mendekati bentuk kubus. Tampak depan memperlihatkan pintu di tengah sisi depan; tampak samping kanan memperlihatkan relung di tengah sisi kanan. Manakah tampak atas yang sesuai dengan kedua tampak itu? (Panah pada pilihan menunjukkan arah depan.)',
                'photo_url' => 'images/assessments/spatial/q17-photo.jpg',
                'photo_caption' => 'F-17 · Pintu bilik utama Candi Sambisari dilihat lurus dari depan',
                'diagram_url' => 'images/assessments/spatial/q17-diagram.png',
                'diagram_caption' => 'Kiri: Tampak depan · Kanan: Tampak samping kanan',
                'options' => [
                    ['text' => 'Pilihan A', 'image_url' => 'images/assessments/spatial/q17-opt-a.png', 'is_correct' => false],
                    ['text' => 'Pilihan B', 'image_url' => 'images/assessments/spatial/q17-opt-b.png', 'is_correct' => true],
                    ['text' => 'Pilihan C', 'image_url' => 'images/assessments/spatial/q17-opt-c.png', 'is_correct' => false],
                    ['text' => 'Pilihan D', 'image_url' => 'images/assessments/spatial/q17-opt-d.png', 'is_correct' => false],
                ],
            ],
            // 8. Relasi Keruangan (Doc #19 — Candi Plaosan Lor · hubungan dua candi kembar)
            [
                'prompt' => 'Dua candi induk Plaosan Lor berukuran dan berbentuk sama persis, berdiri berdampingan pada arah utara–selatan, dan keduanya berpintu di sisi barat. Hubungan candi selatan terhadap candi utara paling tepat dinyatakan sebagai…',
                'photo_url' => 'images/assessments/spatial/q19-photo.jpg',
                'photo_caption' => 'F-19 · Dua candi induk Plaosan Lor dalam satu bingkai',
                'diagram_url' => 'images/assessments/spatial/q19-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Pencerminan terhadap garis mendatar di antara keduanya', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Rotasi 180° terhadap titik di antara keduanya', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Dilatasi (perbesaran)', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Translasi (pergeseran) ke arah selatan', 'image_url' => null, 'is_correct' => true],
                ],
            ],
            // 9. Orientasi Keruangan (Doc #21 — Pradaksina Borobudur · arah badan sendiri)
            [
                'prompt' => 'Dalam pradaksina, peziarah mengelilingi candi searah jarum jam bila dilihat dari atas. Jika kamu berjalan searah jarum jam mengelilingi candi, dinding candi selalu berada di sisi… tubuhmu.',
                'photo_url' => 'images/assessments/spatial/q21-photo.jpg',
                'photo_caption' => 'F-21 · Lorong pradaksina Borobudur dengan dinding relief di satu sisi',
                'diagram_url' => 'images/assessments/spatial/q21-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Kanan', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Kiri', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Depan', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Belakang', 'image_url' => null, 'is_correct' => false],
                ],
            ],
            // 10. Orientasi Keruangan (Doc #23 — Kelompok Candi Arjuna · orientasi di lapangan)
            [
                'prompt' => 'Empat candi kelompok Arjuna di Dieng berjajar dari utara ke selatan berturut-turut: Arjuna, Srikandi, Puntadewa, Sembadra. Keempatnya menghadap barat. Kamu berdiri di depan pintu Candi Arjuna dan menghadap pintu itu. Candi Sembadra berada di sisi…',
                'photo_url' => 'images/assessments/spatial/q23-photo.jpg',
                'photo_caption' => 'F-23 · Deret empat candi kelompok Arjuna difoto dari sisi barat',
                'diagram_url' => 'images/assessments/spatial/q23-diagram.png',
                'diagram_caption' => null,
                'options' => [
                    ['text' => 'Depan', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Kiri', 'image_url' => null, 'is_correct' => false],
                    ['text' => 'Kanan', 'image_url' => null, 'is_correct' => true],
                    ['text' => 'Belakang', 'image_url' => null, 'is_correct' => false],
                ],
            ],
        ];
    }

    /**
     * @return list<array{AssessmentType, string, list<array<string, mixed>>}>
     */
    public static function instruments(): array
    {
        return [
            [AssessmentType::Pretest, self::PRETEST_TITLE, self::pretestItems()],
            [AssessmentType::Posttest, self::POSTTEST_TITLE, self::posttestItems()],
        ];
    }
}
