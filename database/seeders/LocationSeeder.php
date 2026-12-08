<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $ports = [
            // --- INDONESIA SEAPORTS ---
            [
                'name' => 'Port of Krueng Geukueh (Aceh Utara Seaport)',
                'city' => 'Aceh Utara',
                'country' => 'Indonesia',
                'latitude' => 5.2439,
                'longitude' => 97.0419,
            ],
            [
                'name' => 'Port of Malahayati (Krueng Raya Seaport)',
                'city' => 'Aceh Besar',
                'country' => 'Indonesia',
                'latitude' => 5.6167,
                'longitude' => 95.5167,
            ],
            [
                'name' => 'Port of Belawan (Medan International Seaport)',
                'city' => 'Medan',
                'country' => 'Indonesia',
                'latitude' => 3.7889,
                'longitude' => 98.6869,
            ],
            [
                'name' => 'Batu Ampar International Port',
                'city' => 'Batam',
                'country' => 'Indonesia',
                'latitude' => 1.1619,
                'longitude' => 104.0114,
            ],
            [
                'name' => 'Teluk Bayur Seaport',
                'city' => 'Padang',
                'country' => 'Indonesia',
                'latitude' => -0.9978,
                'longitude' => 100.3706,
            ],
            [
                'name' => 'Port of Tanjung Priok (Jakarta International Container Terminal)',
                'city' => 'Jakarta',
                'country' => 'Indonesia',
                'latitude' => -6.1045,
                'longitude' => 106.8805,
            ],
            [
                'name' => 'Port of Tanjung Emas',
                'city' => 'Semarang',
                'country' => 'Indonesia',
                'latitude' => -6.9500,
                'longitude' => 110.4250,
            ],
            [
                'name' => 'Port of Tanjung Perak',
                'city' => 'Surabaya',
                'country' => 'Indonesia',
                'latitude' => -7.2000,
                'longitude' => 112.7333,
            ],
            [
                'name' => 'Port of Benoa',
                'city' => 'Denpasar',
                'country' => 'Indonesia',
                'latitude' => -8.7467,
                'longitude' => 115.2167,
            ],
            [
                'name' => 'Port of Makassar (Soekarno-Hatta Terminal)',
                'city' => 'Makassar',
                'country' => 'Indonesia',
                'latitude' => -5.1250,
                'longitude' => 119.4083,
            ],
            [
                'name' => 'Port of Bitung',
                'city' => 'Bitung',
                'country' => 'Indonesia',
                'latitude' => 1.4450,
                'longitude' => 125.1917,
            ],
            [
                'name' => 'Port of Balikpapan (Semayang Terminal)',
                'city' => 'Balikpapan',
                'country' => 'Indonesia',
                'latitude' => -1.2750,
                'longitude' => 116.8167,
            ],

            // --- ASIA & MIDDLE EAST SEAPORTS ---
            [
                'name' => 'Port of Singapore (PSA Singapore)',
                'city' => 'Singapore',
                'country' => 'Singapore',
                'latitude' => 1.2644,
                'longitude' => 103.8223,
            ],
            [
                'name' => 'Port Klang (Westport & Northport)',
                'city' => 'Port Klang',
                'country' => 'Malaysia',
                'latitude' => 2.9999,
                'longitude' => 101.3929,
            ],
            [
                'name' => 'Laem Chabang Deep Sea Port',
                'city' => 'Chonburi',
                'country' => 'Thailand',
                'latitude' => 13.0833,
                'longitude' => 100.8833,
            ],
            [
                'name' => 'Port of Shanghai (Yangshan Deep-Water Port)',
                'city' => 'Shanghai',
                'country' => 'China',
                'latitude' => 30.6265,
                'longitude' => 122.0650,
            ],
            [
                'name' => 'Port of Shenzhen (Yantian International Container Terminal)',
                'city' => 'Shenzhen',
                'country' => 'China',
                'latitude' => 22.5681,
                'longitude' => 114.2739,
            ],
            [
                'name' => 'Port of Hong Kong (Kwai Tsing Terminals)',
                'city' => 'Hong Kong',
                'country' => 'Hong Kong',
                'latitude' => 22.3372,
                'longitude' => 114.1319,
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
                'name' => 'Port of Yokohama',
                'city' => 'Yokohama',
                'country' => 'Japan',
                'latitude' => 35.4500,
                'longitude' => 139.6500,
            ],
            [
                'name' => 'Jawaharlal Nehru Port (Nhava Sheva)',
                'city' => 'Mumbai',
                'country' => 'India',
                'latitude' => 18.9499,
                'longitude' => 72.9504,
            ],
            [
                'name' => 'Port of Jebel Ali (DP World Dubai)',
                'city' => 'Dubai',
                'country' => 'United Arab Emirates',
                'latitude' => 24.9857,
                'longitude' => 55.0273,
            ],

            // --- EUROPE & AFRICA SEAPORTS ---
            [
                'name' => 'Port of Rotterdam (Maasvlakte Terminal)',
                'city' => 'Rotterdam',
                'country' => 'Netherlands',
                'latitude' => 51.9550,
                'longitude' => 4.1329,
            ],
            [
                'name' => 'Port of Antwerp-Bruges',
                'city' => 'Antwerp',
                'country' => 'Belgium',
                'latitude' => 51.2994,
                'longitude' => 4.4003,
            ],
            [
                'name' => 'Port of Hamburg (Eurogate Container Terminal)',
                'city' => 'Hamburg',
                'country' => 'Germany',
                'latitude' => 53.5249,
                'longitude' => 9.9324,
            ],
            [
                'name' => 'Port of Felixstowe',
                'city' => 'Felixstowe',
                'country' => 'United Kingdom',
                'latitude' => 51.9542,
                'longitude' => 1.3511,
            ],
            [
                'name' => 'Port of Valencia',
                'city' => 'Valencia',
                'country' => 'Spain',
                'latitude' => 39.4428,
                'longitude' => -0.3167,
            ],
            [
                'name' => 'Port of Piraeus',
                'city' => 'Athens',
                'country' => 'Greece',
                'latitude' => 37.9420,
                'longitude' => 23.6465,
            ],
            [
                'name' => 'Port Said East Container Terminal',
                'city' => 'Port Said',
                'country' => 'Egypt',
                'latitude' => 31.2653,
                'longitude' => 32.3019,
            ],
            [
                'name' => 'Port of Durban',
                'city' => 'Durban',
                'country' => 'South Africa',
                'latitude' => -29.8690,
                'longitude' => 31.0499,
            ],

            // --- AMERICAS & OCEANIA SEAPORTS ---
            [
                'name' => 'Port of Los Angeles (San Pedro Bay)',
                'city' => 'Los Angeles',
                'country' => 'United States',
                'latitude' => 33.7405,
                'longitude' => -118.2720,
            ],
            [
                'name' => 'Port of Long Beach',
                'city' => 'Long Beach',
                'country' => 'United States',
                'latitude' => 33.7542,
                'longitude' => -118.2165,
            ],
            [
                'name' => 'Port of New York and New Jersey',
                'city' => 'New York',
                'country' => 'United States',
                'latitude' => 40.6687,
                'longitude' => -74.0451,
            ],
            [
                'name' => 'Port of Vancouver',
                'city' => 'Vancouver',
                'country' => 'Canada',
                'latitude' => 49.2897,
                'longitude' => -123.1069,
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
                'name' => 'Port of Melbourne',
                'city' => 'Melbourne',
                'country' => 'Australia',
                'latitude' => -37.8267,
                'longitude' => 144.9167,
            ],
        ];

        $portNames = array_column($ports, 'name');
        DB::table('locations')->whereNotIn('name', $portNames)->delete();

        foreach ($ports as $port) {
            DB::table('locations')->updateOrInsert(
                ['name' => $port['name']],
                [
                    'city' => $port['city'],
                    'country' => $port['country'],
                    'latitude' => $port['latitude'],
                    'longitude' => $port['longitude'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}