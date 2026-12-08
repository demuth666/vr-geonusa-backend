<?php

namespace App\Domain\Geometry\Support;

final class GeometryShapeReferenceData
{
    /**
     * Canonical geometry shape study material for the eight Borobudur detector shapes.
     *
     * Used by both the schema backfill migration (so production deployments update
     * existing rows via `php artisan migrate --force`) and `BorobudurSeeder`.
     *
     * @return array<string, array{
     *     name: string,
     *     description: string,
     *     diagram_image_url: string,
     *     study_material: array<string, mixed>,
     * }>
     */
    public static function all(): array
    {
        return [
            'kubus' => [
                'name' => 'Kubus',
                'description' => 'Bangun ruang dengan enam sisi datar berbentuk persegi yang sama besar.',
                'diagram_image_url' => 'images/geometry-shapes/kubus.png',
                'study_material' => [
                    'diagram_caption' => 'Kubus · rusuk s',
                    'definition' => 'Kubus adalah bangun ruang yang dibatasi oleh 6 sisi berbentuk persegi yang sama besar (kongruen). Kubus memiliki 12 rusuk yang sama panjang dan 8 titik sudut.',
                    'elements' => [
                        'faces' => 6,
                        'edges' => 12,
                        'vertices' => 8,
                        'vertices_label' => 'titik sudut',
                        'summary' => '6 · 12 · 8',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => '6 sisi persegi, masing-masing seluas s × s.',
                        'formula' => 'L = 6s²',
                        'latex' => 'L = 6s^2',
                        'short_formula' => '6s²',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => null,
                        'formula' => 'V = s × s × s = s³',
                        'latex' => 'V = s \times s \times s = s^3',
                        'short_formula' => 's³',
                    ],
                    'symbols' => [
                        ['symbol' => 's', 'meaning' => 'panjang rusuk'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'balok' => [
                'name' => 'Balok',
                'description' => 'Bangun ruang dengan enam sisi datar berbentuk persegi panjang.',
                'diagram_image_url' => 'images/geometry-shapes/balok.png',
                'study_material' => [
                    'diagram_caption' => 'Balok · panjang p, lebar l, tinggi t',
                    'definition' => 'Balok adalah bangun ruang yang dibatasi oleh 6 sisi berbentuk persegi panjang, dengan 3 pasang sisi berhadapan yang sama besar. Balok memiliki 12 rusuk dan 8 titik sudut.',
                    'elements' => [
                        'faces' => 6,
                        'edges' => 12,
                        'vertices' => 8,
                        'vertices_label' => 'titik sudut',
                        'summary' => '6 · 12 · 8',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => 'Jumlah 3 pasang sisi, yaitu sisi p × l, p × t, dan l × t, masing-masing dua kali.',
                        'formula' => 'L = 2(pl + pt + lt)',
                        'latex' => 'L = 2(pl + pt + lt)',
                        'short_formula' => '2(pl + pt + lt)',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => null,
                        'formula' => 'V = p × l × t',
                        'latex' => 'V = p \times l \times t',
                        'short_formula' => 'p × l × t',
                    ],
                    'symbols' => [
                        ['symbol' => 'p, l, t', 'meaning' => 'panjang, lebar, tinggi'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'tabung' => [
                'name' => 'Tabung',
                'description' => 'Bangun ruang dengan dua alas lingkaran sejajar dan selimut melengkung.',
                'diagram_image_url' => 'images/geometry-shapes/tabung.png',
                'study_material' => [
                    'diagram_caption' => 'Tabung · jari-jari r, tinggi t',
                    'definition' => 'Tabung adalah bangun ruang yang dibatasi oleh dua lingkaran sejajar yang sama besar (alas dan tutup) serta satu sisi lengkung yang disebut selimut. Bila dibuka, selimut tabung berbentuk persegi panjang dengan panjang 2πr dan lebar t. Tabung memiliki 3 sisi, 2 rusuk, dan tidak memiliki titik sudut.',
                    'elements' => [
                        'faces' => 3,
                        'edges' => 2,
                        'vertices' => 0,
                        'vertices_label' => 'titik sudut',
                        'summary' => '3 · 2 · 0',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => 'Luas alas + luas tutup + luas selimut.',
                        'formula' => 'L = 2πr² + 2πrt = 2πr(r + t)',
                        'latex' => 'L = 2\pi r^2 + 2\pi r t = 2\pi r(r + t)',
                        'short_formula' => '2πr(r + t)',
                        'variants' => [
                            [
                                'label' => 'Tabung tanpa tutup',
                                'explanation' => null,
                                'formula' => 'L = πr² + 2πrt',
                                'latex' => 'L = \pi r^2 + 2\pi r t',
                            ],
                        ],
                    ],
                    'volume' => [
                        'explanation' => 'Luas alas × tinggi.',
                        'formula' => 'V = πr²t',
                        'latex' => 'V = \pi r^2 t',
                        'short_formula' => 'πr²t',
                    ],
                    'symbols' => [
                        ['symbol' => 'r', 'meaning' => 'jari-jari lingkaran'],
                        ['symbol' => 'd', 'meaning' => 'diameter, d = 2r'],
                        ['symbol' => 't', 'meaning' => 'tinggi'],
                        ['symbol' => 'π', 'meaning' => 'pi, ≈ 22/7 (bila r atau d kelipatan 7) atau ≈ 3,14'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'kerucut' => [
                'name' => 'Kerucut',
                'description' => 'Bangun ruang dengan alas lingkaran dan satu titik puncak.',
                'diagram_image_url' => 'images/geometry-shapes/kerucut.png',
                'study_material' => [
                    'diagram_caption' => 'Kerucut · jari-jari r, tinggi t, garis pelukis s',
                    'definition' => 'Kerucut adalah bangun ruang yang dibatasi oleh alas berbentuk lingkaran dan satu sisi lengkung (selimut) yang meruncing ke sebuah titik puncak. Bila dibuka, selimut kerucut berbentuk juring lingkaran. Kerucut memiliki 2 sisi, 1 rusuk, dan 1 titik puncak.',
                    'elements' => [
                        'faces' => 2,
                        'edges' => 1,
                        'vertices' => 1,
                        'vertices_label' => 'titik puncak',
                        'summary' => '2 · 1 · 1 (puncak)',
                    ],
                    'prerequisites' => [
                        [
                            'label' => 'Garis pelukis (s)',
                            'explanation' => 'Garis dari titik puncak ke tepi alas, dihitung dengan teorema Pythagoras.',
                            'formula' => 's = √(r² + t²)',
                            'latex' => 's = \sqrt{r^2 + t^2}',
                        ],
                    ],
                    'surface_area' => [
                        'explanation' => 'Luas alas + luas selimut.',
                        'formula' => 'L = πr² + πrs = πr(r + s)',
                        'latex' => 'L = \pi r^2 + \pi r s = \pi r(r + s)',
                        'short_formula' => 'πr(r + s)',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => 'Sepertiga volume tabung dengan alas dan tinggi yang sama.',
                        'formula' => 'V = ⅓πr²t',
                        'latex' => 'V = \frac{1}{3}\pi r^2 t',
                        'short_formula' => '⅓πr²t',
                    ],
                    'symbols' => [
                        ['symbol' => 'r', 'meaning' => 'jari-jari lingkaran alas'],
                        ['symbol' => 'd', 'meaning' => 'diameter, d = 2r'],
                        ['symbol' => 't', 'meaning' => 'tinggi'],
                        ['symbol' => 's', 'meaning' => 'garis pelukis'],
                        ['symbol' => 'π', 'meaning' => 'pi, ≈ 22/7 (bila r atau d kelipatan 7) atau ≈ 3,14'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'limas-segiempat' => [
                'name' => 'Limas Segi Empat',
                'description' => 'Bangun ruang dengan alas persegi dan empat sisi tegak berbentuk segitiga.',
                'diagram_image_url' => 'images/geometry-shapes/limas-segiempat.png',
                'study_material' => [
                    'diagram_caption' => 'Limas segiempat · alas p × l, tinggi t',
                    'definition' => 'Limas segiempat adalah bangun ruang yang alasnya berbentuk segiempat (persegi atau persegi panjang) dan keempat sisi tegaknya berbentuk segitiga yang bertemu di satu titik puncak. Limas segiempat memiliki 5 sisi, 8 rusuk, dan 5 titik sudut.',
                    'elements' => [
                        'faces' => 5,
                        'edges' => 8,
                        'vertices' => 5,
                        'vertices_label' => 'titik sudut',
                        'summary' => '5 · 8 · 5',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => 'Luas alas + jumlah luas 4 sisi tegak (segitiga).',
                        'formula' => 'L = luas alas + jumlah luas 4 sisi tegak (segitiga)',
                        'latex' => 'L = \text{luas alas} + \text{jumlah luas 4 sisi tegak (segitiga)}',
                        'short_formula' => 'luas alas + jumlah luas sisi tegak',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => 'Sepertiga dari hasil kali luas alas dan tinggi limas.',
                        'formula' => 'V = ⅓ × luas alas × t',
                        'latex' => 'V = \frac{1}{3} \times \text{luas alas} \times t',
                        'short_formula' => '⅓ × luas alas × t',
                    ],
                    'symbols' => [
                        ['symbol' => 'p, l', 'meaning' => 'panjang dan lebar alas'],
                        ['symbol' => 't', 'meaning' => 'tinggi limas'],
                        ['symbol' => 'tₛ', 'meaning' => 'tinggi segitiga sisi tegak'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'bola' => [
                'name' => 'Bola',
                'description' => 'Bangun ruang dengan semua titik pada permukaannya berjarak sama dari pusat.',
                'diagram_image_url' => 'images/geometry-shapes/bola.png',
                'study_material' => [
                    'diagram_caption' => 'Bola · jari-jari r',
                    'definition' => 'Bola adalah bangun ruang yang dibatasi oleh satu sisi lengkung, di mana setiap titik pada permukaannya berjarak sama (r) dari titik pusat. Bola memiliki 1 sisi, tidak memiliki rusuk, dan tidak memiliki titik sudut.',
                    'elements' => [
                        'faces' => 1,
                        'edges' => 0,
                        'vertices' => 0,
                        'vertices_label' => 'titik sudut',
                        'summary' => '1 · 0 · 0',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => 'Empat kali luas lingkaran yang berjari-jari sama.',
                        'formula' => 'L = 4πr²',
                        'latex' => 'L = 4\pi r^2',
                        'short_formula' => '4πr²',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => null,
                        'formula' => 'V = ⁴⁄₃πr³',
                        'latex' => 'V = \frac{4}{3}\pi r^3',
                        'short_formula' => '⁴⁄₃πr³',
                    ],
                    'symbols' => [
                        ['symbol' => 'r', 'meaning' => 'jari-jari bola'],
                        ['symbol' => 'd', 'meaning' => 'diameter, d = 2r'],
                        ['symbol' => 'π', 'meaning' => 'pi, ≈ 22/7 (bila r atau d kelipatan 7) atau ≈ 3,14'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'setengah-bola' => [
                'name' => 'Setengah Bola',
                'description' => 'Bagian dari bola yang dibatasi oleh sebuah lingkaran besar.',
                'diagram_image_url' => 'images/geometry-shapes/setengah-bola.png',
                'study_material' => [
                    'diagram_caption' => 'Setengah bola · jari-jari r',
                    'definition' => 'Setengah bola (belahan bola) adalah bangun ruang hasil membelah bola tepat melalui titik pusatnya. Bangun ini dibatasi oleh satu sisi lengkung (setengah kulit bola) dan satu sisi datar berbentuk lingkaran. Setengah bola memiliki 2 sisi, 1 rusuk, dan tidak memiliki titik sudut.',
                    'elements' => [
                        'faces' => 2,
                        'edges' => 1,
                        'vertices' => 0,
                        'vertices_label' => 'titik sudut',
                        'summary' => '2 · 1 · 0',
                    ],
                    'prerequisites' => [],
                    'surface_area' => [
                        'explanation' => 'Setengah bola padat (tertutup): setengah kulit bola + lingkaran penutup.',
                        'formula' => 'L = 2πr² + πr² = 3πr²',
                        'latex' => 'L = 2\pi r^2 + \pi r^2 = 3\pi r^2',
                        'short_formula' => '3πr²',
                        'variants' => [
                            [
                                'label' => 'Setengah bola berongga (tanpa tutup, seperti mangkuk)',
                                'explanation' => null,
                                'formula' => 'L = 2πr²',
                                'latex' => 'L = 2\pi r^2',
                            ],
                        ],
                    ],
                    'volume' => [
                        'explanation' => 'Setengah volume bola.',
                        'formula' => 'V = ½ × ⁴⁄₃πr³ = ⅔πr³',
                        'latex' => 'V = \frac{1}{2} \times \frac{4}{3}\pi r^3 = \frac{2}{3}\pi r^3',
                        'short_formula' => '⅔πr³',
                    ],
                    'symbols' => [
                        ['symbol' => 'r', 'meaning' => 'jari-jari bola'],
                        ['symbol' => 'd', 'meaning' => 'diameter, d = 2r'],
                        ['symbol' => 'π', 'meaning' => 'pi, ≈ 22/7 (bila r atau d kelipatan 7) atau ≈ 3,14'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
            'prisma-segitiga' => [
                'name' => 'Prisma Segitiga',
                'description' => 'Bangun ruang dengan dua alas segitiga sejajar dan sisi tegak berbentuk persegi panjang.',
                'diagram_image_url' => 'images/geometry-shapes/prisma-segitiga.png',
                'study_material' => [
                    'diagram_caption' => 'Prisma segitiga · alas a, tinggi segitiga tₐ, tinggi prisma t',
                    'definition' => 'Prisma segitiga adalah bangun ruang yang dibatasi oleh dua segitiga sejajar yang sama besar (alas dan tutup) serta tiga sisi tegak berbentuk persegi panjang. Prisma segitiga memiliki 5 sisi, 9 rusuk, dan 6 titik sudut.',
                    'elements' => [
                        'faces' => 5,
                        'edges' => 9,
                        'vertices' => 6,
                        'vertices_label' => 'titik sudut',
                        'summary' => '5 · 9 · 6',
                    ],
                    'prerequisites' => [
                        [
                            'label' => 'Luas alas (segitiga)',
                            'explanation' => 'Luas alas (segitiga) dengan alas a dan tinggi segitiga tₐ.',
                            'formula' => 'luas alas = ½ × a × tₐ',
                            'latex' => '\text{luas alas} = \frac{1}{2} a \times t_a',
                        ],
                    ],
                    'surface_area' => [
                        'explanation' => 'Dua kali luas alas + keliling alas × tinggi prisma.',
                        'formula' => 'L = 2 × luas alas + keliling alas × t',
                        'latex' => 'L = 2 \times \text{luas alas} + \text{keliling alas} \times t',
                        'short_formula' => '2 × luas alas + keliling alas × t',
                        'variants' => [],
                    ],
                    'volume' => [
                        'explanation' => 'Luas alas × tinggi prisma.',
                        'formula' => 'V = luas alas × t = (½ × a × tₐ) × t',
                        'latex' => 'V = \text{luas alas} \times t = \left(\frac{1}{2} a \times t_a\right) \times t',
                        'short_formula' => 'luas alas × t',
                    ],
                    'symbols' => [
                        ['symbol' => 'a, tₐ', 'meaning' => 'alas dan tinggi segitiga'],
                        ['symbol' => 't', 'meaning' => 'tinggi prisma'],
                        ['symbol' => 'L', 'meaning' => 'luas permukaan (satuan persegi, misalnya cm²)'],
                        ['symbol' => 'V', 'meaning' => 'volume (satuan kubik, misalnya cm³)'],
                    ],
                ],
            ],
        ];
    }
}
