<?php

namespace App\Services;

use App\Models\Location;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class HubWeatherService
{
    public function getLocationWeather(?Location $location): array
    {
        if (!$location) {
            return [
                'available' => false,
                'source' => 'fallback',
                'reason' => 'Location not found.',
                'temperature_c' => null,
                'wind_speed_kmh' => null,
                'weather_code' => null,
                'advisory' => 'Standard transit monitoring.',
            ];
        }

        $lat = $location->latitude ?? null;
        $lon = $location->longitude ?? null;

        if (!is_numeric($lat) || !is_numeric($lon)) {
            return [
                'available' => false,
                'source' => 'fallback',
                'location' => $location->name ?? $location->city ?? 'Unknown Hub',
                'reason' => 'Coordinates not configured for this hub.',
                'temperature_c' => null,
                'wind_speed_kmh' => null,
                'weather_code' => null,
                'advisory' => 'Set latitude and longitude on hub to enable live weather check.',
            ];
        }

        $timeout = (int) config('services.open_meteo.timeout', 5);
        $baseUrl = rtrim((string) config('services.open_meteo.url', 'https://api.open-meteo.com/v1/forecast'), '/');

        try {
            $response = Http::timeout($timeout)
                ->retry(1, 200, throw: false)
                ->acceptJson()
                ->get($baseUrl, [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lon,
                    'current' => 'temperature_2m,wind_speed_10m,weather_code',
                ]);

            if (!$response->successful()) {
                Log::warning('Open-Meteo non-successful response', [
                    'location_id' => $location->id ?? null,
                    'status' => $response->status(),
                ]);

                return $this->fallbackWeather($location, "External weather service returned HTTP {$response->status()}.");
            }

            $current = $response->json('current', []);
            $temp = $current['temperature_2m'] ?? null;
            $wind = $current['wind_speed_10m'] ?? null;
            $code = $current['weather_code'] ?? null;

            return [
                'available' => true,
                'source' => 'open-meteo',
                'location' => $location->name ?? $location->city ?? 'Hub',
                'coordinates' => [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lon,
                ],
                'temperature_c' => is_numeric($temp) ? (float) $temp : null,
                'wind_speed_kmh' => is_numeric($wind) ? (float) $wind : null,
                'weather_code' => is_numeric($code) ? (int) $code : null,
                'advisory' => $this->buildAdvisory($wind, $code),
                'fetched_at' => now()->toIso8601String(),
            ];
        } catch (ConnectionException $e) {
            Log::warning('Open-Meteo connection timeout/error', [
                'location_id' => $location->id ?? null,
                'message' => $e->getMessage(),
            ]);

            return $this->fallbackWeather($location, 'External weather request timed out or failed to connect.');
        } catch (Throwable $e) {
            Log::error('Unexpected error calling Open-Meteo', [
                'location_id' => $location->id ?? null,
                'message' => $e->getMessage(),
            ]);

            return $this->fallbackWeather($location, 'Unexpected error while retrieving weather data.');
        }
    }

    private function fallbackWeather(Location $location, string $reason): array
    {
        return [
            'available' => false,
            'source' => 'fallback',
            'location' => $location->name ?? $location->city ?? 'Hub',
            'reason' => $reason,
            'temperature_c' => null,
            'wind_speed_kmh' => null,
            'weather_code' => null,
            'advisory' => 'Fallback mode active: proceed with standard route monitoring.',
            'fetched_at' => now()->toIso8601String(),
        ];
    }

    private function buildAdvisory(mixed $windSpeed, mixed $weatherCode): string
    {
        $wind = is_numeric($windSpeed) ? (float) $windSpeed : 0.0;
        $code = is_numeric($weatherCode) ? (int) $weatherCode : 0;

        if ($wind >= 45 || in_array($code, [95, 96, 99], true)) {
            return 'High wind or severe storm code detected: monitor for potential transit or port delay.';
        }

        if (in_array($code, [61, 63, 65, 80, 81, 82], true)) {
            return 'Rain conditions near hub: verify road/port loading safety and ETA buffer.';
        }

        return 'Weather conditions appear normal for hub operations.';
    }
}