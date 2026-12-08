<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $hubs = [
            // --- PELABUHAN INTERNASIONAL UTAMA (GLOBAL PORTS) ---
            [
                'name' => 'Port of Singapore (PSA Singapore)',
                'city' => 'Singapore',
                'country' => 'Singapore',
                'latitude' => 1.2644,
                'longitude' => 103.8223,
            ],
            [
                'name' => 'Port of Shanghai (Yangshan Deep-Water Port)',
                'city' => 'Shanghai',
                'country' => 'China',
                'latitude' => 30.6265,
                'longitude' => 122.0650,
            ],
            [
                'name' => 'Port of Busan (Busan New Port)',
                'city' => 'Busan',
                'country' => 'South Korea',
                'latitude' => 35.0796,
                'longitude' => 128.8315,
            ],
            [
                'name' => 'Port of Tokyo (Tokyo Bay Container Terminal)',
                'city' => 'Tokyo',
                'country' => 'Japan',
                'latitude' => 35.6192,
                'longitude' => 139.7798,
            ],
            [
                'name' => 'Port of Jebel Ali (DP World Dubai)',
                'city' => 'Dubai',
                'country' => 'United Arab Emirates',
                'latitude' => 24.9857,
                'longitude' => 55.0273,
            ],
            [
                'name' => 'Port of Rotterdam (Maasvlakte Terminal)',
                'city' => 'Rotterdam',
                'country' => 'Netherlands',
                'latitude' => 51.9550,
                'longitude' => 4.1329,
            ],
            [
                'name' => 'Port of Hamburg (Eurogate Container Terminal)',
                'city' => 'Hamburg',
                'country' => 'Germany',
                'latitude' => 53.5249,
                'longitude' => 9.9324,
            ],
            [
                'name' => 'Port of Los Angeles (San Pedro Bay)',
                'city' => 'Los Angeles',
                'country' => 'United States',
                'latitude' => 33.7405,
                'longitude' => -118.2720,
            ],
            [
                'name' => 'Port of Santos (South America Hub)',
                'city' => 'Santos',
                'country' => 'Brazil',
                'latitude' => -23.9608,
                'longitude' => -46.3019,
            ],
            [
                'name' => 'Port of Sydney (Port Botany Terminal)',
                'city' => 'Sydney',
                'country' => 'Australia',
                'latitude' => -33.9746,
                'longitude' => 151.2165,
            ],
            [
                'name' => 'Port of Tanjung Priok (Jakarta International Container Terminal)',
                'city' => 'Jakarta',
                'country' => 'Indonesia',
                'latitude' => -6.1045,
                'longitude' => 106.8805,
            ],
            [
                'name' => 'Port of Belawan (Medan International Seaport)',
                'city' => 'Medan',
                'country' => 'Indonesia',
                'latitude' => 3.7889,
                'longitude' => 98.6869,
            ],
            [
                'name' => 'Port of Krueng Geukueh (Aceh Utara Seaport)',
                'city' => 'Lhokseumawe',
                'country' => 'Indonesia',
                'latitude' => 5.2439,
                'longitude' => 97.0419,
            ],

            // --- WILAYAH ACEH ---
            [
                'name' => 'Langsa Sorting Hub (DC Langsa)',
                'city' => 'Langsa',
                'country' => 'Indonesia',
                'latitude' => 4.4683,
                'longitude' => 97.9683,
            ],
            [
                'name' => 'Banda Aceh Gateway Hub (DC Banda Aceh)',
                'city' => 'Banda Aceh',
                'country' => 'Indonesia',
                'latitude' => 5.5483,
                'longitude' => 95.3238,
            ],
            [
                'name' => 'Lhokseumawe Transit Hub (DC Lhokseumawe)',
                'city' => 'Lhokseumawe',
                'country' => 'Indonesia',
                'latitude' => 5.1801,
                'longitude' => 97.1507,
            ],
            [
                'name' => 'Meulaboh West Coast Hub (DC Aceh Barat)',
                'city' => 'Meulaboh',
                'country' => 'Indonesia',
                'latitude' => 4.1363,
                'longitude' => 96.1285,
            ],
            [
                'name' => 'Takengon Central Aceh Hub (DC Aceh Tengah)',
                'city' => 'Takengon',
                'country' => 'Indonesia',
                'latitude' => 4.6295,
                'longitude' => 96.8469,
            ],

            // --- SUMATERA ---
            [
                'name' => 'Medan Amplas Mega Hub (DC Medan)',
                'city' => 'Medan',
                'country' => 'Indonesia',
                'latitude' => 3.5952,
                'longitude' => 98.6722,
            ],
            [
                'name' => 'Pekanbaru Central Hub (DC Pekanbaru)',
                'city' => 'Pekanbaru',
                'country' => 'Indonesia',
                'latitude' => 0.5071,
                'longitude' => 101.4478,
            ],
            [
                'name' => 'Batam Cargo Air & Sea Hub (DC Batam)',
                'city' => 'Batam',
                'country' => 'Indonesia',
                'latitude' => 1.0456,
                'longitude' => 104.0305,
            ],
            [
                'name' => 'Padang Logistics Hub (DC Padang)',
                'city' => 'Padang',
                'country' => 'Indonesia',
                'latitude' => -0.9471,
                'longitude' => 100.4172,
            ],
            [
                'name' => 'Palembang South Sumatera Hub (DC Palembang)',
                'city' => 'Palembang',
                'country' => 'Indonesia',
                'latitude' => -2.9761,
                'longitude' => 104.7754,
            ],
            [
                'name' => 'Bandar Lampung Cross-Strait Hub (DC Lampung)',
                'city' => 'Bandar Lampung',
                'country' => 'Indonesia',
                'latitude' => -5.3971,
                'longitude' => 105.2668,
            ],

            // --- JAWA & BALI ---
            [
                'name' => 'Cengkareng Air Cargo & Mega Hub (DC Jakarta)',
                'city' => 'Jakarta',
                'country' => 'Indonesia',
                'latitude' => -6.2088,
                'longitude' => 106.8456,
            ],
            [
                'name' => 'Cikarang Industrial Sorting Center (DC Bekasi)',
                'city' => 'Bekasi',
                'country' => 'Indonesia',
                'latitude' => -6.2383,
                'longitude' => 106.9756,
            ],
            [
                'name' => 'Bandung Gedebage Hub (DC Bandung)',
                'city' => 'Bandung',
                'country' => 'Indonesia',
                'latitude' => -6.9175,
                'longitude' => 107.6191,
            ],
            [
                'name' => 'Semarang Tanjung Emas Hub (DC Semarang)',
                'city' => 'Semarang',
                'country' => 'Indonesia',
                'latitude' => -6.9667,
                'longitude' => 110.4167,
            ],
            [
                'name' => 'Yogyakarta Distribution Center (DC Yogyakarta)',
                'city' => 'Yogyakarta',
                'country' => 'Indonesia',
                'latitude' => -7.7956,
                'longitude' => 110.3695,
            ],
            [
                'name' => 'Surabaya Osowilangun Mega Hub (DC Surabaya)',
                'city' => 'Surabaya',
                'country' => 'Indonesia',
                'latitude' => -7.2575,
                'longitude' => 112.7521,
            ],
            [
                'name' => 'Denpasar Bali Gateway Hub (DC Denpasar)',
                'city' => 'Denpasar',
                'country' => 'Indonesia',
                'latitude' => -8.6705,
                'longitude' => 115.2126,
            ],

            // --- KALIMANTAN ---
            [
                'name' => 'Pontianak Khatulistiwa Hub (DC Pontianak)',
                'city' => 'Pontianak',
                'country' => 'Indonesia',
                'latitude' => -0.0263,
                'longitude' => 109.3425,
            ],
            [
                'name' => 'Balikpapan East Kalimantan Hub (DC Balikpapan)',
                'city' => 'Balikpapan',
                'country' => 'Indonesia',
                'latitude' => -1.2379,
                'longitude' => 116.8529,
            ],
            [
                'name' => 'Banjarmasin Trisakti Hub (DC Banjarmasin)',
                'city' => 'Banjarmasin',
                'country' => 'Indonesia',
                'latitude' => -3.3194,
                'longitude' => 114.5908,
            ],

            // --- SULAWESI, NUSA TENGGARA, MALUKU & PAPUA ---
            [
                'name' => 'Makassar Eastern Indonesia Mega Hub (DC Makassar)',
                'city' => 'Makassar',
                'country' => 'Indonesia',
                'latitude' => -5.1477,
                'longitude' => 119.4327,
            ],
            [
                'name' => 'Manado Bitung North Hub (DC Manado)',
                'city' => 'Manado',
                'country' => 'Indonesia',
                'latitude' => 1.4748,
                'longitude' => 124.8421,
            ],
            [
                'name' => 'Mataram Lombok Hub (DC Mataram)',
                'city' => 'Mataram',
                'country' => 'Indonesia',
                'latitude' => -8.5833,
                'longitude' => 116.1167,
            ],
            [
                'name' => 'Kupang Timor Hub (DC Kupang)',
                'city' => 'Kupang',
                'country' => 'Indonesia',
                'latitude' => -10.1772,
                'longitude' => 123.6070,
            ],
            [
                'name' => 'Ambon Maluku Hub (DC Ambon)',
                'city' => 'Ambon',
                'country' => 'Indonesia',
                'latitude' => -3.6954,
                'longitude' => 128.1814,
            ],
            [
                'name' => 'Jayapura Sentani Papua Hub (DC Jayapura)',
                'city' => 'Jayapura',
                'country' => 'Indonesia',
                'latitude' => -2.5916,
                'longitude' => 140.6690,
            ],
        ];

        foreach ($hubs as $hub) {
            DB::table('locations')->updateOrInsert(
                ['name' => $hub['name']],
                [
                    'city' => $hub['city'],
                    'country' => $hub['country'],
                    'latitude' => $hub['latitude'],
                    'longitude' => $hub['longitude'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}