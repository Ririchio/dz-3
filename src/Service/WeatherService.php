<?php

namespace App\Service;

use App\Model\Weather;
use DateInterval;
use DateTime;
use JsonException;
use Psr\Cache\CacheItemPoolInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class WeatherService
{
    private const CACHE_KEY_PREFIX = 'weather.';
    private const WEATHER_API_URL = 'https://api.open-meteo.com/v1/forecast';

    public function __construct(private CacheItemPoolInterface $cache, private HttpClientInterface $client)
    {
    }

    /**
     * @return array<Weather>
     */
    public function getWeather(float $lat, float $lon, int $forecastDays = 10, bool $withWind = false): array
    {
        $cacheItem = $this->cache->getItem($this->getCacheKey($lat, $lon, $forecastDays, $withWind));

        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $weathers = $this->fetchWeather($lat, $lon, $forecastDays, $withWind);

        $cacheItem->expiresAfter(new DateInterval(sprintf('P%dD', $forecastDays)));
        $cacheItem->set($weathers);
        $this->cache->save($cacheItem);

        return $weathers;
    }

    public function clearCache(): bool
    {
        return $this->cache->clear();
    }

    /**
     * @return array<Weather>
     */
    private function fetchWeather(float $lat, float $lon, int $forecastDays, bool $withWind): array
    {
        $daily = [
            'temperature_2m_max',
            'temperature_2m_min',
        ];

        if ($withWind) {
            $daily[] = 'wind_speed_10m_max';
            $daily[] = 'wind_gusts_10m_max';
            $daily[] = 'wind_direction_10m_dominant';
        }

        $response = $this->client->request('GET', self::WEATHER_API_URL, [
            'query' => [
                'latitude' => $lat,
                'longitude' => $lon,
                'forecast_days' => $forecastDays,
                'daily' => implode(',', $daily),
                'timezone' => 'auto',
            ],
        ]);

        if ($response->getStatusCode() >= 400) {
            throw new RuntimeException('Weather API returned invalid response.');
        }

        try {
            $data = json_decode($response->getContent(false), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('Weather API returned invalid JSON.');
        }

        return $this->mapWeather($data, $withWind);
    }

    /**
     * @return array<Weather>
     */
    private function mapWeather(array $data, bool $withWind): array
    {
        $daily = $data['daily'] ?? [];
        $requiredFields = [
            'time',
            'temperature_2m_max',
            'temperature_2m_min',
        ];

        if ($withWind) {
            $requiredFields[] = 'wind_speed_10m_max';
            $requiredFields[] = 'wind_gusts_10m_max';
            $requiredFields[] = 'wind_direction_10m_dominant';
        }

        foreach ($requiredFields as $field) {
            if (!isset($daily[$field]) || !is_array($daily[$field]) || $daily[$field] === []) {
                throw new RuntimeException('Weather API returned invalid forecast.');
            }
        }

        $dates = $daily['time'];
        $weathers = [];

        foreach ($dates as $index => $date) {
            $weathers[] = new Weather(
                new DateTime($date . ' 00:00:00'),
                $this->getDailyValue($daily, 'temperature_2m_max', $index),
                $this->getDailyValue($daily, 'temperature_2m_min', $index),
                $withWind ? $this->getDailyValue($daily, 'wind_speed_10m_max', $index) : null,
                $withWind ? $this->getDailyValue($daily, 'wind_gusts_10m_max', $index) : null,
                $withWind ? $this->getDailyValue($daily, 'wind_direction_10m_dominant', $index) : null,
            );
        }

        return $weathers;
    }

    private function getDailyValue(array $daily, string $field, int $index): float
    {
        if (!isset($daily[$field][$index]) || !is_numeric($daily[$field][$index])) {
            throw new RuntimeException('Weather API returned invalid forecast.');
        }

        return (float) $daily[$field][$index];
    }

    private function getCacheKey(float $lat, float $lon, int $forecastDays, bool $withWind): string
    {
        return self::CACHE_KEY_PREFIX
            . $this->normalizeCoordinate($lat) . '.'
            . $this->normalizeCoordinate($lon) . '.'
            . $forecastDays . '.'
            . (int) $withWind;
    }

    private function normalizeCoordinate(float $coordinate): string
    {
        $value = rtrim(rtrim(sprintf('%.6F', $coordinate), '0'), '.');

        return str_replace(['-', '.'], ['m', '_'], $value);
    }
}
